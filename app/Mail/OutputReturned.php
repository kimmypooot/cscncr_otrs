<?php

namespace App\Mail;

use App\Models\Participant;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Tells a participant that a day's output was returned, and why. */
class OutputReturned extends Mailable
{
    public function __construct(
        public Participant $participant,
        public int $day,
        public string $remark,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Day {$this->day} output returned: " . $this->participant->training);
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.output-returned');
    }
}
