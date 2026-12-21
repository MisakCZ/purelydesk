<?php

namespace App\Services;

use App\Models\Ticket;
use App\Models\TicketReplyToken;
use App\Models\User;
use Illuminate\Support\Str;

class TicketReplyTokenService
{
    public function tokenFor(Ticket $ticket, User $user): TicketReplyToken
    {
        $credential = TicketReplyToken::query()->firstOrCreate(
            ['ticket_id' => $ticket->id, 'user_id' => $user->id],
            ['token' => $this->generateToken()],
        );

        if (! $this->isCurrent($credential)) {
            TicketReplyToken::query()
                ->whereKey($credential->id)
                ->where('token', $credential->token)
                ->update(['token' => $this->generateToken(), 'created_at' => now(), 'last_used_at' => null]);

            return $credential->refresh();
        }

        return $credential;
    }

    public function isCurrent(TicketReplyToken $credential): bool
    {
        return $credential->created_at !== null && $credential->created_at->gt(now()->subDays(30));
    }

    public function replyAddressFor(Ticket $ticket, User $user): string
    {
        $baseAddress = (string) config('helpdesk.inbound.reply_address');

        if (! config('helpdesk.inbound.use_plus_addressing')) {
            return $baseAddress;
        }

        $token = $this->tokenFor($ticket, $user)->token;

        [$localPart, $domain] = explode('@', $baseAddress, 2) + [null, null];

        if ($localPart === null || $domain === null) {
            return $baseAddress;
        }

        return $localPart.'+'.$token.'@'.$domain;
    }

    public function findToken(string $token): ?TicketReplyToken
    {
        if (! preg_match('/^[a-z0-9]{48}$/D', $token)) {
            return null;
        }

        $credential = TicketReplyToken::query()->where('token', $token)->first();

        return $credential !== null
            && hash_equals($credential->token, $token)
            && $this->isCurrent($credential) ? $credential : null;
    }

    private function generateToken(): string
    {
        do {
            $token = Str::lower(Str::random(48));
        } while (TicketReplyToken::query()->where('token', $token)->exists());

        return $token;
    }
}
