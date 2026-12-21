<?php

namespace App\Services;

use App\Models\Ticket;
use App\Models\TicketAttachment;
use App\Models\TicketComment;
use App\Models\TicketHistory;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class TicketAttachmentService
{
    /**
     * @return array<string, array<int, string>>
     */
    public function validationRules(string $field = 'attachments'): array
    {
        return [
            $field => ['nullable', 'array', 'max:'.$this->maxFiles()],
            $field.'.*' => [
                'file',
                'max:'.$this->maxSizeKilobytes(),
                'mimes:'.implode(',', $this->allowedExtensions()),
                'mimetypes:'.implode(',', $this->allowedMimeTypes()),
            ],
        ];
    }

    /**
     * @param  array<int, UploadedFile>  $files
     */
    public function storeMany(
        Ticket $ticket,
        array $files,
        User $uploader,
        ?TicketComment $comment = null,
        string $visibility = 'public',
    ): void {
        if ($files === []) {
            return;
        }

        Validator::make(['attachments' => $files], $this->validationRules())->validate();
        if (! in_array($visibility, ['public', 'internal'], true)
            || ($comment !== null && ((int) $comment->ticket_id !== (int) $ticket->id || $comment->visibility !== $visibility))) {
            throw new \LogicException('Invalid attachment context.');
        }

        $disk = $this->disk();
        $directory = trim((string) config('helpdesk.attachments.path', 'ticket-attachments'), '/').'/'.$ticket->id;
        if (! $this->isPrivateDisk($disk) || ! $this->isSafeRelativePath($directory)) {
            throw new \RuntimeException('Attachment storage is not private or its path is invalid.');
        }

        $written = [];
        try {
            DB::transaction(function () use ($ticket, $files, $uploader, $comment, $visibility, $disk, $directory, &$written): void {
                foreach ($files as $file) {
                    $storedName = Str::uuid()->toString();
                    $path = $directory.'/'.$storedName;
                    $written[] = $path;

                    if ($file->storeAs($directory, $storedName, ['disk' => $disk, 'visibility' => 'private']) !== $path) {
                        throw new \RuntimeException('Attachment write failed.');
                    }

                    $attachment = TicketAttachment::query()->create([
                        'ticket_id' => $ticket->id,
                        'ticket_comment_id' => $comment?->id,
                        'user_id' => $uploader->id,
                        'uploader_id' => $uploader->id,
                        'visibility' => $visibility,
                        'disk' => $disk,
                        'path' => $path,
                        'original_name' => self::safeFilename($file->getClientOriginalName()),
                        'mime_type' => $file->getMimeType(),
                        'size' => $file->getSize() ?: 0,
                    ]);

                    $this->recordHistory($ticket, $attachment, 'attachment_added', $uploader);
                }
            });
        } catch (\Throwable $exception) {
            foreach ($written as $path) {
                try {
                    if (! Storage::disk($disk)->delete($path)) {
                        Log::warning('Attachment rollback could not delete a file.');
                    }
                } catch (\Throwable) {
                    Log::warning('Attachment rollback could not delete a file.');
                }
            }

            throw new \RuntimeException('Attachment batch could not be saved.');
        }
    }

    public function canAccessStorage(TicketAttachment $attachment): bool
    {
        return $this->isPrivateDisk($attachment->disk)
            && $this->isSafeRelativePath($attachment->path)
            && basename(dirname($attachment->path)) === (string) $attachment->ticket_id;
    }

    public static function safeFilename(string $name): string
    {
        $name = basename(str_replace('\\', '/', mb_scrub($name, 'UTF-8')));
        $name = trim(preg_replace('/[\p{C}]/u', '', $name) ?? '', ". \t");
        $name = mb_strcut($name, 0, 180, 'UTF-8');

        return $name === '' ? 'attachment' : $name;
    }

    private function isSafeRelativePath(string $path): bool
    {
        foreach (explode('/', $path) as $component) {
            if ($component === '' || $component === '.' || $component === '..'
                || str_contains($component, '\\') || preg_match('/[\x00-\x1f\x7f]/', $component)) {
                return false;
            }
        }

        return true;
    }

    private function isPrivateDisk(string $disk): bool
    {
        $config = config('filesystems.disks.'.$disk);
        if (! is_array($config) || $disk === 'public' || ($config['visibility'] ?? null) === 'public'
            || filled($config['url'] ?? null)) {
            return false;
        }

        if (($config['driver'] ?? null) !== 'local') {
            return ($config['visibility'] ?? null) === 'private';
        }

        $root = $config['root'] ?? null;
        if (! is_string($root) || $root === '') {
            return false;
        }

        $root = $this->canonicalRoot($root);
        if (! str_starts_with($root, '/') && ! preg_match('/^[a-z]:\//i', $root)) {
            return false;
        }

        if (in_array('..', explode('/', $root), true)) {
            return false;
        }

        foreach ([public_path(), ...(array) config('filesystems.links', [])] as $publicRoot) {
            $publicRoot = $this->canonicalRoot($publicRoot);
            if ($root === '' || $root === $publicRoot || str_starts_with($root.'/', $publicRoot.'/')
                || str_starts_with($publicRoot.'/', $root.'/')) {
                return false;
            }
        }

        return true;
    }

    private function canonicalRoot(string $path): string
    {
        $path = rtrim(str_replace('\\', '/', realpath($path) ?: $path), '/');

        return DIRECTORY_SEPARATOR === '\\' ? strtolower($path) : $path;
    }

    public function delete(TicketAttachment $attachment, User $actor): void
    {
        $ticket = $attachment->ticket;
        $attachmentName = $attachment->visibility === 'public' && ($attachment->comment === null || $attachment->comment->visibility === 'public')
            ? self::safeFilename($attachment->original_name) : null;

        if (! $this->canAccessStorage($attachment) || ! Storage::disk($attachment->disk)->delete($attachment->path)) {
            throw new \RuntimeException('Attachment could not be deleted.');
        }

        $attachment->delete();

        if ($ticket instanceof Ticket) {
            $this->recordHistory($ticket, null, 'attachment_deleted', $actor, $attachmentName);
        }
    }

    private function recordHistory(
        Ticket $ticket,
        ?TicketAttachment $attachment,
        string $action,
        User $actor,
        ?string $deletedName = null,
    ): void {
        $ticket->history()->create([
            'user_id' => $actor->id,
            'event' => TicketHistory::EVENT_UPDATED,
            'field' => 'attachments',
            'old_value' => null,
            'new_value' => [
                'attachment_id' => $attachment?->id,
                'name' => $attachment !== null && $attachment->visibility === 'public' ? $attachment->original_name : $deletedName,
            ],
            'meta' => [
                'action' => $action,
                'changed_fields' => ['attachments'],
            ],
        ]);
    }

    private function disk(): string
    {
        return (string) config('helpdesk.attachments.disk', 'local');
    }

    private function maxFiles(): int
    {
        return max(1, (int) config('helpdesk.attachments.max_files', 10));
    }

    private function maxSizeKilobytes(): int
    {
        return max(1, (int) config('helpdesk.attachments.max_size_mb', 20)) * 1024;
    }

    /**
     * @return array<int, string>
     */
    private function allowedExtensions(): array
    {
        return array_values((array) config('helpdesk.attachments.allowed_extensions', []));
    }

    /**
     * @return array<int, string>
     */
    private function allowedMimeTypes(): array
    {
        return array_values((array) config('helpdesk.attachments.allowed_mime_types', []));
    }
}
