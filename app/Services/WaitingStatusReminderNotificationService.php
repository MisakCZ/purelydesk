<?php

namespace App\Services;

use App\Models\Ticket;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

class WaitingStatusReminderNotificationService
{
    public function __construct(
        private readonly TicketNotificationRecipients $recipients,
        private readonly TicketNotificationService $notifications,
    ) {}

    /**
     * @return array{waiting_user: int, waiting_third_party: int, skipped: int}
     */
    public function sendDueReminders(): array
    {
        $counts = ['waiting_user' => 0, 'waiting_third_party' => 0, 'skipped' => 0];

        if (! config('helpdesk.notifications.mail.enabled')
            || ! config('helpdesk.notifications.mail.waiting_status_reminders_enabled')
            || ! Ticket::supportsWaitingStatusReminders()
        ) {
            return $counts;
        }

        $now = CarbonImmutable::now();
        $days = min(30, max(1, (int) config('helpdesk.notifications.mail.waiting_status_reminder_days', 5)));

        $this->baseQuery($now)->eachById(function (Ticket $ticket) use (&$counts, $now, $days): void {
            $statusSlug = (string) $ticket->status?->slug;
            $event = match ($statusSlug) {
                'waiting_user' => 'waiting_user_reminder',
                'waiting_third_party' => 'waiting_third_party_reminder',
                default => null,
            };

            if ($event === null
                || ($event === 'waiting_third_party_reminder'
                    && (! $ticket->assignee instanceof User || ! $ticket->assignee->isSolver()))
                || $this->recipients->forTicket($ticket, $event, null)->isEmpty()
            ) {
                $counts['skipped']++;

                return;
            }

            $this->notifications->notify($ticket, $event, null, ['waiting_days' => $days]);

            $ticket->forceFill(['waiting_reminder_sent_at' => $now])->saveQuietly();
            $counts[$statusSlug]++;
        });

        return $counts;
    }

    private function baseQuery(CarbonImmutable $now): Builder
    {
        $query = Ticket::query()
            ->whereNull('waiting_reminder_sent_at')
            ->whereNotNull('waiting_reminder_due_at')
            ->where('waiting_reminder_due_at', '<=', $now)
            ->whereHas('status', fn (Builder $query) => $query->whereIn('slug', [
                'waiting_user',
                'waiting_third_party',
            ]))
            ->with([
                'requester:id,name,display_name,username,email,preferred_locale,is_active',
                'assignee:id,name,display_name,username,email,preferred_locale,is_active',
                'assignee.roles:id,slug',
                'status:id,name,slug',
                'watchers:id,name,display_name,username,email,preferred_locale,is_active',
            ])
            ->orderBy('waiting_reminder_due_at');

        if (Ticket::supportsArchiving()) {
            $query->whereNull('archived_at');
        }

        return $query;
    }
}
