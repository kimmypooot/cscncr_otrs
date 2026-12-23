<?php

namespace App\Mail;

use App\Models\Participant;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Acknowledgement sent to a participant once their registration is recorded.
 *
 * This message carries the payment instructions, so it is functionally part of
 * registration rather than a nicety — a participant who does not receive it
 * does not know how to pay or where to send proof. Its failure is logged and
 * surfaced on the confirmation screen, which repeats the same details so the
 * information is never only in an email that may not have arrived.
 */
class RegistrationReceived extends Mailable
{
    use Queueable;
    use SerializesModels;

    public function __construct(public Participant $participant)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->participant->training . ' — registration received',
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.registration-received',
            with: [
                'name'     => $this->participant->fullName(),
                'training' => $this->participant->training,
                'dates'    => $this->participant->date_training,
            ],
        );
    }
}
