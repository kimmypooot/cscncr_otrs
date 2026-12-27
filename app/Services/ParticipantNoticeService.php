<?php

namespace App\Services;

use App\Mail\ParticipantNotice;
use App\Models\EmailLog;
use App\Models\EmailTemplate;
use App\Models\Participant;
use App\Models\ParticipantNotification;
use App\Models\StaffUser;
use App\Models\Training;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Sends one of the staff emails to selected participants of one training. */
class ParticipantNoticeService
{
    /** Consecutive failures that mean the mailbox is refusing, not one bad address. */
    private const GIVE_UP_AFTER = 3;

    /**
     * @param  list<int>  $ids
     * @param  list<UploadedFile>  $files
     * @return array{sent:int, failed:list<string>, skipped:int}
     */
    public function send(EmailTemplate $template, Training $training, array $ids, StaffUser $actor, ?string $zoomLink = null, array $files = []): array
    {
        // Ids of another office, another training or the wrong payment status
        // simply do not match; they are counted as skipped.
        $participants = Participant::query()
            ->forTraining($training)
            ->visibleTo($actor)
            ->whereKey($ids)
            ->whereIn('status', $template->recipients($training))
            ->inRosterOrder()
            ->get();

        // A closed tab must not stop half way with nothing recorded.
        ignore_user_abort(true);
        set_time_limit(300);

        $sent = [];
        $failed = [];
        $streak = 0;

        foreach ($participants as $participant) {
            if ($streak >= self::GIVE_UP_AFTER) {
                $failed[$participant->id] = $participant->fullName();

                continue;
            }

            try {
                EmailLog::send(
                    $participant->email,
                    new ParticipantNotice($template->key(), $participant, $training, $zoomLink, $files, $template),
                    $participant,
                );
                $sent[] = $participant->id;
                ParticipantNotification::tell($participant->id, $template->name, $training->name, 'We sent this to your email. Please check your inbox, and the spam folder too.');
                $streak = 0;
            } catch (Throwable $e) {
                Log::error('[participant-notice] not sent', ['participant' => $participant->id, 'error' => $e->getMessage()]);
                $failed[$participant->id] = $participant->fullName();
                $streak++;
            }
        }

        if ($participants->isNotEmpty()) {
            AuditLog::record(
                'PARTICIPANT_EMAIL_SENT',
                'training',
                $training->id,
                after: ['type' => $template->key(), 'sent' => $sent, 'failed' => array_keys($failed)],
                detail: sprintf('%s: %d sent, %d failed — %s', $template->name, count($sent), count($failed), $training->name),
            );
        }

        return ['sent' => count($sent), 'failed' => array_values($failed), 'skipped' => count($ids) - $participants->count()];
    }
}
