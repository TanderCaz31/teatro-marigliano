<?php

namespace App\Services;

use App\Models\Performance;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;
use Throwable;

class BookingService
{
    public const MAX_ATTEMPTS = 5;

    // Assigns the lowest free seat, excluding past or sold-out performances
    public function book(User $user, Performance $performance): Ticket
    {
        if ($performance->starts_at->isPast()) {
            throw ValidationException::withMessages(['ticket' => "L'esibizione selezionata è già incominciata."]);
        }

        // Accounting for concurrency conflicts
        try {
            return retry(
                times: self::MAX_ATTEMPTS,
                callback: function () use ($user, $performance): Ticket {
                    $freeSeat = $this->firstFreeSeat($performance);

                    if ($freeSeat === null) {
                        throw ValidationException::withMessages(['ticket' => 'Sono esauriti i posti disponibili per questa esibizione.']);
                    }

                    return $user->tickets()->create([
                        'performance_id' => $performance->id,
                        'seat_number' => $freeSeat,
                    ]);
                },
                sleepMilliseconds: 20,
                when: fn (Throwable $e) => $e instanceof UniqueConstraintViolationException
            );
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['ticket' => 'Il posto è stato appena prenotato da un altro utente. Si prega di riprovare la prenotazione.']);
        }
    }

    // Goes through all the seats and returns the first available one
    private function firstFreeSeat(Performance $performance): ?int
    {
        $takenSeats = $performance->tickets()->pluck('seat_number');

        for ($seat = 1; $seat <= $performance->capacity; $seat++) {
            if (! $takenSeats->contains($seat)) {
                return $seat;
            }
        }

        return null;
    }
}
