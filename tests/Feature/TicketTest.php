<?php

namespace Tests\Feature;

use App\Enums\RoleEnum;
use App\Models\Performance;
use App\Models\Show;
use App\Models\Ticket;
use App\Models\User;
use App\Models\Venue;
use App\Services\BookingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class TicketTest extends TestCase
{
    use RefreshDatabase;

    public function test_ticket_has_access_to_venue_and_performance(): void
    {
        $ticket = Ticket::factory()->create();

        $this->assertInstanceOf(Performance::class, $ticket->performance);
        $this->assertInstanceOf(Show::class, $ticket->performance->show);
        $this->assertInstanceOf(Venue::class, $ticket->performance->venue);
    }

    public function test_seat_code_is_calculated_from_the_venue_layout(): void
    {
        $user = User::factory()->create();
        $venue = Venue::factory()->create(['total_seats' => 72, 'rows' => 12]);
        $performance = Performance::factory()->create(['venue_id' => $venue->id]);

        $firstSeat = Ticket::factory()->create(['user_id' => $user->id, 'performance_id' => $performance->id, 'seat_number' => 1]); // A1
        $secondRow = Ticket::factory()->create(['user_id' => $user->id, 'performance_id' => $performance->id, 'seat_number' => 7]); // B1
        $lastSeat = Ticket::factory()->create(['user_id' => $user->id, 'performance_id' => $performance->id, 'seat_number' => 72]); // L6

        $this->assertSame('A1', $firstSeat->seat_code);
        $this->assertSame('B1', $secondRow->seat_code);
        $this->assertSame('L6', $lastSeat->seat_code);
    }

    // - Tickets index page -
    public function test_guests_cannot_see_the_tickets_page(): void
    {
        $this->get(route('tickets.index'))
            ->assertRedirect(route('login'));
    }

    public function test_tickets_page_shows_only_own_tickets(): void
    {
        $user = User::factory()->create();
        $user2 = User::factory()->create();
        $perf1 = Performance::factory()->create();
        $perf2 = Performance::factory()->create();

        Ticket::factory()->create(['user_id' => $user->id, 'performance_id' => $perf1->id]);
        Ticket::factory()->create(['user_id' => $user->id, 'performance_id' => $perf2->id]);
        Ticket::factory()->create(['user_id' => $user2->id, 'performance_id' => $perf2->id]);

        $this->actingAs($user)
            ->get(route('tickets.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Tickets/Index')
                ->has('tickets', 2)
            );
    }

    // - BookingService & Booking logic -
    public function test_guests_cannot_book(): void
    {
        $performance = Performance::factory()->create();

        $this->post(route('tickets.store', $performance))
            ->assertRedirect(route('login'));

        $this->assertDatabaseCount('tickets', 0);
    }

    public function test_booking_assigns_the_lowest_free_seat(): void
    {
        $user = User::factory()->create();
        $user2 = User::factory()->create();
        $performance = Performance::factory()->create();
        Ticket::factory()->create(['user_id' => $user2->id, 'performance_id' => $performance->id, 'seat_number' => 1]);
        Ticket::factory()->create(['user_id' => $user2->id, 'performance_id' => $performance->id, 'seat_number' => 3]);

        $this->actingAs($user)
            ->post(route('tickets.store', $performance))
            ->assertRedirect(route('tickets.index'));

        $this->assertDatabaseHas('tickets', [
            'user_id' => $user->id,
            'performance_id' => $performance->id,
            'seat_number' => 2,
        ]);
    }

    public function test_cannot_book_sold_out_performance(): void
    {
        $user = User::factory()->create();
        $user2 = User::factory()->create();
        $performance = Performance::factory()->create(['capacity' => 1]);
        Ticket::factory()->create(['user_id' => $user2->id, 'performance_id' => $performance->id]);

        $this->actingAs($user)
            ->post(route('tickets.store', $performance))
            ->assertSessionHasErrors('ticket');

        $this->assertDatabaseCount('tickets', 1);
    }

    public function test_past_performance_cannot_be_booked(): void
    {
        $user = User::factory()->create();
        $performance = Performance::factory()->past()->create();

        $this->actingAs($user)
            ->post(route('tickets.store', $performance))
            ->assertSessionHasErrors('ticket');

        $this->assertDatabaseCount('tickets', 0);
    }

    public function test_booking_survives_concurrent_booking_of_the_same_seat(): void
    {
        $lateUser = User::factory()->create();
        $earlyUser = User::factory()->create();
        $performance = Performance::factory()->create();

        // listener on creation
        Ticket::creating(function (Ticket $ticket) use ($earlyUser) {
            // only once
            if ($earlyUser->tickets()->count()) {
                return;
            }

            // pretend another request just booked $ticket->seat_number
            DB::table('tickets')->insert([
                'user_id' => $earlyUser->id,
                'performance_id' => $ticket->performance_id,
                'seat_number' => $ticket->seat_number,
            ]);
        });

        // simulate a concurrent booking which will have its seat stolen
        app(BookingService::class)->book($lateUser, $performance);

        $this->assertDatabaseCount('tickets', 2);
        $this->assertDatabaseHas('tickets', ['user_id' => $earlyUser->id, 'seat_number' => 1]);
        $this->assertDatabaseHas('tickets', ['user_id' => $lateUser->id, 'seat_number' => 2]);
    }

    public function test_booking_fails_gracefully_when_every_attempt_collides(): void
    {
        $lateUser = User::factory()->create();
        $earlyUser = User::factory()->create();
        $performance = Performance::factory()->create(['capacity' => 10]);

        // listener on creation
        Ticket::creating(function (Ticket $ticket) use ($earlyUser) {
            // pretend another request just booked $ticket->seat_number
            DB::table('tickets')->insert([
                'user_id' => $earlyUser->id,
                'performance_id' => $ticket->performance_id,
                'seat_number' => $ticket->seat_number,
            ]);
        });

        // simulate a concurrent booking which will have its seat stolen every time
        $this->actingAs($lateUser)
            ->post(route('tickets.store', $performance))
            ->assertSessionHasErrors(['ticket' => 'Il posto è stato appena prenotato da un altro utente. Si prega di riprovare la prenotazione.']);

        $this->assertDatabaseCount('tickets', BookingService::MAX_ATTEMPTS);
        $this->assertDatabaseMissing('tickets', ['user_id' => $lateUser->id]);
    }

    public function test_booking_fails_gracefully_when_collision_on_last_free_seat(): void
    {
        $lateUser = User::factory()->create();
        $earlyUser = User::factory()->create();
        $performance = Performance::factory()->create(['capacity' => 1]);

        // listener on creation
        Ticket::creating(function (Ticket $ticket) use ($earlyUser) {
            // pretend another request just booked $ticket->seat_number
            DB::table('tickets')->insert([
                'user_id' => $earlyUser->id,
                'performance_id' => $ticket->performance_id,
                'seat_number' => $ticket->seat_number,
            ]);
        });

        $this->actingAs($lateUser)
            ->post(route('tickets.store', $performance))
            ->assertSessionHasErrors(['ticket' => 'Sono esauriti i posti disponibili per questa esibizione.']);

        $this->assertDatabaseCount('tickets', 1);
    }

    // - Cancellation -
    public function test_user_can_cancel_their_upcoming_ticket(): void
    {
        $user = User::factory()->create();
        $performance = Performance::factory()->create();
        $ticket = Ticket::factory()->create(['user_id' => $user->id, 'performance_id' => $performance->id]);

        $this->actingAs($user)
            ->delete(route('tickets.destroy', $ticket))
            ->assertRedirect(route('tickets.index'));

        $this->assertModelMissing($ticket);
    }

    public function test_user_cannot_cancel_someone_elses_ticket(): void
    {
        $user = User::factory()->create();
        $user2 = User::factory()->create();
        $performance = Performance::factory()->create();
        $ticket = Ticket::factory()->create(['user_id' => $user->id, 'performance_id' => $performance->id]);

        $this->actingAs($user2)
            ->delete(route('tickets.destroy', $ticket))
            ->assertForbidden();

        $this->assertModelExists($ticket);
    }

    public function test_ticket_for_a_past_performance_cannot_be_cancelled(): void
    {
        $user = User::factory()->create();
        $performance = Performance::factory()->past()->create();
        $ticket = Ticket::factory()->create(['user_id' => $user->id, 'performance_id' => $performance->id]);

        $this->actingAs($user)
            ->delete(route('tickets.destroy', $ticket))
            ->assertForbidden();

        $this->assertModelExists($ticket);
    }

    public function test_admin_can_cancel_someone_elses_upcoming_ticket(): void
    {
        $admin = User::factory()->create(['role' => RoleEnum::ADMIN]);
        $user2 = User::factory()->create();
        $performance = Performance::factory()->create();
        $ticket = Ticket::factory()->create(['user_id' => $user2->id, 'performance_id' => $performance->id, 'seat_number' => 1]);

        $this->actingAs($admin)
            ->delete(route('tickets.destroy', $ticket))
            ->assertRedirect(route('tickets.index'));

        $this->assertModelMissing($ticket);
    }

    public function test_admin_can_cancel_their_own_upcoming_ticket(): void
    {
        $admin = User::factory()->create(['role' => RoleEnum::ADMIN]);
        $performance = Performance::factory()->create();
        $ticket = Ticket::factory()->create(['user_id' => $admin->id, 'performance_id' => $performance->id, 'seat_number' => 1]);

        $this->actingAs($admin)
            ->delete(route('tickets.destroy', $ticket))
            ->assertRedirect(route('tickets.index'));

        $this->assertModelMissing($ticket);
    }

    public function test_admin_cannot_cancel_a_ticket_for_a_past_performance(): void
    {
        $admin = User::factory()->create(['role' => RoleEnum::ADMIN]);
        $owner = User::factory()->create();
        $performance = Performance::factory()->past()->create();
        $ticket = Ticket::factory()->create(['user_id' => $owner->id, 'performance_id' => $performance->id, 'seat_number' => 1]);

        $this->actingAs($admin)
            ->delete(route('tickets.destroy', $ticket))
            ->assertForbidden();

        $this->assertModelExists($ticket);
    }

    public function test_admin_can_see_every_ticket_(): void
    {
        $user = User::factory()->create();
        $admin = User::factory()->create(['role' => RoleEnum::ADMIN]);
        $upcoming = Performance::factory()->create();
        $past = Performance::factory()->past()->create();

        Ticket::factory()->create(['user_id' => $user->id, 'performance_id' => $upcoming->id]);
        Ticket::factory()->create(['user_id' => $user->id, 'performance_id' => $past->id]);

        $this->actingAs($admin)
            ->get(route('tickets.index', ['showAll' => 1]))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('showAll', true)
                ->has('tickets', 2)
                ->where('tickets.0.user.name', $user->name)
            );
    }
}
