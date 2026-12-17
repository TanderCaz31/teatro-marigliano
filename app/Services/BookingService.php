<?php

namespace App\Services;

use App\Models\Performance;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BookingService
{
    // Assigns the lowest free seat, excluding past or sold-out performances
    public function book(User $user, Performance $performance): Ticket
    {
        if ($performance->starts_at->isPast()) {
            throw ValidationException::withMessages(['ticket' => __('The chosen performance has already started.')]);
        }

        try {
            return DB::transaction(function () use ($user, $performance) {
                // Lock performance for this transaction
                $performance = Performance::lockForUpdate()->findOrFail($performance->id);
                $freeSeat = $this->firstFreeSeat($performance);

                if ($freeSeat === null) {
                    throw ValidationException::withMessages(['ticket' => __('Available seats for this performance have run out.')]);
                }

                return $user->tickets()->create([
                    'performance_id' => $performance->id,
                    'seat_number' => $freeSeat,
                ]);
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['ticket' => __('This seat has already been booked by another user. Please try again.')]);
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
