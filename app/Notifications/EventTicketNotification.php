<?php

namespace App\Notifications;

use App\Models\EventRegistration;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Email tiket QR pendaftar event (cadangan bila pengunjung tidak menyimpan layar tiket).
 */
class EventTicketNotification extends Notification
{
    public function __construct(
        protected EventRegistration $registration,
        protected string $lang = 'id'
    ) {
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $r = $this->registration->loadMissing('event');
        $en = $this->lang === 'en';

        return (new MailMessage)
            ->subject(($en ? 'Your ticket · ' : 'Tiket Anda · ') . $r->event->title . ' (' . $r->ticket_code . ')')
            ->view('emails.event-ticket', [
                'r' => $r,
                'event' => $r->event,
                'en' => $en,
                'url' => $r->ticketUrl($this->lang),
            ]);
    }
}
