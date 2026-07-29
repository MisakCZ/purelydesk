<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\TicketPriority;
use App\Models\TicketStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TicketTextFormattingTest extends TestCase
{
    use RefreshDatabase;

    private Role $userRole;

    private Role $solverRole;

    private TicketStatus $status;

    private TicketPriority $priority;

    private TicketCategory $category;

    protected function setUp(): void
    {
        parent::setUp();

        $this->userRole = Role::query()->create([
            'name' => 'User',
            'slug' => Role::SLUG_USER,
            'is_system' => true,
        ]);
        $this->solverRole = Role::query()->create([
            'name' => 'Solver',
            'slug' => Role::SLUG_SOLVER,
            'is_system' => true,
        ]);
        $this->status = TicketStatus::query()->create([
            'name' => 'New',
            'slug' => 'new',
            'sort_order' => 1,
            'is_default' => true,
        ]);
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
    }

    public function test_ticket_detail_safely_formats_description_public_comment_and_internal_note(): void
    {
        $requester = $this->createUser($this->userRole);
        $solver = $this->createUser($this->solverRole);
        $ticket = $this->createTicket($requester, [
            'description' => '**Important** description with [url]https://example.org/docs[/url], bare https://example.org/plain and <script>alert(1)</script>',
        ]);
        $ticket->comments()->create([
            'user_id' => $requester->id,
            'visibility' => 'public',
            'body' => '[i]Public comment[/i]',
        ]);
        $ticket->comments()->create([
            'user_id' => $solver->id,
            'visibility' => 'internal',
            'body' => '[u]Internal note[/u]',
        ]);

        $this->actingAs($solver)
            ->get(route('tickets.show', $ticket))
            ->assertOk()
            ->assertSee('<strong>Important</strong>', false)
            ->assertSee(
                '<a href="https://example.org/docs" target="_blank" rel="noopener noreferrer nofollow">https://example.org/docs</a>',
                false,
            )
            ->assertSee(
                '<a href="https://example.org/plain" target="_blank" rel="noopener noreferrer nofollow">https://example.org/plain</a>',
                false,
            )
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)
            ->assertSee('<em>Public comment</em>', false)
            ->assertSee('<u>Internal note</u>', false)
            ->assertSee('data-helpdesk-formatting', false);
    }

    public function test_internal_note_remains_hidden_from_requester_while_public_text_is_formatted(): void
    {
        $requester = $this->createUser($this->userRole);
        $solver = $this->createUser($this->solverRole);
        $ticket = $this->createTicket($requester);
        $ticket->comments()->create([
            'user_id' => $requester->id,
            'visibility' => 'public',
            'body' => '**Requester-visible comment**',
        ]);
        $ticket->comments()->create([
            'user_id' => $solver->id,
            'visibility' => 'internal',
            'body' => '[u]Staff-only formatting secret[/u]',
        ]);

        $this->actingAs($requester)
            ->get(route('tickets.show', $ticket))
            ->assertOk()
            ->assertSee('<strong>Requester-visible comment</strong>', false)
            ->assertDontSee('Staff-only formatting secret')
            ->assertDontSee('<u>Staff-only formatting secret</u>', false);
    }

    public function test_supported_textareas_are_marked_without_changing_stored_markup(): void
    {
        $requester = $this->createUser($this->userRole);
        $solver = $this->createUser($this->solverRole);
        $ticket = $this->createTicket($requester);
        $description = '**Stored description** [url]https://example.org/docs[/url]';

        $this->actingAs($requester)
            ->get(route('tickets.create'))
            ->assertOk()
            ->assertSee('data-helpdesk-formatting', false)
            ->assertSee('data-helpdesk-attachment-paste', false);

        $this->actingAs($requester)
            ->post(route('tickets.store'), [
                'subject' => 'Stored formatting markers',
                'description' => $description,
                'priority_id' => $this->priority->id,
                'category_id' => $this->category->id,
            ])
            ->assertRedirect(route('tickets.index'));

        $this->assertDatabaseHas('tickets', [
            'subject' => 'Stored formatting markers',
            'description' => $description,
        ]);

        $commentBody = '**Stored comment** [url]https://example.org[/url]';

        $this->actingAs($requester)
            ->post(route('tickets.comments.store', $ticket), ['body' => $commentBody])
            ->assertRedirect(route('tickets.show', $ticket));

        $this->assertDatabaseHas('ticket_comments', [
            'ticket_id' => $ticket->id,
            'visibility' => 'public',
            'body' => $commentBody,
        ]);

        $noteBody = '[u]Stored internal note[/u]';

        $this->actingAs($solver)
            ->post(route('tickets.internal-notes.store', $ticket), ['note_body' => $noteBody])
            ->assertRedirect(route('tickets.show', $ticket));

        $this->assertDatabaseHas('ticket_comments', [
            'ticket_id' => $ticket->id,
            'visibility' => 'internal',
            'body' => $noteBody,
        ]);
    }

    private function createUser(Role $role): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->roles()->attach($role);

        return $user;
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createTicket(User $requester, array $overrides = []): Ticket
    {
        return Ticket::query()->create(array_merge([
            'ticket_number' => '2026-001',
            'subject' => 'Formatting test ticket',
            'description' => 'Plain description',
            'visibility' => Ticket::VISIBILITY_PUBLIC,
            'requester_id' => $requester->id,
            'ticket_status_id' => $this->status->id,
            'ticket_priority_id' => $this->priority->id,
            'ticket_category_id' => $this->category->id,
        ], $overrides));
    }
}
