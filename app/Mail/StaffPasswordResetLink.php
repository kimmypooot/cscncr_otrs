<?php

namespace App\Mail;

use App\Support\PasswordResetTokens;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * The password-reset link, sent to the address already on the staff record.
 *
 * The raw token exists in exactly two places: this message, and the recipient's
 * inbox. Only its SHA-256 hash is stored (see App\Support\PasswordResetTokens),
 * so a database read cannot recover a live link.
 *
 * ---------------------------------------------------------------------------
 * MAILBOX: this is NOT yet the mailbox the legacy app uses
 * ---------------------------------------------------------------------------
 *
 * The legacy admin/forgot_pw.php sends this from the webhost mailbox
 * (MAIL_WEBHOST_USER / MAIL_WEBHOST_PASS), one of four distinct Gmail accounts
 * the office sends from — HRD, general OTRS, webhost, and backup notifications.
 * otrs_v2's .env currently wires only the HRD mailbox, so this message goes out
 * on the configured default mailer and the global From address.
 *
 * To restore parity, a second mailer needs adding to config/mail.php backed by
 * new .env keys, and this envelope needs `mailer:`/`from:` pointed at it. Both
 * of those files are outside this module's ownership; the keys required are
 * reported with the module rather than guessed at here.
 */
class StaffPasswordResetLink extends Mailable
{
    use Queueable;
    use SerializesModels;

    /**
     * @param  string  $resetUrl  Already contains the raw token. Never logged.
     */
    public function __construct(
        public string $name,
        public string $resetUrl,
    ) {
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Password Reset — CSC NCR Online Training Registration System (OTRS)',
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.staff-password-reset-link',
            with: [
                'name'       => $this->name,
                'resetUrl'   => $this->resetUrl,
                'ttlMinutes' => PasswordResetTokens::TTL_MINUTES,
            ],
        );
    }
}
