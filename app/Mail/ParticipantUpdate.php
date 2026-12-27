<?php

namespace App\Mail;

use App\Models\EmailLog;
use App\Models\Participant;
use App\Models\ParticipantProfile;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Tells a participant what the office did: added them, or decided about their payment, withdrawal, refund or mailed receipt. */
class ParticipantUpdate extends Mailable
{
    public const ADDED = 'You are registered';

    public const PAID = 'Payment confirmed';

    public const RECEIPT_REFUSED = 'Receipt not accepted';

    public const WITHDRAWN = 'Withdrawal approved';

    public const NOT_WITHDRAWN = 'Withdrawal not approved';

    public const REFUND = 'Refund update';

    public const MAILED_RECEIPT = 'Mailed receipt update';

    public function __construct(
        public Participant $participant,
        public string $news,
        public ?string $note = null,
    ) {}

    /** After the response, so a slow mail server does not hold up staff. A failure is only logged. */
    public static function sendLater(Participant $participant, string $news, ?string $note = null): void
    {
        if (trim((string) $participant->email) === '') {
            return;
        }

        defer(function () use ($participant, $news, $note): void {
            try {
                EmailLog::send($participant->email, new self($participant, $news, $note), $participant);
            } catch (Throwable $e) {
                Log::error('[participant-update] email not sent', [
                    'participant_id' => $participant->id,
                    'news'           => $news,
                    'error'          => $e->getMessage(),
                ]);
            }
        });
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->news . ': ' . $this->participant->training);
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.participant-update', with: [
            // Added by HRD with no account yet: the emailed code lets them set a password.
            'needsPassword' => $this->news === self::ADDED
                && ParticipantProfile::passwordHash(mb_strtolower(trim((string) $this->participant->email))) === null,
        ]);
    }
}
