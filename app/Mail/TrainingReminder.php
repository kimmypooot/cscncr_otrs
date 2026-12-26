<?php

namespace App\Mail;

use App\Models\Participant;
use App\Models\Training;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Sent by staff shortly before a training starts. */
class TrainingReminder extends Mailable
{
    use Queueable;

    public function __construct(public Participant $participant, public Training $training) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Reminder: ' . $this->training->name . ' - ' . $this->training->dateRange());
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.training-reminder', with: [
            'name'         => trim($this->participant->fname . ' ' . $this->participant->lname),
            'trainingName' => $this->training->name,
            'dates'        => $this->training->dateRange(),
            'venue'        => $this->training->location,
            'inPerson'     => in_array($this->training->mode, ['Face to Face', 'Hybrid'], true),
            'accountUrl'   => config('otrs.legacy_base_url') . '/proof_payment',
        ]);
    }
}
