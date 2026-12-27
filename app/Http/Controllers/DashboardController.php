<?php

namespace App\Http\Controllers;

use App\Enums\CertificateType;
use App\Models\Participant;
use App\Models\StaffUser;
use App\Models\Training;
use App\Models\WithdrawalRequest;
use App\Services\AttendanceService;
use App\Services\AuditLog;
use App\Services\CertificateService;
use App\Services\DatabaseBackupService;
use App\Services\MaintenanceMode;
use App\Services\ParticipantService;
use App\Services\ReminderService;
use App\Services\TrainingService;
use App\Support\Office;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The command center: what needs doing, then how things stand.
 *
 * Everything about participants is counted through Participant::scopeVisibleTo(),
 * so a field office's figures are its own — the page must not become a side
 * channel for how many registrations exist elsewhere. Whatever spans offices or
 * concerns the system itself is under `hrd`, which is null for everyone else.
 */
class DashboardController extends Controller
{
    /** A backup older than this is raised as something to act on. */
    private const BACKUP_STALE_DAYS = 7;

    /** How long a finished training stays in the home page's reminders and lists. */
    private const RECENT_DAYS = 90;

    public function __construct(
        private readonly TrainingService $trainings,
        private readonly CertificateService $certificates,
        private readonly ReminderService $reminders,
    ) {}

    public function index(Request $request, DatabaseBackupService $backups): Response
    {
        $user = $request->user();
        $isHrd = (bool) $user?->isHrdAdmin();
        $today = CarbonImmutable::now('Asia/Manila');
        $programmes = $this->programmes($user, $today);

        return Inertia::render('Dashboard', [
            'scope'      => $isHrd ? 'All offices' : Office::label($user?->type),
            'asOf'       => $today->format('l, j F Y, g:i A'),
            'totals'     => [
                'registered'    => $programmes->sum('registered'),
                'paid'          => $programmes->sum('paid'),
                'free'          => $programmes->sum('free'),
                'pending'       => $programmes->sum('pending'),
                'promissory'    => $programmes->sum('promissory'),
                'closed'        => $programmes->sum('closed'),
                'toReview'      => $programmes->sum('toReview'),
                'paidAmount'    => $programmes->sum('paidAmount'),
                'pendingAmount' => $programmes->sum('pendingAmount'),
            ],
            'withdrawals' => $this->withdrawals($user),
            'trend'      => $this->trend($user, $today),
            'programmes' => $programmes,
            'upcoming'   => Training::query()
                ->whereDate('start_date', '>=', $today->toDateString())
                ->orderBy('start_date')
                ->limit(5)
                ->get()
                ->map(fn (Training $t): array => ['id' => $t->id, 'name' => $t->name, 'start' => $t->start_date?->toDateString(), 'end' => $t->end_date?->toDateString()]),
            // For the shortcuts that first ask "Which training?".
            'choices'    => Training::query()
                ->whereDate('end_date', '>=', $today->subDays(self::RECENT_DAYS)->toDateString())
                ->orderBy('start_date')
                ->get()
                ->map(fn (Training $t): array => ['id' => $t->id, 'label' => $t->name . ', ' . $t->dateRange()]),
            // Today's online sessions, for the "Record attendance" shortcut.
            'onlineToday' => Training::query()
                ->whereDate('start_date', '<=', $today->toDateString())
                ->whereDate('end_date', '>=', $today->toDateString())
                ->orderBy('name')
                ->get()
                ->filter(fn (Training $t): bool => AttendanceService::online($t) && AttendanceService::dayOn($t, $today) !== null)
                ->values()
                ->map(fn (Training $t): array => ['id' => $t->id, 'name' => $t->name]),
            'reminders'  => $this->reminders->due($user),
            'hrd'        => $isHrd ? $this->hrd($today, $backups) : null,
        ]);
    }

