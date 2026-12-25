<?php

namespace App\Services;

use App\Models\Participant;
use App\Models\StaffUser;
use App\Models\Training;
use App\Support\CertificatePdf;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Issuing training certificates.
 *
 * Port of the legacy admin/hrd/generate_certificates.php, with the PDF layout
 * reproduced byte-for-byte (see App\Support\CertificatePdf) and three things
 * deliberately changed:
 *
 *  1. CERTIFICATES COME FROM PARTICIPANT ROWS, NOT A CSV. The legacy endpoint
 *     accepted an uploaded spreadsheet of names and trusted it. Nothing checked
 *     that a name on it belonged to anyone who had registered, let alone
 *     attended — the office's own roster was never consulted. Here the only
 *     source of a name is a `participants` row whose `status_training` is
 *     'Completed' (565 of 22,866 today), and issueFor() refuses outright
 *     otherwise. Issuing a certificate to someone who did not attend is the
 *     failure that matters in this module; it is checked in the service rather
 *     than in a FormRequest so that no future caller can route around it.
 *
 *  2. EACH CERTIFICATE IS RECORDED. The legacy output was one multi-page PDF
 *     per batch, saved under a random filename and referenced from nowhere, so
 *     "does this person have a certificate?" had no answer. Each run now writes
 *     one single-page PDF and stores its path on `participants.cert_file`, in
 *     the same legacy-relative shape every other file column uses.
 *
 *  3. NOTHING IS PRUNED. The legacy endpoint deleted any certificate PDF older
 *     than seven days on every run, which was safe only because no row pointed
 *     at one. Now that `cert_file` does, that cleanup would turn into silent
 *     data loss, so it is not carried over.
 *
 * Authorisation is per-record and delegated to ParticipantService::
 * assertCanManage() — the same check payments and deletions use. A field office
 * may issue and download for its own office only; HRD may do any. It is NOT
 * enough that the list the caller saw was scoped: a scoped list does not stop
 * someone posting another office's participant id.
 */
class CertificateService
{
    public function __construct(private readonly ParticipantService $participants)
    {
    }

    /**
     * The vocabulary for the "(Credit of [N] <type> Training Hours)" line.
     *
     * The legacy form took this as free text, which is why the column it was
     * never stored in cannot be audited. These are the three levels the
     * `trainings.level` column already uses, so a certificate's wording matches
     * the programme it was issued for.
     *
     * @var list<string>
     */
    public const HOUR_TYPES = Training::LEVELS;

    /** Matches the legacy batch cap: one page per certificate, 500 pages a run. */
    public const MAX_PER_BATCH = 500;

    /**
     * Issue one participant's certificate, returning the stored path.
     *
     * Regeneration is intentional and overwrites in place: the hours or the
     * level are the kind of thing that gets corrected after the fact, and a
     * second file under a second name would leave two certificates in
     * circulation for one person.
     */
    public function issueFor(
        Participant $participant,
        int $hours,
        string $hourType,
        StaffUser $actor,
    ): string {
        $this->participants->assertCanManage($actor, $participant);

        if (! $participant->hasCompletedTraining()) {
            // Not a 403: the caller is entitled to this record, the record is
            // simply not eligible. Surfacing it as a validation error keeps the
            // distinction visible in the response instead of reading as a
            // permissions problem.
            throw ValidationException::withMessages([
                'participant' => $participant->fullName()
                    . ' is not recorded as having completed this training.',
            ]);
        }

        if (! in_array($hourType, self::HOUR_TYPES, true)) {
            throw ValidationException::withMessages([
                'hour_type' => 'That is not a training level.',
            ]);
        }

        $storedPath = $this->storedPathFor($participant);
        $target = SecureStorage::writeTargetForCertificate($storedPath);

        $pdf = new CertificatePdf();
        $pdf->SetAutoPageBreak(true, 20);
        $pdf->addCertificate(
            // rosterName(), not fullName(): the legacy generator uppercased
            // whatever the CSV held, and the CSV was a roster export — surname
            // first, in capitals. fullName() preserves the stored mixed case,
            // which is not what the office's certificates read like.
            $participant->rosterName(),
            (string) $participant->training,
            (string) $hours,
            $hourType,
            $this->certificateDateText($participant),
        );
        $pdf->Output($target, 'F');

        if (! is_file($target)) {
            throw new RuntimeException('The certificate PDF was not written: ' . $storedPath);
        }

        $before = ['cert_file' => $participant->cert_file];

        $participant->forceFill(['cert_file' => $storedPath])->save();

        AuditLog::record(
            'CERTIFICATE_GENERATED',
            'participant',
            $participant->id,
            before: $before,
            after: [
                'cert_file'  => $storedPath,
                'hours'      => $hours,
                'hour_type'  => $hourType,
            ],
            detail: $participant->rosterName() . ' — ' . ($participant->training ?: 'unknown training')
                . ' (' . $hours . ' ' . $hourType . ' hours)',
        );

        return $storedPath;
    }

