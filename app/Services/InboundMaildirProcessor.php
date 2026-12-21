<?php

namespace App\Services;

use App\Models\IncomingEmail;
use App\Models\Ticket;
use App\Models\TicketReplyToken;
use App\Models\User;
use App\Policies\TicketPolicy;
use App\Support\HelpdeskContentLimits;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class InboundMaildirProcessor
{
    public function __construct(
        private readonly InboundEmailParser $parser,
        private readonly InboundEmailReplyService $replyService,
        private readonly TicketReplyTokenService $replyTokenService,
        private readonly TicketPolicy $ticketPolicy,
    ) {}

    /**
     * @return array{processed: int, ignored: int, failed: int}
     */
    public function fetch(): array
    {
        $counts = ['processed' => 0, 'ignored' => 0, 'failed' => 0];

        if (! config('helpdesk.inbound.mail_enabled')) {
            return $counts;
        }

        if (config('helpdesk.inbound.mail_driver') !== 'maildir') {
            throw new \RuntimeException('Unsupported inbound mail driver: '.config('helpdesk.inbound.mail_driver'));
        }

        foreach ($this->mailFiles() as $filePath) {
            $result = $this->processFile($filePath);
            $counts[$result]++;
        }

        return $counts;
    }

    /**
     * @return array<int, string>
     */
    private function mailFiles(): array
    {
        $basePath = rtrim((string) config('helpdesk.inbound.maildir_path'), '/');
        $files = [];

        foreach (['new', 'cur'] as $folder) {
            $path = $basePath.'/'.$folder;

            if (! is_dir($path)) {
                continue;
            }

            foreach (glob($path.'/*') ?: [] as $file) {
                if (is_file($file)) {
                    $files[] = $file;
                }
            }
        }

        sort($files);

        return array_slice($files, 0, max(0, (int) config('helpdesk.inbound.maildir_max_messages', 50)));
    }

    private function processFile(string $filePath): string
    {
        $raw = @file_get_contents($filePath, false, null, 0, HelpdeskContentLimits::MAIL_BYTES + 1);

        if ($raw === false) {
            Log::error('Unable to read inbound mail file.');
            $this->moveTo($filePath, (string) config('helpdesk.inbound.maildir_failed_path'));

            return 'failed';
        }

        try {
            if (strlen($raw) > HelpdeskContentLimits::MAIL_BYTES) {
                $this->recordFailure($raw, 'message_size_limit');
                $status = 'failed';
            } else {
                $status = $this->processRaw($raw);
            }
        } catch (\LengthException) {
            $this->recordFailure($raw, 'mime_limit');
            $status = 'failed';
        } catch (\Throwable $exception) {
            Log::error('Inbound mail processing failed.', [
                'exception' => $exception::class,
            ]);
            $this->recordFailure($raw, 'processing_error');
            $status = 'failed';
        }

        $targetPath = $status === 'processed'
            ? (string) config('helpdesk.inbound.maildir_processed_path')
            : (string) config('helpdesk.inbound.maildir_failed_path');

        $this->moveTo($filePath, $targetPath);

        return $status;
    }

    private function processRaw(string $raw): string
    {
        $rawHash = hash('sha256', $raw);
        $parsed = $this->parser->parse($raw);
        $ignoredKey = 'ignored:'.$rawHash;
        $tokenValue = $this->extractToken($parsed);

        if ($this->isAutoReply($parsed)) {
            $this->recordIgnored($ignoredKey, 'auto_reply');

            return 'ignored';
        }

        $deny = function (string $reason) use ($ignoredKey): string {
            $this->recordIgnored($ignoredKey, $reason);

            return 'ignored';
        };

        if ($parsed->fromEmail === null) {
            return $deny('unknown_sender');
        }

        // Only the account attached to the credential can be used as author.
        $token = $tokenValue === null ? null : $this->replyTokenService->findToken($tokenValue);
        if (! $token instanceof TicketReplyToken) {
            return $deny('token_required');
        }

        return DB::transaction(function () use ($parsed, $rawHash, $deny, $tokenValue, $token): string {
            $sender = User::query()->lockForUpdate()->find($token->user_id);
            if (! $sender instanceof User || $sender->is_active !== true
                || Str::lower((string) $sender->email) !== $parsed->fromEmail) {
                return $deny('unknown_sender');
            }

            $ticket = Ticket::query()->lockForUpdate()->find($token->ticket_id);
            if (! $ticket instanceof Ticket) {
                return $deny('ticket_not_resolved');
            }

            // Recheck the token inside the transaction, including rotation or revocation.
            $current = TicketReplyToken::query()->lockForUpdate()->find($token->id);
            if (! $current instanceof TicketReplyToken || ! hash_equals($current->token, $tokenValue)
                || ! $this->replyTokenService->isCurrent($current)) {
                return $deny('token_required');
            }

            $subjectTicket = $this->extractTicketNumber($parsed->subject);
            if ($subjectTicket !== null && strcasecmp($subjectTicket, $ticket->ticket_number) !== 0) {
                return $deny('ticket_mismatch');
            }

            if (! $this->ticketPolicy->commentPublic($sender, $ticket)) {
                return $deny('permission_denied');
            }

            $body = $this->cleanReplyBody(str_ireplace($tokenValue, '[redacted]', mb_scrub($parsed->body, 'UTF-8')));
            if ($body === '') {
                return $deny('empty_body');
            }

            if (mb_strlen($body, 'UTF-8') > HelpdeskContentLimits::TEXT_CHARACTERS) {
                return $deny('body_size_limit');
            }

            // Preserve deduplication for previously accepted mail without trusting
            // rejected rows or allowing one account to reserve another account's ID.
            $legacyKey = $parsed->messageId ?? 'hash:'.$rawHash;
            $legacy = IncomingEmail::query()
                ->where('ticket_id', $ticket->id)
                ->where('sender_user_id', $sender->id)
                ->where('status', 'processed')
                ->where(fn ($query) => $query->where('message_id', $legacyKey)->orWhere('raw_hash', $rawHash))
                ->lockForUpdate()
                ->first();

            if ($legacy !== null) {
                return 'processed';
            }

            $identity = $parsed->messageId === null ? 'raw:'.$rawHash : 'id:'.$parsed->messageId;
            $messageKey = 'reply:'.hash('sha256', $ticket->id.':'.$sender->id.':'.$identity);
            if (IncomingEmail::query()->where('message_id', $messageKey)->lockForUpdate()->first() !== null) {
                return 'processed';
            }

            $this->replyService->processReply(
                ticket: $ticket,
                sender: $sender,
                senderEmail: $parsed->fromEmail,
                messageId: $messageKey,
                cleanBody: $body,
                attachments: $parsed->attachments,
            );

            $current->forceFill(['last_used_at' => now()])->save();

            return 'processed';
        }, 3);
    }

    private function extractToken(InboundParsedEmail $email): ?string
    {
        if (! config('helpdesk.inbound.use_plus_addressing')) {
            return null;
        }

        [$localPart, $domain] = explode('@', (string) config('helpdesk.inbound.reply_address'), 2) + ['', ''];
        if ($localPart === '' || $domain === '') {
            return null;
        }

        $tokens = [];
        foreach ($email->recipientAddresses as $address) {
            if (preg_match('/^'.preg_quote($localPart, '/').'\+([a-z0-9]{48})@'.preg_quote($domain, '/').'$/iD', $address, $matches)) {
                $tokens[Str::lower($matches[1])] = true;
            }
        }

        return count($tokens) === 1 ? (string) array_key_first($tokens) : null;
    }

    private function extractTicketNumber(string $subject): ?string
    {
        return preg_match('/\[Helpdesk\s+#([^\]]+)\]/i', $subject, $matches)
            ? trim($matches[1])
            : null;
    }

    private function isAutoReply(InboundParsedEmail $email): bool
    {
        $autoSubmitted = Str::lower((string) $email->firstHeader('Auto-Submitted'));
        $precedence = Str::lower((string) $email->firstHeader('Precedence'));

        return ($autoSubmitted !== '' && $autoSubmitted !== 'no')
            || in_array($precedence, ['bulk', 'junk'], true)
            || $email->firstHeader('X-Auto-Response-Suppress') !== null
            || $email->firstHeader('List-Id') !== null;
    }

    private function cleanReplyBody(string $body): string
    {
        $markers = [
            __('notifications.ticket.reply_marker', [], 'cs'),
            __('notifications.ticket.reply_marker', [], 'en'),
        ];

        foreach ($markers as $marker) {
            $position = mb_stripos($body, $marker);

            if ($position !== false) {
                $body = mb_substr($body, 0, $position);
                break;
            }
        }

        $lines = [];

        foreach (preg_split('/\R/', $body) ?: [] as $line) {
            if (preg_match('/^\s*>/', $line)) {
                continue;
            }

            if (preg_match('/^\s*On .+ wrote:\s*$/i', $line) || preg_match('/^-{2,}\s*Original Message\s*-{2,}$/i', $line)) {
                break;
            }

            $lines[] = rtrim($line);
        }

        return trim(implode("\n", $lines));
    }

    private function recordIgnored(string $messageKey, string $reason): void
    {
        IncomingEmail::query()->firstOrCreate(
            ['message_id' => $messageKey],
            [
                'status' => 'ignored',
                'failure_reason' => $reason,
                'failed_at' => now(),
            ],
        );
    }

    private function recordFailure(string $raw, string $reason): void
    {
        $rawHash = hash('sha256', $raw);

        IncomingEmail::query()->firstOrCreate(
            ['message_id' => 'failed:'.$rawHash],
            [
                'status' => 'failed',
                'failure_reason' => $reason,
                'failed_at' => now(),
            ],
        );
    }

    private function moveTo(string $filePath, string $targetDirectory): void
    {
        if (! is_dir($targetDirectory) && ! @mkdir($targetDirectory, 0775, true) && ! is_dir($targetDirectory)) {
            Log::error('Unable to create inbound mail target directory.');

            return;
        }

        $targetPath = rtrim($targetDirectory, '/').'/'.basename($filePath);

        if (file_exists($targetPath)) {
            $targetPath .= '.'.Str::random(8);
        }

        if (! @rename($filePath, $targetPath)) {
            Log::error('Unable to move inbound mail file.');
        }
    }
}
