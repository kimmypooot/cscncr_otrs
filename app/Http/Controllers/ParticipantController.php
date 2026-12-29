<?php

namespace App\Http\Controllers;

use App\Http\Requests\RecordPaymentRequest;
use App\Http\Requests\RegisterParticipantRequest;
use App\Http\Requests\TransferParticipantsRequest;
use App\Http\Requests\UpdateParticipantRequest;
use App\Http\Requests\UpdatePersonRequest;
use App\Models\CollectingOfficer;
use App\Models\EmailTemplate;
use App\Models\Participant;
use App\Models\ParticipantProfile;
use App\Models\StaffUser;
use App\Models\Training;
use App\Models\WithdrawalRequest;
use App\Services\AttendanceService;
use App\Services\ParticipantService;
use App\Services\RosterService;
use App\Services\SecureStorage;
use App\Services\SupervisoryService;
use App\Services\UndoService;
use App\Services\WithdrawalService;
use App\Support\Office;
use App\Support\ProofOfPaymentPdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Staff-facing participant management.
 *
 * Authorisation here is in two layers, and both are needed:
 *
 *  - The LIST is scoped by Participant::scopeVisibleTo(), so a field office
 *    cannot see another office's rows at all.
 *  - Each ACTION re-checks ownership through ParticipantService, because a
 *    scoped list does not stop someone posting another office's participant id
 *    directly. That is the cross-office IDOR the legacy endpoints guard against
 *    one by one.
 *
 * Both layers are driven by the participant's CURRENT location, so a transfer
 * that changes it also changes who may act next.
 */
class ParticipantController extends Controller
{
    private const EDITABLE = [
        'fname', 'mname', 'lname', 'email', 'age', 'gender', 'civilstatus', 'mobileno',
        'positiontitle', 'position_level', 'employment_status', 'sector', 'agency_name',
        'agency_unit', 'agency_address', 'home_address', 'food_restrictions', 'remarks',
        'status_training', 'prime_hrm_discount', 'location',
    ];

    public function __construct(private readonly ParticipantService $participants) {}