    /**
     * Issue for every completed participant of one programme that this account
     * may act on and who has no certificate yet.
     *
     * Leaving out those who have one is what lets a second run carry on past
     * MAX_PER_BATCH. Correcting an issued certificate is issueFor().
     *
     * Scoped by visibleTo() AND re-checked per record inside issueFor(), which
     * is not belt-and-braces: visibleTo() decides what the caller can see,
     * assertCanManage() decides what the caller can change, and only the second
     * one is a guarantee about a row the caller named.
     *
     * @return array{issued:int,skipped:int,remaining:int}
     */
    public function issueForTraining(
        Training $training,
        int $hours,
        string $hourType,
        StaffUser $actor,
        int $limit = self::MAX_PER_BATCH,
    ): array {
        $eligibleQuery = Participant::query()
            ->forTraining($training)
            ->visibleTo($actor)
            ->where('status_training', Participant::TRAINING_COMPLETED)
            ->where(fn ($query) => $query->whereNull('cert_file')->orWhere('cert_file', ''));

        // MAX_PER_BATCH is the legacy cap and still a sensible one — each
        // certificate is a full PDF render against a shared-hosting PHP process.
        // What the legacy endpoint did NOT do is say so: it rejected an
        // oversized CSV outright. Here the batch runs and reports what it did
        // not reach, so a large programme is a second click rather than a
        // silently short stack of certificates.
        $total = (clone $eligibleQuery)->count();

        $eligible = $eligibleQuery
            ->inRosterOrder()
            ->limit($limit)
            ->get();

        $issued = 0;
        $skipped = 0;

        foreach ($eligible as $participant) {
            // A row that slipped out of eligibility between the query and here
            // is skipped rather than failing the whole batch — the office is
            // issuing a stack of certificates, and one stale row should not
            // cost it the other 499.
            if (! $this->participants->canManage($actor, $participant)
                || ! $participant->hasCompletedTraining()) {
                $skipped++;

                continue;
            }

            $this->issueFor($participant, $hours, $hourType, $actor);
            $issued++;
        }

        $remaining = max(0, $total - $issued - $skipped);

        AuditLog::record(
            'CERTIFICATES_ISSUED',
            'training',
            $training->id,
            after: [
                'issued'    => $issued,
                'skipped'   => $skipped,
                'remaining' => $remaining,
                'hours'     => $hours,
                'hour_type' => $hourType,
            ],
            detail: $issued . ' certificate(s) issued for ' . $training->name,
        );

        return ['issued' => $issued, 'skipped' => $skipped, 'remaining' => $remaining];
    }

    /**
     * The real path of a participant's certificate, or null.
     *
     * The ONLY way the bytes are reached. The path is re-derived from the
     * participant's own row and resolved through SecureStorage, whose realpath
     * containment check is the last line of defence against a stored value that
     * has been tampered with. No caller ever supplies a path or a filename.
     */
    public function resolveFor(Participant $participant, StaffUser $actor): ?string
    {
        $this->participants->assertCanManage($actor, $participant);

        return SecureStorage::resolveCertificatePath($participant->cert_file);
    }

