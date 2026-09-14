<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tickets', function (Blueprint $table): void {
            $table->timestamp('waiting_reminder_due_at')->nullable()->after('expected_resolution_overdue_notified_at');
            $table->timestamp('waiting_reminder_sent_at')->nullable()->after('waiting_reminder_due_at');
            $table->index(
                ['waiting_reminder_sent_at', 'waiting_reminder_due_at'],
                'tickets_waiting_reminder_due_index',
            );
        });

        $waitingStatusIds = DB::table('ticket_statuses')
            ->whereIn('slug', ['waiting_user', 'waiting_third_party'])
            ->pluck('id');

        if ($waitingStatusIds->isNotEmpty()) {
            $reminderDays = min(30, max(1, (int) config('helpdesk.notifications.mail.waiting_status_reminder_days', 5)));

            DB::table('tickets')
                ->whereIn('ticket_status_id', $waitingStatusIds)
                ->update([
                    'waiting_reminder_due_at' => now()->addDays($reminderDays),
                    'waiting_reminder_sent_at' => null,
                ]);
        }
    }

    public function down(): void
    {
        Schema::table('tickets', function (Blueprint $table): void {
            $table->dropIndex('tickets_waiting_reminder_due_index');
            $table->dropColumn([
                'waiting_reminder_due_at',
                'waiting_reminder_sent_at',
            ]);
        });
    }
};