    /**
     * The roster for one programme.
     *
     * Scoped to what this account may see, then filtered. The counts shown are
     * computed from the scoped query, not from the table, or a field office
     * would be told how many registrations exist outside its own office.
     */
    public function index(Request $request, Training $training, RosterService $roster, SupervisoryService $supervisory): Response
    {
        $user = $request->user();
        $tab = $request->string('tab')->toString();
        $tab = $tab === 'attendance' || ($tab === 'offices' && $user->isHrdAdmin()) ? $tab : 'participants';

        $base = Participant::query()->forTraining($training)->visibleTo($user);

        $today = RosterService::today($training);
        $holding = (clone $base)->whereIn('status', Participant::HOLDS_SLOT);
        $documents = $supervisory->covers($training)
            ? DB::table('supervisory_documents')->whereIn('participant_id', (clone $holding)->select('id'))->get()->keyBy('participant_id')
            : null;

        $list = $roster->filtered($tab === 'attendance' ? clone $holding : clone $base, $request);
        $unchecked = fn (Builder $query): Builder => $query->where("day{$today}_status", '');

        if ($tab === 'attendance' && $today !== null && $request->boolean('unchecked')) {
            $unchecked($list);
        }

        $checksCamera = AttendanceService::checksCamera($training);
        $cameras = $tab === 'attendance' && $checksCamera ? AttendanceService::cameraDays($training) : [];

        $rows = $roster->sorted($list, $request)
            ->withExclusiveFlag()
            ->with('certificates')
            ->withExists(['withdrawals as withdrawing' => fn (Builder $query) => $query->where('status', WithdrawalRequest::PENDING)])
            ->paginate(50)
            ->withQueryString()
            ->through(fn (Participant $p): array => $this->present($p, $training) + [
                'position'     => $p->positiontitle,
                'ordate'       => $p->ordate,
                'proof'        => (string) $p->proof_file === '' ? null : route('participants.file', [$p, 'proof']),
                'certificates' => $p->certificates->map->summary()->all(),
                'document'     => ($document = $documents?->get($p->id)) === null ? null : [
                    'url'      => route('participants.file', [$p, 'supervisory']),
                    'verified' => $document->verified_at !== null,
                ],
                'attendance'   => $this->marks($p, $training),
                'cameraDays'   => $cameras[$p->id] ?? [],
            ]);

        // Somebody out of reach, or since moved to another training, is simply not shown.
        $person = $request->integer('person') > 0
            ? (clone $base)->find($request->integer('person'))
            : null;

        $counts = $roster->counts(clone $base, $training);

        return Inertia::render('participants/Index', [
            'heading'  => $training->heading(),
            'tab'      => $tab,
            'summary'  => [
                'holding'      => (clone $holding)->count(),
                // Null on a day the training is not held.
                'checkedIn'    => $today === null ? null : (clone $holding)->where(function (Builder $query) use ($today): void {
                    foreach (AttendanceService::ATTENDED as $status) {
                        $query->orWhere("day{$today}_status", 'like', $status . '%');
                    }
                })->count(),
                'unchecked'    => $today === null ? 0 : $unchecked(clone $holding)->count(),
                'food'         => count($roster->restrictions(clone $base)),
                'toVerify'     => $documents?->whereNull('verified_at')->count(),
                // Finished, with no certificate in any format.
                'certificates' => $user->isHrdAdmin()
                    ? (clone $base)->where('status_training', Participant::TRAINING_COMPLETED)->whereIn('status', Participant::HOLDS_SLOT)
                        ->whereDoesntHave('certificates')->where(fn (Builder $q) => $q->where('cert_file', '')->orWhereNull('cert_file'))->count()
                    : 0,
            ],
            'days'     => array_map(fn ($date, int $i): array => [
                'day'   => $i + 1,
                'label' => $date->format('j M'),
                'state' => $date->toDateString() <=> now('Asia/Manila')->toDateString(),
            ], $dates = AttendanceService::dates($training), array_keys($dates)),
            'attendanceStatuses' => AttendanceService::STATUSES,
            'checksCamera' => $checksCamera,
            // Health information: sent only when somebody opens the list.
            'restrictions' => Inertia::optional(fn (): array => $roster->restrictions(clone $base)),
            'revenue'      => $tab === 'participants' ? $roster->revenue(clone $base, $training) : null,
            'offices'      => $tab === 'offices' ? $roster->offices(clone $base) : [],
            'officers'     => CollectingOfficer::query()
                ->when(! $user->isHrdAdmin(), fn (Builder $query) => $query->whereRaw('UPPER(TRIM(location)) = ?', [Office::normalize($user->type)]))
                ->orderBy('name')->distinct()->pluck('name'),
            'history'      => Inertia::optional(fn (): array => $roster->history((clone $base)->findOrFail($request->integer('history')), $training)),
            // The attendance sheet to print: everyone still on the training, not one page of them.
            'sheet'        => Inertia::optional(fn (): array => (clone $holding)->inRosterOrder()->get()->map(fn (Participant $p): array => [
                'id' => $p->id, 'name' => $p->fullName(), 'agency' => $p->agency_name, 'office' => $p->officeCode(), 'attendance' => $this->marks($p, $training),
            ])->all()),
            'person'   => $person ? $this->payment($person, $training) : null,
            'training' => [
                'id'        => $training->id,
                'name'      => $training->name,
                'dateRange' => $training->dateRange(),
                'slots'     => $training->slots,
            ],
            'participants' => $rows,
            'filters'      => RosterService::filters($request),
            'counts'         => $counts,
            'emails'         => EmailTemplate::available()->map(fn (EmailTemplate $t): array => [
                'key'        => $t->key(),
                'name'       => $t->name,
                // As the page reads them: "Free" stands for whoever holds a slot.
                'recipients' => array_values(array_unique(array_map($training->statusLabel(...), $t->recipients($training)))),
            ]),
            'canTransfer'    => (bool) $user?->isHrdAdmin(),
            // The code shows only on a day of the training.
            'canCheckIn'     => $user->isHrdAdmin() && AttendanceService::online($training) && $today !== null,
            'canScan'        => AttendanceService::inPerson($training),
            'trainingStatuses' => Participant::TRAINING_STATUSES,
            'transferTargets' => $user?->isHrdAdmin()
                ? Training::query()->whereKeyNot($training->id)->orderByDesc('start_date')->orderBy('name')->get()
                    ->map(fn (Training $t): array => [
                        'id'    => $t->id,
                        'label' => $t->name . ' - ' . $t->dateRange(),
                        'slots' => $t->slots,
                    ])
                : [],
            'officeLabel'    => $user?->isHrdAdmin() ? 'All offices' : Office::label($user?->type),
        ]);
    }