    /** Whether a participant's certificate is actually on disk right now. */
    public function exists(Participant $participant): bool
    {
        return SecureStorage::resolveCertificatePath($participant->cert_file) !== null;
    }

    public function recordDownload(Participant $participant, string $realPath): void
    {
        AuditLog::record(
            'CERTIFICATE_DOWNLOADED',
            'participant',
            $participant->id,
            detail: $participant->rosterName() . ' — ' . basename($realPath),
        );
    }

    // ------------------------------------------------------------- pathing

    /**
     * Where this participant's certificate is stored.
     *
     * Keeps the legacy relative shape — "admin/hrd/certificates/<programme>/
     * <dates>/<name>-<id>.pdf" — because that is the shape every file column in
     * `participants` holds and the shape SecureStorage strips and re-roots. The
     * bytes themselves live outside the web root; this string is an identifier,
     * not a URL, and must never be turned into one.
     *
     * Directory layout mirrors the outputs tree that submit_proof_payment.php
     * builds (programme / date range / person) so the two are navigable the
     * same way on disk.
     *
     * The participant id is appended to the filename because names are not
     * unique — two people with the same name on one programme would otherwise
     * share a file, and the second issue would silently overwrite the first.
     */
    private function storedPathFor(Participant $participant): string
    {
        return 'admin/hrd/certificates/'
            . self::safeSegment((string) $participant->training) . '/'
            . self::safeSegment($this->dateFolderFor($participant)) . '/'
            . self::safeSegment($participant->rosterName()) . '-' . $participant->id . '.pdf';
    }

    /** "2026-03-02_to_2026-03-04", or just the start date — the legacy rule. */
    public static function dateFolderFor(Participant $participant): string
    {
        $start = $participant->training_start_date?->toDateString() ?? '';
        $end = $participant->training_end_date?->toDateString() ?? '';

        if ($start === '') {
            return 'undated';
        }

        return ($end !== '' && $end !== $start) ? $start . '_to_' . $end : $start;
    }

    /**
     * The dates as the certificate prints them.
     *
     * `date_training` is the denormalised human string the legacy app wrote at
     * registration ("March 02-04, 2026") and is what the office's existing
     * certificates read. Falling back to the ISO dates is better than printing
     * nothing for the rows where it is empty.
     */
    private function certificateDateText(Participant $participant): string
    {
        $stored = trim((string) $participant->date_training);

        return $stored !== '' ? $stored : $this->dateFolderFor($participant);
    }

    /**
     * One safe path segment.
     *
     * Adapted from the legacy cleanFileName() in submit_proof_payment.php, with
     * two deliberate differences, since certificates have no existing stored
     * paths to stay byte-compatible with:
     *
     *  - Backslash is replaced too. The legacy regex looks like it covers it
     *    but does not: in a single-quoted '/[\\/:*?"<>|]/' the \\ is a literal
     *    backslash that escapes the following slash, so backslash itself never
     *    made the character class.
     *  - Runs of dots are collapsed and leading dots stripped, so no part of a
     *    programme name can survive as "..". SecureStorage's realpath
     *    containment check would catch an escape on the way back out, but
     *    writeTargetForCertificate() does not check on the way in — and a file
     *    written outside the base is already the incident.
     */
    public static function safeSegment(string $value): string
    {
        $value = htmlspecialchars_decode($value, ENT_QUOTES);
        $value = (string) preg_replace('#[\\\\/:*?"<>|]#', '-', $value);
        $value = (string) preg_replace('/[\x00-\x1F\x7F]/', '', $value);
        $value = (string) preg_replace('/\.{2,}/', '.', $value);
        $value = ltrim(trim($value), '.');
        $value = rtrim($value, '. ');

        return $value === '' ? 'unknown' : mb_substr($value, 0, 120);
    }
}