    /**
     * One row per run of a programme with registrations this account can see.
     *
     * Matched on name AND dates: 90 programmes share 71 names, so matching on
     * the name alone shows every run the combined count of all of them.
     *
     * @return Collection<int, covariant array<string, mixed>>
     */
    private function programmes(?StaffUser $user, CarbonImmutable $today): Collection
    {
        $trainings = Training::query()->toBase()->get()->keyBy(fn (object $t) => Training::runKey($t->name, $t->start_date, $t->end_date));

        $ready = $this->certificatesReady($user, $today);

        $count = 'SUM(CASE WHEN status = ? THEN 1 ELSE 0 END)';
        $discounted = "SUM(CASE WHEN status = ? AND prime_hrm_discount = 'Yes' THEN 1 ELSE 0 END)";

        return Participant::query()
            ->visibleTo($user)
            ->toBase()
            ->select('training', 'training_start_date', 'training_end_date')
            ->selectRaw('COUNT(*) as registered')
            ->selectRaw("$count as paid", [Participant::STATUS_PAID])
            ->selectRaw("$count as pending", [Participant::STATUS_PENDING])
            ->selectRaw("$count as promissory", [Participant::STATUS_PROMISSORY_NOTE])
            ->selectRaw("$discounted as paid_discounted", [Participant::STATUS_PAID])
            ->selectRaw("$discounted as pending_discounted", [Participant::STATUS_PENDING])
            // Proof uploaded, payment not yet confirmed: the actual work queue.
            ->selectRaw("SUM(CASE WHEN status = ? AND proof_file <> '' THEN 1 ELSE 0 END) as to_review", [Participant::STATUS_PENDING])
            ->groupBy('training', 'training_start_date', 'training_end_date')
            ->orderByDesc('training_start_date')
            ->orderBy('training')
            ->get()
            ->map(function (object $row) use ($trainings, $ready, $today): array {
                $key = Training::runKey($row->training, $row->training_start_date, $row->training_end_date);
                $training = $trainings->get($key);
                $fee = Training::feeAmount($training?->fee);
                $waiting = $training ? $ready->get($key) : null;
                $free = $this->certificates->isFree((new Training)->forceFill(['fee' => $training?->fee]));

                $closed = $row->registered - $row->paid - $row->pending - $row->promissory;

                // Nobody pays, or owes, for a free training. One no longer in Manage Trainings has no known fee.
                if ($training && $free) {
                    $row->paid = $row->pending = $row->promissory = $row->to_review = 0;
                }

                return [
                    'id'         => $training?->id,
                    'name'       => $row->training,
                    'dates'      => $this->dates($row->training_start_date, $row->training_end_date),
                    'status'     => $training?->status_trng,
                    'published'  => $training?->status === 'Active',
                    'ended'      => $row->training_end_date !== null && substr($row->training_end_date, 0, 10) < $today->toDateString(),
                    'paidAmount'    => Training::amountDue($fee, (int) $row->paid, (int) $row->paid_discounted),
                    'pendingAmount' => Training::amountDue($fee, (int) $row->pending, (int) $row->pending_discounted),
                    'registered' => (int) $row->registered,
                    'paid'       => (int) $row->paid,
                    'pending'    => (int) $row->pending,
                    'promissory' => (int) $row->promissory,
                    'closed'     => $closed,
                    'free'       => $row->registered - $closed - $row->paid - $row->pending - $row->promissory,
                    'toReview'   => (int) $row->to_review,
                    'certificatesReady' => (int) ($free ? $waiting?->everyone : $waiting?->paid),
                ];
            });
    }

    /**
     * People waiting for an answer to their request to withdraw, and where to answer the oldest.
     *
     * @return array{count:int, oldest:?string}
     */
    private function withdrawals(?StaffUser $user): array
    {
        $waiting = WithdrawalRequest::query()->pending()
            ->whereIn('participant_id', Participant::query()->visibleTo($user)->select('id'))
            ->orderBy('id')->pluck('participant_id');
        $oldest = Participant::query()->whereKey($waiting->first())->first();
        $training = $oldest ? app(ParticipantService::class)->trainingOf($oldest) : null;

        return [
            'count'  => $waiting->count(),
            'oldest' => match (true) {
                $oldest === null   => null,
                $training === null => route('participants.show', $oldest),
                default            => route('participants.index', ['training' => $training, 'person' => $oldest->id]),
            },
        ];
    }

    /**
     * People a certificate can be issued to now, per recent run. Whoever already
     * holds one that proves completion, in any format, has nothing to wait for.
     *
     * @return Collection<string, \stdClass>
     */
    private function certificatesReady(?StaffUser $user, CarbonImmutable $today): Collection
    {
        if (! $user?->isHrdAdmin()) {
            return collect();
        }

        return $this->certificates->awaiting(CertificateType::Completion)
            ->whereDoesntHave('certificates', fn (Builder $query) => $query->where('type', '<>', CertificateType::Appearance))
            ->where('training_end_date', '>=', $today->subDays(self::RECENT_DAYS)->toDateString())
            ->toBase()
            ->select('training', 'training_start_date', 'training_end_date')
            ->selectRaw('COUNT(*) as everyone, SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as paid', [Participant::STATUS_PAID])
            ->groupBy('training', 'training_start_date', 'training_end_date')
            ->get()
            ->keyBy(fn (object $row) => Training::runKey($row->training, $row->training_start_date, $row->training_end_date));
    }

