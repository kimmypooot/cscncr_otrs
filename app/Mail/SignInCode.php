<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class SignInCode extends Mailable
{
    public function __construct(public string $code, public int $minutes)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Your CSC NCR OTRS sign-in code');
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.sign-in-code');
    }
}
