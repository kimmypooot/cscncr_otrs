<?php

namespace App\Mail;

use App\Models\AgencyRequest;
use App\Models\EmailLog;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Tells whoever asked for an agency training what HRD did with the request. */
class AgencyRequestUpdate extends Mailable
{
    public function __construct(public AgencyRequest $request, public ?string $note = null) {}

    /** After the response, so a slow mail server does not hold up staff. A failure is only logged. */
    public static function sendLater(AgencyRequest $request, ?string $note = null): void
    {
        defer(function () use ($request, $note): void {
            try {
                EmailLog::send($request->email, new self($request, $note), name: $request->requester_name);
            } catch (Throwable $e) {
                Log::error('[agency-request-update] email not sent', ['agency_request_id' => $request->id, 'error' => $e->getMessage()]);
            }
        });
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Training request update: ' . $this->request->title);
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.agency-request-update');
    }
}
