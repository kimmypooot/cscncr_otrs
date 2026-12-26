<?php

namespace App\Mail;

use App\Models\EmailTemplate;
use App\Models\Participant;
use App\Models\Training;
use App\Support\EmailFillIns;
use Illuminate\Bus\Queueable;
use Illuminate\Http\UploadedFile;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use UnexpectedValueException;

/**
 * An email staff send to a training's participants, worded by its EmailTemplate.
 *
 * The three built-in ones are ports of the legacy send_email-ack.php, send_email-link.php and
 * send_email-adv.php. The field-office copies of those files had drifted from
 * HRD's (older signatory, another bank account); there is one text now, in
 * resources/email-templates until HRD edits it.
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

    public const SUBJECTS = [
        self::ACKNOWLEDGMENT => 'Acknowledgment Letter - {training_title} - {training_dates}',
        self::ZOOM_LINK      => 'Zoom Link for Training: {training_title} - {training_dates}',
        self::ADVISORY       => 'Training Advisory - {training_title} - {training_dates}',
    ];

    private readonly EmailTemplate $template;

    /**
     * @param  string  $type  EmailTemplate::key()
     * @param  list<UploadedFile>  $files
     * @param  EmailTemplate|null  $template  Wording not saved yet, for the preview.
     */
    public function __construct(
        public string $type,
        public Participant $participant,
        public Training $training,
        public ?string $zoomLink = null,
        private readonly array $files = [],
        ?EmailTemplate $template = null,
    ) {
        $this->template = $template
            ?? EmailTemplate::findByKey($type)
            ?? throw new UnexpectedValueException('No such email: ' . $type);
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: strtr($this->template->subject, $this->values()));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.participant-notice', with: [
            'parts'    => EmailFillIns::parts($this->template->body, $this->values()),
            'proofUrl' => config('otrs.legacy_base_url') . '/proof_payment',
            'proofLabel' => $this->type === self::ADVISORY ? 'Submit Proof of Payment' : 'Upload Proof of Payment',
            'zoomLink' => $this->zoomLink,
        ]);
    }

    /** @return array<string,string> */
    private function values(): array
    {
        return EmailFillIns::values($this->participant, $this->training, $this->zoomLink, $this->files !== []);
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
