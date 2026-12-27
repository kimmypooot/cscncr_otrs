<?php

namespace App\Services;

use App\Models\Participant;
use App\Models\Training;
use App\Support\Office;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * What a training's participants page lists and counts.
 *
 * Every method takes a query already limited to one training and to what the
 * account may see (Participant::scopeVisibleTo).
 */
class RosterService
{
    /** Pending, with a proof nobody has checked yet. Not a stored status. */
    public const FOR_VERIFICATION = 'For Verification';

    /** What the page can sort by, and the column behind it. */
    private const SORTS = ['name' => 'lname', 'agency' => 'agency_name', 'office' => 'location', 'status' => 'status'];

    /** What people type when they have no food restriction. */
    private const NO_RESTRICTION = ['', '-', '--', '.', 'n/a', 'n.a.', 'n.a', 'na', 'n / a', 'no', 'none', 'none.', 'nil', 'wala', 'not applicable', 'no restrictions', 'no restriction', '0'];

    /** @return array{q:string, status:string, unchecked:bool, sort:string, direction:'asc'|'desc'} */
    public static function filters(Request $request): array
    {
        $sort = $request->string('sort')->toString();

        return [
            'q'         => $request->string('q')->toString(),
            'status'    => $request->string('status')->toString(),
            'unchecked' => $request->boolean('unchecked'),
            'sort'      => isset(self::SORTS[$sort]) ? $sort : '',
            'direction' => $request->string('direction')->toString() === 'desc' ? 'desc' : 'asc',
        ];
    }

    /**
     * The rows the page is showing. The bulk actions and the export use it too,
     * so "everyone in this list" is the list on screen.
     *
     * @param  Builder<Participant>  $scoped
     * @return Builder<Participant>
     */
    public function filtered(Builder $scoped, Request $request): Builder
    {
        $filters = self::filters($request);
        $query = $scoped->search($filters['q']);

        return match ($filters['status']) {
            self::FOR_VERIFICATION => $query->where('status', Participant::STATUS_PENDING)->where('proof_file', '<>', ''),
            Participant::STATUS_PENDING => $query->where('status', Participant::STATUS_PENDING)
                ->where(fn (Builder $q) => $q->where('proof_file', '')->orWhereNull('proof_file')),
            Participant::STATUS_FREE => $query->whereIn('status', Participant::HOLDS_SLOT),
            Participant::TRAINING_COMPLETED => $query->where('status_training', Participant::TRAINING_COMPLETED),
            default => $query->withPaymentStatus($filters['status']),
        };
    }

    /**
     * @param  Builder<Participant>  $query
     * @return Builder<Participant>
     */
    public function sorted(Builder $query, Request $request): Builder
    {
        $filters = self::filters($request);

        return $query
            ->when($filters['sort'] !== '', fn (Builder $q) => $q->orderBy(self::SORTS[$filters['sort']], $filters['direction']))
            ->inRosterOrder()
            ->orderBy('id');
    }

    /** Which training day today is, counted from 1. */
    public static function today(Training $training): ?int
    {
        $today = now('Asia/Manila')->toDateString();

        foreach (AttendanceService::dates($training) as $i => $date) {
            if ($date->toDateString() === $today) {
                return $i + 1;
            }
        }

        return null;
    }

    /**
     * The number on each status button, over the whole training and not only the rows on screen.
     *
     * @param  Builder<Participant>  $scoped
     * @return array<string, int>
     */
    public function counts(Builder $scoped, Training $training): array
    {
        $counts = $this->tally($scoped)->first();

        $holding = [
            Participant::STATUS_PENDING        => $counts->pending ?? 0,
            self::FOR_VERIFICATION             => $counts->checking ?? 0,
            Participant::STATUS_PAID           => $counts->paid ?? 0,
            Participant::STATUS_PROMISSORY_NOTE => $counts->promissory ?? 0,
        ];

        return array_map(intval(...), [
            'All'                              => $counts->total ?? 0,
            ...($training->feeLabel() === 'Free' ? [Participant::STATUS_FREE => array_sum($holding)] : $holding),
            Participant::STATUS_NOT_QUALIFIED  => $counts->not_qualified ?? 0,
            Participant::STATUS_CANCELLED      => $counts->cancelled ?? 0,
            Participant::TRAINING_COMPLETED    => $counts->completed ?? 0,
        ]);
    }

    /**
     * Who each office has on this training, most first.
     *
     * @param  Builder<Participant>  $scoped
     * @return array<int, array<string, int|string>>
     */
    public function offices(Builder $scoped): array
    {
        return $this->tally($scoped)
            ->addSelect('location')
            ->groupBy('location')
            ->get()
            // "HRep" and "HREP" are one office.
            ->groupBy(fn (object $row): string => Office::normalize($row->location))
            ->map(fn ($rows, string $code): array => [
                'code'       => $code,
                'label'      => $code === '' ? 'No field office' : Office::label($code),
                'holding'    => (int) $rows->sum(fn (object $r) => $r->paid + $r->promissory + $r->checking + $r->pending),
                'paid'       => (int) $rows->sum('paid'),
                'promissory' => (int) $rows->sum('promissory'),
                'checking'   => (int) $rows->sum('checking'),
                'pending'    => (int) $rows->sum('pending'),
                'closed'     => (int) $rows->sum(fn (object $r) => $r->cancelled + $r->not_qualified),
            ])
            ->sortBy([['holding', 'desc'], ['label', 'asc']])
            ->values()->all();
    }

