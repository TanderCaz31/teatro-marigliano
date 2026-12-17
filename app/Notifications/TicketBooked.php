<?php

namespace App\Notifications;

use App\Models\Ticket;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class TicketBooked extends Notification
{
    use Queueable;

    /**
     * Create a new notification instance.
     */
    public function __construct(public Ticket $ticket)
    {
        //
    }

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(object $notifiable): MailMessage
    {
        $performance = $this->ticket->performance;

        return (new MailMessage)
            ->subject(__('Teatro Marigliano - Booking confirmed for :title', ['title' => $performance->show->title]))
            ->greeting(__('Hello :name,', ['name' => $notifiable->name]))
            ->line(__('Your booking for :title has been confirmed.', ['title' => $performance->show->title]))
            ->line(__('Date: :date', ['date' => $performance->starts_at->translatedFormat('d F Y, H:i')]))
            ->line(__('Venue: :venue', ['venue' => $performance->venue->name]))
            ->line(__('Seat: :seat', ['seat' => $this->ticket->seat_code]))
            ->line(__('Thanks to our online ticketing system, there is no need to bring a paper ticket on the day of the performance.'))
            ->action(__('My tickets'), route('tickets.index'))
            ->salutation(__('Thank you for your booking, Teatro Marigliano'));
    }
}