    public function show(Request $request, Participant $participant): Response
    {
        $this->participants->assertCanManage($request->user(), $participant);

        $training = $this->participants->trainingOf($participant);

        return Inertia::render('participants/Show', [
            'participant' => array_merge($this->present($participant, $training), [
                'mobileno'          => $participant->mobileno,
                'civilstatus'       => $participant->civilstatus,
                'gender'            => $participant->gender,
                'age'               => $participant->age,
                'positiontitle'     => $participant->positiontitle,
                'position_level'    => $participant->position_level,
                'employment_status' => $participant->employment_status,
                'sector'            => $participant->sector,
                'agency_unit'       => $participant->agency_unit,
                'agency_address'    => $participant->agency_address,
                'home_address'      => $participant->home_address,
                'food_restrictions' => $participant->food_restrictions,
                'remarks'           => $participant->remarks,
                'timereg'           => $participant->timereg,
            ]),
            'duplicates' => $this->presentDuplicates($participant, $request->user()),
            'files'    => $this->presentFiles($participant),
            'statuses' => Participant::PAYMENT_STATUSES,
            'attendance' => $this->presentAttendance($participant),
            // The raw columns, for the Update Participant form.
            'record'   => $participant->only(self::EDITABLE),
            'choices'  => RegisterParticipantRequest::options() + ['training_statuses' => Participant::TRAINING_STATUSES],
            'offices'  => $request->user()->isHrdAdmin() ? Office::options() : [],
            'payment'  => $this->payment($participant, $training),
            'trainingId' => $training?->id,
        ]);
    }

    /**
     * A field office is told of an account it does not handle, but not whose address it is.
     *
     * @return array{emails: list<string>, hidden: int}
     */
    private function presentDuplicates(Participant $participant, StaffUser $user): array
    {
        $all = ParticipantProfile::duplicatesOf($participant);
        $emails = array_values(array_filter($all, fn (string $email): bool => $user->isHrdAdmin()
            || Participant::query()->visibleTo($user)->registeredWith($email)->exists()));

        return ['emails' => $emails, 'hidden' => count($all) - count($emails)];
    }

    public function update(UpdateParticipantRequest $request, Participant $participant): RedirectResponse
    {
        $this->participants->update(
            $participant,
            $request->attributesToUpdate(),
            $request->user(),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Participant updated.']);

        return back();
    }

    /** The person, on all their registrations. HRD only, by route and in the service. */
    public function updatePerson(UpdatePersonRequest $request, Participant $participant): RedirectResponse
    {
        $count = $this->participants->updatePerson($participant, $request->attributesToUpdate(), $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => $count === 0 ? 'Nothing was changed.' : "Participant updated on {$count} training(s)."]);

        return back();
    }

