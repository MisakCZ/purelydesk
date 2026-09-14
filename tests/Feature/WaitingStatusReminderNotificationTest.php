<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\TicketPriority;
use App\Models\TicketStatus;
use App\Models\User;
use App\Notifications\TicketEventNotification;
use App\Services\TicketWorkflowAutomationService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class WaitingStatusReminderNotificationTest extends TestCase
{
    use RefreshDatabase;

    private Role $userRole;

    private Role $solverRole;

    private Role $adminRole;

    private TicketStatus $assignedStatus;

    private TicketStatus $waitingUserStatus;

    private TicketStatus $waitingThirdPartyStatus;

    private TicketPriority $priority;

    private TicketCategory $category;

    protected function setUp(): void
    {
        parent::setUp();

        $this->userRole = $this->createRole('User', Role::SLUG_USER);
        $this->solverRole = $this->createRole('Solver', Role::SLUG_SOLVER);
        $this->adminRole = $this->createRole('Admin', Role::SLUG_ADMIN);
        $this->assignedStatus = $this->createStatus('Assigned', 'assigned');
        $this->waitingUserStatus = $this->createStatus('Waiting for user', 'waiting_user');
        $this->waitingThirdPartyStatus = $this->createStatus('Waiting for third party', 'waiting_third_party');
        $this->priority = TicketPriority::query()->create([
            'name' => 'Normal',
            'slug' => 'normal',
            'sort_order' => 1,
            'is_default' => true,
        ]);
        $this->category = TicketCategory::query()->create([
            'name' => 'General',
            'slug' => 'general',
            'is_active' => true,
        ]);

        config()->set('helpdesk.notifications.mail.enabled', true);
        config()->set('helpdesk.notifications.mail.batch.enabled', false);
        config()->set('helpdesk.notifications.mail.waiting_status_reminders_enabled', true);
        config()->set('helpdesk.notifications.mail.waiting_status_reminder_days', 5);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    public function test_waiting_user_reminder_is_sent_once_to_requester_after_five_days(): void
    {
        Notification::fake();
        CarbonImmutable::setTestNow('2026-09-01 10:00:00');
        $requester = $this->createUserWithRole($this->userRole, [
            'display_name' => 'Jan Novák',
            'preferred_locale' => 'cs',
        ]);
        $solver = $this->createUserWithRole($this->solverRole);
        $ticket = $this->createTicket($requester, $solver);

        $this->transition($ticket, $this->waitingUserStatus);

        $this->assertSame('2026-09-06 10:00:00', $ticket->fresh()->waiting_reminder_due_at?->format('Y-m-d H:i:s'));

        CarbonImmutable::setTestNow('2026-09-06 09:59:59');
        $this->artisan('helpdesk:send-waiting-status-reminders')->assertSuccessful();
        Notification::assertNothingSent();

        CarbonImmutable::setTestNow('2026-09-06 10:00:00');
        $this->artisan('helpdesk:send-waiting-status-reminders')->assertSuccessful();

        Notification::assertSentToTimes($requester, TicketEventNotification::class, 1);
        Notification::assertNotSentTo($solver, TicketEventNotification::class);
        $this->assertNotNull($ticket->fresh()->waiting_reminder_sent_at);

        CarbonImmutable::setTestNow('2026-09-07 10:00:00');
        $this->artisan('helpdesk:send-waiting-status-reminders')->assertSuccessful();
        Notification::assertSentToTimes($requester, TicketEventNotification::class, 1);
    }

    public function test_waiting_third_party_reminder_is_sent_only_to_current_solver(): void
    {
        Notification::fake();
        CarbonImmutable::setTestNow('2026-09-01 10:00:00');
        $requester = $this->createUserWithRole($this->userRole);
        $solver = $this->createUserWithRole($this->solverRole, [
            'display_name' => 'Petr Řešitel',
            'preferred_locale' => 'cs',
        ]);
        $ticket = $this->createTicket($requester, $solver);

        $this->transition($ticket, $this->waitingThirdPartyStatus);
        CarbonImmutable::setTestNow('2026-09-06 10:00:00');
        $this->artisan('helpdesk:send-waiting-status-reminders')->assertSuccessful();

        Notification::assertSentTo($solver, TicketEventNotification::class, function (TicketEventNotification $notification) use ($solver): bool {
            $mail = $notification->toMail($solver);

            return $notification->event === 'waiting_third_party_reminder'
                && str_contains($mail->subject, 'čekání na třetí stranu')
                && str_contains(implode("\n", $mail->introLines), 'již 5 dní');
        });
        Notification::assertNotSentTo($requester, TicketEventNotification::class);
    }

    public function test_waiting_third_party_reminder_is_not_sent_to_admin_without_solver_role(): void
    {
        Notification::fake();
        CarbonImmutable::setTestNow('2026-09-01 10:00:00');
        $requester = $this->createUserWithRole($this->userRole);
        $admin = $this->createUserWithRole($this->adminRole);
        $ticket = $this->createTicket($requester, $admin);

        $this->transition($ticket, $this->waitingThirdPartyStatus);
        CarbonImmutable::setTestNow('2026-09-06 10:00:00');
        $this->artisan('helpdesk:send-waiting-status-reminders')->assertSuccessful();

        Notification::assertNothingSent();
        $this->assertNull($ticket->fresh()->waiting_reminder_sent_at);
    }

    public function test_leaving_waiting_state_cancels_reminder_and_reentering_starts_a_new_period(): void
    {
        Notification::fake();
        CarbonImmutable::setTestNow('2026-09-01 10:00:00');
        $requester = $this->createUserWithRole($this->userRole);
        $solver = $this->createUserWithRole($this->solverRole);
        $ticket = $this->createTicket($requester, $solver);

        $this->transition($ticket, $this->waitingUserStatus);
        CarbonImmutable::setTestNow('2026-09-03 10:00:00');
        $this->transition($ticket, $this->assignedStatus);

        $ticket->refresh();
        $this->assertNull($ticket->waiting_reminder_due_at);
        $this->assertNull($ticket->waiting_reminder_sent_at);

        CarbonImmutable::setTestNow('2026-09-10 10:00:00');
        $this->artisan('helpdesk:send-waiting-status-reminders')->assertSuccessful();
        Notification::assertNothingSent();

        $this->transition($ticket, $this->waitingUserStatus);
        $this->assertSame('2026-09-15 10:00:00', $ticket->fresh()->waiting_reminder_due_at?->format('Y-m-d H:i:s'));

        CarbonImmutable::setTestNow('2026-09-15 10:00:00');
        $this->artisan('helpdesk:send-waiting-status-reminders')->assertSuccessful();
        Notification::assertSentToTimes($requester, TicketEventNotification::class, 1);
    }

    public function test_reminder_uses_recipient_locale_and_can_be_disabled(): void
    {
        Notification::fake();
        CarbonImmutable::setTestNow('2026-09-01 10:00:00');
        $requester = $this->createUserWithRole($this->userRole, ['preferred_locale' => 'en']);
        $solver = $this->createUserWithRole($this->solverRole);
        $ticket = $this->createTicket($requester, $solver);

        $this->transition($ticket, $this->waitingUserStatus);
        CarbonImmutable::setTestNow('2026-09-06 10:00:00');
        config()->set('helpdesk.notifications.mail.waiting_status_reminders_enabled', false);
        $this->artisan('helpdesk:send-waiting-status-reminders')->assertSuccessful();
        Notification::assertNothingSent();

        config()->set('helpdesk.notifications.mail.waiting_status_reminders_enabled', true);
        $this->artisan('helpdesk:send-waiting-status-reminders')->assertSuccessful();

        Notification::assertSentTo($requester, TicketEventNotification::class, function (TicketEventNotification $notification) use ($requester): bool {
            $mail = $notification->toMail($requester);

            return $notification->event === 'waiting_user_reminder'
                && str_contains($mail->subject, 'waiting for your reply')
                && str_contains(implode("\n", $mail->introLines), 'for 5 days');
        });
    }

    private function transition(Ticket $ticket, TicketStatus $status): void
    {
        $ticket->update(app(TicketWorkflowAutomationService::class)->attributesForStatusTransition($ticket, $status));
        $ticket->refresh();
    }

    private function createRole(string $name, string $slug): Role
    {
        return Role::query()->create(['name' => $name, 'slug' => $slug, 'is_system' => true]);
    }

    private function createStatus(string $name, string $slug): TicketStatus
    {
        return TicketStatus::query()->create([
            'name' => $name,
            'slug' => $slug,
            'sort_order' => TicketStatus::query()->count() + 1,
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createUserWithRole(Role $role, array $attributes = []): User
    {
        $user = User::query()->create(array_merge([
            'name' => 'Test User '.str()->random(6),
            'email' => str()->lower(str()->random(10)).'@example.org',
            'password' => 'unused',
            'is_active' => true,
        ], $attributes));
        $user->roles()->attach($role);

        return $user;
    }

    private function createTicket(User $requester, User $assignee): Ticket
    {
        return Ticket::query()->create([
            'ticket_number' => '2026-REM',
            'subject' => 'Waiting reminder test',
            'description' => 'Ticket body',
            'visibility' => Ticket::VISIBILITY_INTERNAL,
            'requester_id' => $requester->id,
            'assignee_id' => $assignee->id,
            'ticket_status_id' => $this->assignedStatus->id,
            'ticket_priority_id' => $this->priority->id,
            'ticket_category_id' => $this->category->id,
        ]);
    }
}