    /**
     * Registrations per month for the last twelve, empty months included.
     *
     * @return list<array{label:string, count:int}>
     */
    private function trend(?StaffUser $user, CarbonImmutable $today): array
    {
        $first = $today->startOfMonth()->subMonths(11);

        // `timereg` is a varchar, but every row holds 'Y-m-d H:i:s'.
        $counts = Participant::query()
            ->visibleTo($user)
            ->toBase()
            ->where('timereg', '>=', $first->format('Y-m-d'))
            ->selectRaw('SUBSTR(timereg, 1, 7) as month, COUNT(*) as n')
            ->groupBy('month')
            ->pluck('n', 'month');

        return array_map(function (int $i) use ($first, $counts): array {
            $month = $first->addMonths($i);

            return ['label' => $month->format('M Y'), 'count' => (int) ($counts[$month->format('Y-m')] ?? 0)];
        }, range(0, 11));
    }

    /** @return array<string, mixed> */
    private function hrd(CarbonImmutable $today, DatabaseBackupService $backups): array
    {
        $offset = AuditLog::clockOffset();
        $lastBackup = collect($backups->list())->max('modified');

        $free = Training::query()->get()->filter(fn (Training $t): bool => $t->feeLabel() === 'Free')
            ->keyBy(fn (Training $t): string => Training::runKey($t->name, $t->start_date?->toDateString(), $t->end_date?->toDateString()));

        return [
            'siteClosed'      => MaintenanceMode::isEnabled(),
            'published'       => Training::query()->published()->count(),
            'lastBackup'      => $lastBackup ? CarbonImmutable::createFromTimestamp($lastBackup, 'Asia/Manila')->format('j M Y') : null,
            'backupStale'     => ! $lastBackup || $lastBackup < $today->subDays(self::BACKUP_STALE_DAYS)->getTimestamp(),
            'draftDocuments'  => DB::table('hrd_documents')->where('status', 'DRAFT')->whereNull('deleted_at')->count(),
            'statusUpdates'   => $this->trainings->statusSuggestions()->countBy('suggested'),
            'failedSignIns'   => DB::table('audit_log')
                ->where('action', 'LOGIN_FAILED')
                ->where('created_at', '>=', now()->subDay()->addMinutes($offset))
                ->count(),
            'offices'         => DB::table('participants')
                ->selectRaw('UPPER(TRIM(location)) as office, COUNT(*) as registered')
                ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as paid', [Participant::STATUS_PAID])
                ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as pending', [Participant::STATUS_PENDING])
                ->addSelect('training', 'training_start_date', 'training_end_date')
                ->groupBy('office', 'training', 'training_start_date', 'training_end_date')
                ->get()
                // A free training has no payment to follow up.
                ->reject(fn (object $r): bool => $free->has(Training::runKey($r->training, $r->training_start_date, $r->training_end_date)))
                ->groupBy('office')
                ->map(fn (Collection $rows, string $office): array => [
                    'office'     => $office !== '' ? $office : 'No office recorded',
                    'registered' => (int) $rows->sum('registered'),
                    'paid'       => (int) $rows->sum('paid'),
                    'pending'    => (int) $rows->sum('pending'),
                ])
                ->sortByDesc('pending')
                ->values(),
            // Routine sign-ins outnumber everything else and would bury it.
            'activity'        => DB::table('audit_log')
                ->whereNotIn('action', ['LOGIN_SUCCESS', 'LOGOUT'])
                ->orderByDesc('id')
                ->limit(8)
                ->get(['id', 'action', 'entity_type', 'entity_id', 'actor', 'created_at'])
                ->map(fn (object $a): array => [
                    'id'      => $a->id,
                    'action'  => ActivityLogController::words($a->action),
                    'subject' => trim(str_replace('_', ' ', (string) $a->entity_type) . ' ' . $a->entity_id),
                    'actor'   => $a->actor,
                    'at'      => CarbonImmutable::parse($a->created_at)->subMinutes($offset)->timezone('Asia/Manila')->format('j M, g:i A'),
                ]),
        ];
    }

    private function dates(?string $start, ?string $end): string
    {
        return (new Training)->forceFill(['start_date' => $start, 'end_date' => $end])->dateRange();
    }
}