    public function recordPayment(RecordPaymentRequest $request, Participant $participant, UndoService $undo): RedirectResponse
    {
        $data = $request->validated();
        $columns = ['status', 'orno', 'ordate', 'collecting_officer'];
        $before = $participant->only($columns);
        // Cancelling does not undo the payment: the receipt is what a refund is asked with.
        $keeps = $data['status'] === Participant::STATUS_CANCELLED && ! $request->has('orno');
        // Changing this person back takes a slot again, which an undo would not return.
        $withdrew = WithdrawalRequest::slotReturned($participant->id);

        $this->participants->recordPayment(
            $participant,
            $data['status'],
            $keeps ? $before['orno'] : $data['orno'] ?? null,
            $keeps ? $before['ordate'] : $request->receiptDate(),
            $keeps ? $before['collecting_officer'] : $data['collecting_officer'] ?? null,
            $request->user(),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Payment recorded.', 'undo' => $withdrew ? null : $undo->offer(
            $request->user(),
            'payment of ' . $participant->fullName(),
            [$participant->id => $before],
            $participant->only($columns),
        )]);

        return back();
    }

    public function destroyProof(Request $request, Participant $participant): RedirectResponse
    {
        // Before the form is checked, or its messages would answer another office.
        $this->participants->assertCanManage($request->user(), $participant);

        $reason = $request->validate(
            ['reason' => ['required', 'string', 'max:300']],
            ['reason.required' => 'Please say why, so the participant knows what to fix.'],
        )['reason'];

        $this->participants->deleteProof($participant, $reason, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'The proof of payment has been deleted.']);

        return back();
    }

    /** Attendance marked by hand, for any day up to today. */
    public function attendance(Request $request, Training $training, int $participant, AttendanceService $attendance): RedirectResponse
    {
        $data = $request->validate([
            'day'    => ['required', 'integer', 'between:1,5'],
            'status' => ['present', 'nullable', Rule::in(AttendanceService::STATUSES)],
        ]);
        $person = Participant::query()->forTraining($training)->visibleTo($request->user())->findOrFail($participant);

        $attendance->set($person, $training, (int) $data['day'], $data['status'], $request->user());

        return back();
    }

    /** Whether the camera was on, for any day up to today of an online or hybrid training. */
    public function camera(Request $request, Training $training, AttendanceService $attendance): RedirectResponse
    {
        $data = $request->validate([
            // One page of the list.
            'ids'   => ['required', 'array', 'max:50'],
            'ids.*' => ['integer', 'distinct'],
            'day'   => ['required', 'integer', 'between:1,5'],
            'on'    => ['required', 'boolean'],
        ]);
        $people = Participant::query()->forTraining($training)->visibleTo($request->user())->findOrFail($data['ids']);

        DB::transaction(fn () => $people->each(
            fn (Participant $person) => $attendance->setCamera($person, $training, (int) $data['day'], (bool) $data['on'], $request->user()),
        ));

        return back();
    }

    public function verifyDocument(Request $request, Participant $participant, SupervisoryService $supervisory): RedirectResponse
    {
        $this->participants->assertCanManage($request->user(), $participant);
        $supervisory->verify($participant, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Document verified.']);

        return back();
    }

    public function decideWithdrawal(Request $request, Participant $participant, WithdrawalService $withdrawals): RedirectResponse
    {
        $this->participants->assertCanManage($request->user(), $participant);

        $data = $request->validate([
            'decision' => ['required', 'in:approve,decline'],
            'remark'   => ['nullable', 'required_if:decision,decline', 'string', 'max:500'],
        ], ['remark.required_if' => 'Please say why, so the participant knows.']);
        $approve = $data['decision'] === 'approve';

        $withdrawals->decide($participant, $approve, $data['remark'] ?? null, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => $approve ? 'Withdrawal approved.' : 'Withdrawal declined.']);

        return back();
    }

    public function destroy(Request $request, Participant $participant): RedirectResponse
    {
        $training = $this->participants->trainingOf($participant);

        $this->participants->delete($participant, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Participant deleted successfully']);

        // Deleted from the list of all participants, which is still there.
        if ($request->boolean('stay')) {
            return back();
        }

        // Not back(): this participant's own page no longer exists.
        return $training === null ? to_route('dashboard') : to_route('participants.index', $training);
    }

    public function transfer(TransferParticipantsRequest $request): RedirectResponse
    {
        $moved = $this->participants->transfer(
            $request->participantIds(),
            (int) $request->validated()['training_id'],
            $request->user(),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => $moved . ' participant(s) transferred.']);

        return back();
    }

    /**
     * Serve an uploaded file.
     *
     * This is the ONLY read path to these bytes — they live outside the web
     * root precisely so no URL reaches them directly. The stored path is
     * re-derived from the participant's own row and resolved through
     * SecureStorage, so the caller never chooses a path.
     */
    public function file(Request $request, Participant $participant, string $slot): StreamedResponse
    {
        $this->participants->assertCanManage($request->user(), $participant);

        // The slot names a COLUMN, from a closed list — not a path.
        abort_unless(in_array($slot, ['proof', 'receipt', 'day1', 'day2', 'day3', 'day4', 'day5', 'supervisory'], true), 404);

        $stored = match ($slot) {
            'proof', 'receipt' => $participant->proof_file,
            'supervisory' => app(SupervisoryService::class)->documentOf($participant),
            default       => $participant->{$slot . '_file'},
        };

        $realPath = SecureStorage::resolveOutputPath($stored);

        abort_if($realPath === null, 404, 'That file is no longer available.');

        $proof = $slot === 'proof'
            ? ProofOfPaymentPdf::of($participant, $this->participants->trainingOf($participant), $realPath)
            : null;

        // The disposition is streamDownload()'s FOURTH argument, not a header:
        // it overwrites any Content-Disposition passed in $headers. Setting it
        // there meant every proof-of-payment scan downloaded instead of
        // previewing, which is the opposite of what staff need when checking one.
        return response()->streamDownload(
            function () use ($realPath, $proof): void {
                $proof === null ? readfile($realPath) : print $proof;
            },
            $proof === null ? basename($realPath) : pathinfo($realPath, PATHINFO_FILENAME) . '.pdf',
            ['Content-Type' => $proof === null ? SecureStorage::mimeTypeFor($realPath) : 'application/pdf', 'X-Content-Type-Options' => 'nosniff'],
            'inline',
        );
    }

    // ------------------------------------------------------------ presenting

    /**
     * What checking a payment needs, and nothing else about the person.
     *
     * @return array<string,mixed>
     */
    private function payment(Participant $participant, ?Training $training): array
    {
        $file = SecureStorage::resolveOutputPath($participant->proof_file);
        $withdrawal = $participant->withdrawals()->pending()->first();

        return [
            'id'                 => $participant->id,
            'name'               => $participant->fullName(),
            'position'           => $participant->positiontitle,
            'office'             => $participant->officeCode(),
            'status'             => $training?->statusLabel($participant->status) ?? $participant->status,
            'free'               => $training?->feeLabel() === 'Free',
            'orno'               => $participant->orno,
            'ordate'             => $participant->ordate,
            'collecting_officer' => $participant->collecting_officer,
            'proof'              => empty($participant->proof_file) ? null : [
                'url'   => $file === null ? null : route('participants.file', [$participant, 'proof']),
                // The picture alone, for the preview: the link above opens it with its details, as a PDF.
                'image' => $file !== null && str_starts_with(SecureStorage::mimeTypeFor((string) $participant->proof_file), 'image/')
                    ? route('participants.file', [$participant, 'receipt']) : null,
            ],
            'withdrawal'         => $withdrawal === null ? null : [
                'reason' => $withdrawal->reason,
                'at'     => $withdrawal->created_at->timezone('Asia/Manila')->format('j M Y, g:i A'),
            ],
            'officers'           => CollectingOfficer::query()
                ->whereRaw('UPPER(TRIM(location)) = ?', [Office::normalize($participant->location)])
                ->orderBy('name')
                ->pluck('name'),
        ];
    }

    /** @return list<array{status:?string, time:?string}> One per training day. */
    private function marks(Participant $participant, Training $training): array
    {
        return array_map(
            fn (int $day): array => AttendanceService::read($participant->{'day' . ($day + 1) . '_status'}),
            array_keys(AttendanceService::dates($training)),
        );
    }

    /** @return array{url:string,days:list<array<string,mixed>>}|null Null unless face to face. */
    private function presentAttendance(Participant $participant): ?array
    {
        $attendance = app(AttendanceService::class);
        $training = $this->participants->trainingOf($participant);

        return $attendance->applies($participant, $training)
            ? ['url' => $attendance->url($participant), 'days' => $attendance->days($participant, $training)]
            : null;
    }

    /**
     * The columns the roster shows.
     *
     * An explicit allowlist, not the whole row: `participants` holds 52 columns
     * of personal data (home address, contact number, dietary needs) and a list
     * view has no business shipping them to the browser.
     *
     * @return array<string,mixed>
     */
    private function present(Participant $participant, ?Training $training): array
    {
        return [
            'id'              => $participant->id,
            'name'            => $participant->fullName(),
            'email'           => $participant->email,
            'agency'          => $participant->agency_name,
            'office'          => $participant->officeCode(),
            'officeLabel'     => Office::label($participant->location),
            'status'          => $training?->statusLabel($participant->status) ?? $participant->status,
            'hasPaid'         => $participant->hasPaid(),
            'orno'            => $participant->orno,
            'statusTraining'  => $participant->status_training,
            'completed'       => $participant->hasCompletedTraining(),
            'training'        => $participant->training,
            'dateTraining'    => $participant->date_training,
            'fileCount'       => count($participant->uploadedFiles()),

            // Two roster facts the legacy page showed and this port had dropped.
            // `prime_hrm_discount` is a real column (the 20% PRIME-HRM rate);
            // `isExclusive` is derived, so it is only present when the query
            // selected it — see Participant::scopeWithExclusiveFlag().
            'primeHrm'        => $participant->hasPrimeHrmDiscount(),
            'isExclusive'     => $participant->isExclusiveRegistration(),
            // Selected for the roster only; the record page has it in `payment`.
            'withdrawing'     => (bool) ($participant->getAttributes()['withdrawing'] ?? false),
        ];
    }

    /** @return list<array{slot:string,label:string,available:bool}> */
    private function presentFiles(Participant $participant): array
    {
        $files = [];

        foreach ([
            'proof' => ['Proof of payment', 'proof_file'],
            'day1'  => ['Day 1 output', 'day1_file'],
            'day2'  => ['Day 2 output', 'day2_file'],
            'day3'  => ['Day 3 output', 'day3_file'],
            'day4'  => ['Day 4 output', 'day4_file'],
            'day5'  => ['Day 5 output', 'day5_file'],
        ] as $slot => [$label, $column]) {
            $stored = $participant->{$column};

            if (empty($stored)) {
                continue;
            }

            $files[] = [
                'slot'  => $slot,
                'label' => $label,
                // Whether the bytes are actually still there. A stored path
                // whose file has gone is shown as missing rather than as a link
                // that 404s.
                'available' => SecureStorage::resolveOutputPath($stored) !== null,
            ];
        }

        $document = app(SupervisoryService::class)->documentOf($participant);

        if ($document !== null) {
            $files[] = [
                'slot'      => 'supervisory',
                'label'     => 'Supervisory document',
                'available' => SecureStorage::resolveOutputPath($document) !== null,
            ];
        }

        return $files;
    }
}
