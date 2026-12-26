<?php

namespace App\Mail;

use App\Models\IssuedCertificate;
use App\Services\SecureStorage;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** A participant's certificate, attached. */
class CertificateIssued extends Mailable
{
    public function __construct(public IssuedCertificate $certificate) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->certificate->type->label() . ': ' . $this->certificate->training_name);
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.certificate-issued');
    }

    /** @return list<Attachment> */
    public function attachments(): array
    {
        return [
            Attachment::fromPath((string) SecureStorage::resolveCertificatePath($this->certificate->file_path))
                ->as($this->certificate->fileName())
                ->withMime('application/pdf'),
        ];
    }
}