    /** @param  Builder<Participant>  $scoped */
    private function tally(Builder $scoped): \Illuminate\Database\Query\Builder
    {
        $count = 'SUM(CASE WHEN status = ? THEN 1 ELSE 0 END)';
        $pending = "SUM(CASE WHEN status = ? AND COALESCE(proof_file, '') %s '' THEN 1 ELSE 0 END)";

        return (clone $scoped)->toBase()
            ->selectRaw('COUNT(*) as total')
            ->selectRaw("$count as paid", [Participant::STATUS_PAID])
            ->selectRaw("$count as promissory", [Participant::STATUS_PROMISSORY_NOTE])
            ->selectRaw("$count as cancelled", [Participant::STATUS_CANCELLED])
            ->selectRaw("$count as not_qualified", [Participant::STATUS_NOT_QUALIFIED])
            ->selectRaw(sprintf($pending, '=') . ' as pending', [Participant::STATUS_PENDING])
            ->selectRaw(sprintf($pending, '<>') . ' as checking', [Participant::STATUS_PENDING])
            ->selectRaw('SUM(CASE WHEN status_training = ? THEN 1 ELSE 0 END) as completed', [Participant::TRAINING_COMPLETED]);
    }

    /**
     * What the caterer needs to know.
     *
     * @param  Builder<Participant>  $scoped
     * @return array<int, array{id:int, name:string, food:string}>
     */
    public function restrictions(Builder $scoped): array
    {
        return (clone $scoped)
            ->whereIn('status', Participant::HOLDS_SLOT)
            ->where('food_restrictions', '<>', '')
            ->inRosterOrder()
            ->get(['id', 'fname', 'mname', 'lname', 'food_restrictions'])
            ->reject(fn (Participant $p): bool => in_array(mb_strtolower(trim($p->food_restrictions)), self::NO_RESTRICTION, true))
            ->map(fn (Participant $p): array => ['id' => $p->id, 'name' => $p->fullName(), 'food' => trim($p->food_restrictions)])
            ->values()->all();
    }

    /**
     * Worked out from the fee, as in Collections: the amount each person paid is not recorded.
     *
     * @param  Builder<Participant>  $scoped
     * @return array<string, mixed>|null Null for a free training.
     */
    public function revenue(Builder $scoped, Training $training): ?array
    {
        $fee = Training::feeAmount($training->fee);

        if ($fee <= 0) {
            return null;
        }

        $people = (clone $scoped)
            ->whereIn('status', [Participant::STATUS_PAID, Participant::STATUS_PROMISSORY_NOTE])
            ->inRosterOrder()
            ->get(['id', 'fname', 'mname', 'lname', 'status', 'orno', 'prime_hrm_discount']);
        [$paid, $promised] = $people->partition(fn (Participant $p): bool => $p->hasPaid());
        $discounted = $paid->filter(fn (Participant $p): bool => $p->hasPrimeHrmDiscount());
        $due = fn ($some): float => Training::amountDue($fee, $some->count(), $some->filter(fn (Participant $p) => $p->hasPrimeHrmDiscount())->count());

        return [
            'assessed'        => $fee * $paid->count(),
            'discount'        => $fee * $paid->count() - $due($paid),
            'collected'       => $due($paid),
            'promissory'      => $due($promised),
            'promissoryCount' => $promised->count(),
            'fee'             => $fee,
            'net'             => Training::amountDue($fee, 1, 1),
            'discounted'      => $discounted
                ->map(fn (Participant $p): array => ['id' => $p->id, 'name' => $p->fullName(), 'orno' => $p->orno])
                ->values(),
        ];
    }

    /**
     * One person's payment, oldest first, from the activity log.
     *
     * @return array<int, array{at:string, by:string, what:string, detail:?string}>
     */
    public function history(Participant $participant, Training $training): array
    {
        $offset = AuditLog::clockOffset();

        return DB::table('audit_log')
            ->where('entity_type', 'participant')
            ->where('entity_id', (string) $participant->id)
            ->whereIn('action', [
                'PAYMENT_STATUS_CHANGED', 'PROOF_OF_PAYMENT_UPLOADED', 'PROOF_OF_PAYMENT_DELETED',
                'WITHDRAWAL_REQUESTED', 'WITHDRAWAL_APPROVED', 'WITHDRAWAL_DECLINED',
            ])
            ->orderBy('id')
            ->get()
            ->map(function (object $entry) use ($offset, $training): array {
                $before = json_decode((string) $entry->before_json, true) ?: [];
                $after = json_decode((string) $entry->after_json, true) ?: [];

                return [
                    'at'     => CarbonImmutable::parse($entry->created_at)->subMinutes($offset)->timezone('Asia/Manila')->format('j M Y, g:i A'),
                    // Only staff accounts have a role.
                    'by'     => $entry->actor_role ? $entry->actor : 'Participant',
                    'what'   => match ($entry->action) {
                        'PAYMENT_STATUS_CHANGED'   => isset($after['status']) ? 'Marked ' . $training->statusLabel($after['status']) : 'Receipt details changed',
                        'PROOF_OF_PAYMENT_DELETED' => 'Proof returned to the participant',
                        default                    => Str::ucfirst(Str::lower(str_replace('_', ' ', $entry->action))),
                    },
                    'detail' => implode('. ', array_filter([
                        empty($after['orno']) ? null : 'OR ' . $after['orno'],
                        empty($after['ordate']) ? null : 'Dated ' . $after['ordate'],
                        empty($after['collecting_officer']) ? null : 'Received by ' . $after['collecting_officer'],
                        empty($before['orno']) ? null : 'Was OR ' . $before['orno'],
                        $after['reason'] ?? null,
                    ])) ?: null,
                ];
            })
            ->values()->all();
    }
}
