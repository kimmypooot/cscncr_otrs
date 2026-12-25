<?php

namespace App\Mail;

use App\Models\Participant;
use App\Models\Training;
use Illuminate\Bus\Queueable;
use Illuminate\Http\UploadedFile;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use UnexpectedValueException;

/**
 * The three emails staff send to a training's participants.
 *
 * Ports of the legacy send_email-ack.php, send_email-link.php and
 * send_email-adv.php. The field-office copies of those files had drifted from
 * HRD's (older signatory, another bank account); there is one text here.
 */
class ParticipantNotice extends Mailable
{
    use Queueable;

    public const ACKNOWLEDGMENT = 'acknowledgment';

    public const ZOOM_LINK = 'zoom';

    public const ADVISORY = 'advisory';

    /** Which payment statuses each email may go to, as the legacy page enforced. */
    public const RECIPIENTS = [
        self::ACKNOWLEDGMENT => Participant::PAYMENT_STATUSES,
        self::ZOOM_LINK      => [Participant::STATUS_PAID, Participant::STATUS_PROMISSORY_NOTE],
        self::ADVISORY       => [Participant::STATUS_PENDING],
    ];

    public const LABELS = [
        self::ACKNOWLEDGMENT => 'Acknowledgment Letter',
        self::ZOOM_LINK      => 'Zoom Link',
        self::ADVISORY       => 'Training Advisory',
    ];

    /** @param  list<UploadedFile>  $files */
    public function __construct(
        public string $type,
        public Participant $participant,
        public Training $training,
        public ?string $zoomLink = null,
        private readonly array $files = [],
    ) {}

    public function envelope(): Envelope
    {
        $training = $this->participant->training . ' - ' . $this->participant->date_training;

        return new Envelope(subject: match ($this->type) {
            self::ACKNOWLEDGMENT => 'Acknowledgment Letter - ' . $training,
            self::ZOOM_LINK      => 'Zoom Link for Training: ' . $training,
            self::ADVISORY       => 'Training Advisory - ' . $training,
            default              => throw new UnexpectedValueException('No such email: ' . $this->type),
        });
    }

    public function content(): Content
    {
        $deadline = $this->training->deadline;

        $view = match ($this->type) {
            self::ACKNOWLEDGMENT => 'mail.participant-acknowledgment',
            self::ZOOM_LINK      => 'mail.participant-zoom',
            self::ADVISORY       => 'mail.participant-advisory',
            default              => throw new UnexpectedValueException('No such email: ' . $this->type),
        };

        return new Content(markdown: $view, with: [
            'name'         => trim($this->participant->fname . ' ' . $this->participant->lname),
            'trainingName' => $this->participant->training,
            'dates'        => $this->participant->date_training,
            'venue'        => $this->training->location,
            'fee'          => 'Php ' . number_format(Training::feeAmount($this->training->fee), 2),
            'status'       => $this->participant->status,
            'deadline'     => $deadline?->format('F j, Y'),
            'overdue'      => $deadline === null || $this->training->deadlinePassed(),
            'hasFiles'     => $this->files !== [],
            'proofUrl'     => config('otrs.legacy_base_url') . '/proof_payment',
        ]);
    }

    /** @return list<Attachment> */
    public function attachments(): array
    {
        return array_map(
            fn (UploadedFile $file) => Attachment::fromPath($file->getRealPath())
                ->as(basename($file->getClientOriginalName()))
                ->withMime((string) $file->getMimeType()),
            $this->files,
        );
    }
}
