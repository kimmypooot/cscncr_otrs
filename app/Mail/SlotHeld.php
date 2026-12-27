<?php

namespace App\Mail;

use App\Models\EmailLog;
use App\Models\SlotRequest;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Tells somebody that a slot is held for them, and until when. */
class SlotHeld extends Mailable
{
    public function __construct(public SlotRequest $request) {}

    /** A failure is only logged: My Trainings shows the held slot too. */
    public static function notify(SlotRequest $request): void
    {
        try {
            EmailLog::send($request->email, new self($request), name: $request->name);
        } catch (Throwable $e) {
            Log::error('[slot-held] email not sent', ['slot_request_id' => $request->id, 'error' => $e->getMessage()]);
        }
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'A slot is held for you: ' . $this->request->training?->name);
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.slot-held');
    }
}
