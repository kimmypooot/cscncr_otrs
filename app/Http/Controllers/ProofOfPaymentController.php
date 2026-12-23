<?php

namespace App\Http\Controllers;

use App\Models\Participant;
use App\Models\Training;
use App\Services\AuditLog;
use App\Services\CertificateService;
use App\Services\SecureStorage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * Public upload of a proof of payment.
 *
 * Replaces the legacy proof_payment.php, which lists every unpaid participant
 * by name and accepts a file for any of them. Here a participant is found only
 * by the email address they registered with, and no answer says whether an
 * address is unknown or has already paid.
 */
class ProofOfPaymentController extends Controller
{
    /** Trainings the legacy page offers. */
    private const OPEN_CYCLES = [Training::CYCLE_ONGOING_REGISTRATION, Training::CYCLE_ACCEPTING_PAYMENTS];

    public function create(): Response
    {
        return Inertia::render('public/ProofOfPayment', [
            'trainings' => Training::query()
                ->whereIn('status_trng', self::OPEN_CYCLES)
                ->orderBy('name')
                ->orderByDesc('start_date')
                ->get()
                ->map(fn (Training $t): array => ['id' => $t->id, 'label' => $t->name . ' - ' . $t->dateRange()]),
            // Flashed by store(), read once.
            'choices'  => session('choices', []),
            'received' => (bool) session('received'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'training_id'    => ['required', 'integer', Rule::exists('trainings', 'id')->whereIn('status_trng', self::OPEN_CYCLES)],
            // ascii: the latin1 column cannot be compared with anything wider.
            'email'          => ['required', 'string', 'ascii', 'email', 'max:64'],
            'participant_id' => ['nullable', 'integer'],
            'proof_file'     => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'extensions:pdf,jpg,jpeg,png', 'max:3072'],
            'consent'        => ['accepted'],
            'replace'        => ['boolean'],
        ], [
            'training_id.*'         => 'Please select your training.',
            'email.*'               => 'Please enter the email address you registered with.',
            'proof_file.required'   => 'Please attach your proof of payment.',
            'proof_file.mimes'      => 'Only PDF, JPG, and PNG files are accepted.',
            'proof_file.extensions' => 'Only PDF, JPG, and PNG files are accepted.',
            'proof_file.max'        => 'Maximum allowed file size is 3MB.',
            'proof_file.uploaded'   => 'Maximum allowed file size is 3MB.',
            'consent.accepted'      => 'Please agree to the Data Privacy Notice to proceed.',
        ]);

        $matches = Participant::query()
            ->forTraining(Training::query()->findOrFail($data['training_id']))
            ->whereRaw('LOWER(TRIM(email)) = ?', [mb_strtolower(trim($data['email']))])
            ->whereIn('status', [Participant::STATUS_PENDING, Participant::STATUS_PROMISSORY_NOTE])
            ->orderBy('id')
            ->get();

        if ($matches->isEmpty()) {
            return $this->refuse('email', 'No pending payment was found for this email address and training. Use the email address you registered with. If your payment has already been recorded, you do not need to upload again.');
        }

        // One coordinator often registers several people under one address.
        $participant = $matches->count() === 1
            ? $matches->first()
            : $matches->firstWhere('id', (int) ($data['participant_id'] ?? 0));

        if ($participant === null) {
            return $this->refuse('participant_id', 'More than one participant registered with this email address. Please select the participant.')
                ->with('choices', $matches->map(fn (Participant $p): array => [
                    'id'   => $p->id,
                    'name' => $p->fullName(),
                ])->all());
        }

        if ((string) $participant->proof_file !== '' && ! $request->boolean('replace')) {
            return $this->refuse('replace', 'A proof of payment record already exists for this participant. Would you like to replace it?');
        }

        $this->attach($participant, $request->file('proof_file'));

        return to_route('proof-of-payment.create')->with('received', true);
    }

    /**
     * The earlier file, if any, stays on disk and in the audit entry: the
     * sender is not signed in, so a wrong replacement has to be reversible.
     */
    private function attach(Participant $participant, UploadedFile $file): void
    {
        $folder = 'admin/hrd/outputs/'
            . CertificateService::safeSegment((string) $participant->training) . '/'
            . CertificateService::dateFolderFor($participant) . '/'
            . CertificateService::safeSegment($participant->rosterName()) . '/Proof of Payment/';
        $name = $participant->id . '_POP_' . now('Asia/Manila')->format('Ymd_His') . '_' . Str::lower(Str::random(6))
            . '.' . strtolower($file->getClientOriginalExtension());

        $previous = (string) $participant->proof_file;
        $stored = $file->move(SecureStorage::writeTargetForOutput($folder), $name);

        try {
            $participant->forceFill(['proof_file' => $folder . $name])->save();
        } catch (Throwable $e) {
            @unlink($stored->getPathname());

            throw $e;
        }

        AuditLog::record(
            'PROOF_OF_PAYMENT_UPLOADED',
            'participant',
            $participant->id,
            before: ['proof_file' => $previous],
            after: ['proof_file' => $folder . $name],
            detail: ($previous === '' ? 'Uploaded' : 'Replaced') . ' from the public page for ' . $participant->fullName(),
        );
    }

    private function refuse(string $field, string $message): RedirectResponse
    {
        return to_route('proof-of-payment.create')->withErrors([$field => $message]);
    }
}
