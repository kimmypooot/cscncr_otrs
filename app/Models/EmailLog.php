<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * One email OTRS tried to send. Never its text: some carry a code or a link.
 *
 * @property int $id
 * @property int|null $participant_id
 * @property string|null $recipient_name
 * @property string $recipient_email
 * @property string $subject
 * @property bool $sent
 * @property string|null $sent_by
 * @property CarbonImmutable $created_at
 */
class EmailLog extends Model
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['sent' => 'boolean'];
    }

    /**
     * Sends an email and records whether the mail server took it. Every email goes
     * through here; a failure is recorded and thrown on, for the caller to handle.
     */
    public static function send(string $to, Mailable $mail, ?Participant $participant = null, ?string $name = null): void
    {
        try {
            Mail::to($to, $name)->send($mail);
        } catch (Throwable $e) {
            self::write($to, $mail, $participant, $name, false);

            throw $e;
        }

        self::write($to, $mail, $participant, $name, true);
    }

    /** Not being able to write the log must not turn a sent email into a failure. */
    private static function write(string $to, Mailable $mail, ?Participant $participant, ?string $name, bool $sent): void
    {
        try {
            $subject = method_exists($mail, 'envelope') ? $mail->envelope()->subject : null;

            (new self)->forceFill([
                'participant_id'  => $participant?->id,
                'recipient_name'  => mb_substr($participant?->fullName() ?? (string) $name, 0, 254) ?: null,
                'recipient_email' => mb_substr($to, 0, 254),
                'subject'         => mb_substr($subject ?? class_basename($mail), 0, 254),
                'sent'            => $sent,
                'sent_by'         => auth()->user()?->username,
            ])->save();
        } catch (Throwable $e) {
            Log::error('[email-log] not written', ['sent' => $sent, 'error' => $e->getMessage()]);
        }
    }

    /**
     * HRD sees every email. A field office sees those to its own participants.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeVisibleTo(Builder $query, ?StaffUser $user): Builder
    {
        return $user?->isHrdAdmin()
            ? $query
            : $query->whereIn('participant_id', Participant::query()->visibleTo($user)->select('id'));
    }
}
