<?php

namespace App\Http\Controllers;

use App\Models\AccountMerge;
use App\Models\Participant;
use App\Services\DuplicateAccountService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use stdClass;

/**
 * Temporary, HRD only: people with more than one account. See DuplicateAccountService.
 *
 * @phpstan-import-type Group from DuplicateAccountService
 */
class DuplicateAccountController extends Controller
{
    private const PER_PAGE = 10;

    public function __construct(private readonly DuplicateAccountService $duplicates) {}

    public function index(Request $request): Response
    {
        $search = trim($request->string('q')->toString());
        $show = $request->string('show')->toString();
        $show = in_array($show, ['likely', 'check'], true) ? $show : '';

        $all = $this->duplicates->groups();
        $found = $all
            ->when($show !== '', fn ($groups) => $groups->where('likely', $show === 'likely'))
            ->when($search !== '', fn ($groups) => $groups->filter(fn (array $group): bool => Str::contains(
                implode(' ', array_map(fn (array $a): string => $a['email'] . ' ' . implode(' ', $a['names']), $group['accounts'])),
                $search,
                ignoreCase: true,
            )))
            ->values();

        // The last group on the last page may have just been merged.
        $page = min(max(1, $request->integer('page', 1)), max(1, (int) ceil($found->count() / self::PER_PAGE)));

        return Inertia::render('duplicate-accounts/Index', [
            'groups' => (new LengthAwarePaginator(
                $found->forPage($page, self::PER_PAGE)->map($this->present(...))->values(),
                $found->count(),
                self::PER_PAGE,
                $page,
                ['path' => $request->url()],
            ))->withQueryString(),
            'counts'    => ['likely' => $all->where('likely', true)->count(), 'check' => $all->where('likely', false)->count()],
            'filters'   => ['q' => $search, 'show' => $show],
            'decisions' => AccountMerge::query()->whereNull('undone_at')->orderByDesc('id')->limit(20)
                ->get(['id', 'person', 'kept_email', 'registrations', 'decided_by', 'created_at'])
                ->map(fn (AccountMerge $merge): array => [
                    'id'            => $merge->id,
                    'person'        => $merge->person,
                    'email'         => $merge->kept_email,
                    'registrations' => $merge->registrations,
                    'by'            => $merge->decided_by,
                    'at'            => $merge->created_at->timezone('Asia/Manila')->format('M j, Y g:i A'),
                ]),
        ]);
    }

    public function merge(Request $request, string $key): RedirectResponse
    {
        $data = $request->validate([
            'keep'     => ['required', 'string', 'max:64'],
            'emails'   => ['required', 'array', 'min:2', 'max:20'],
            'emails.*' => ['string', 'max:64', 'distinct'],
        ], ['emails.min' => 'Choose at least two accounts to merge.']);

        $merge = $this->duplicates->merge($key, $data['keep'], array_values($data['emails']), $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$merge->person} now has one account: {$merge->kept_email}."]);

        return back();
    }

    public function keepApart(Request $request, string $key): RedirectResponse
    {
        $this->duplicates->keepApart($key, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Marked as different people.']);

        return back();
    }

    public function undo(Request $request, AccountMerge $merge): RedirectResponse
    {
        $this->duplicates->undo($merge, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Undone.']);

        return back();
    }

    /**
     * @param  Group  $group
     * @return array<string, mixed>
     */
    private function present(array $group): array
    {
        // Two slots held for one training: merging leaves both, for staff to settle.
        $held = collect($group['accounts'])->flatMap(fn (array $a): array => $a['rows'])
            ->whereIn('status', Participant::HOLDS_SLOT)
            ->countBy(fn (stdClass $r): string => $r->training . '|' . $r->training_start_date);
        $twice = fn (stdClass $r): bool => in_array($r->status, Participant::HOLDS_SLOT, true)
            && $held[$r->training . '|' . $r->training_start_date] > 1;

        return [
            ...array_intersect_key($group, array_flip(['key', 'person', 'likely', 'reasons', 'warnings', 'keep'])),
            'twice'    => $held->contains(fn (int $count): bool => $count > 1),
            'accounts' => array_map(fn (array $account): array => [
                ...array_intersect_key($account, array_flip(['email', 'names', 'agency', 'birthdate', 'hasPassword', 'sharedWith'])),
                'mobiles'   => array_map(fn (string $mobile): string => '0' . $mobile, $account['mobiles']),
                'trainings' => array_map(fn (stdClass $r): array => [
                    'id'     => $r->id,
                    'name'   => $r->training,
                    'date'   => $r->training_start_date === null ? null : Carbon::parse($r->training_start_date)->format('M j, Y'),
                    'status' => $r->status,
                    'twice'  => $twice($r),
                ], array_reverse($account['rows'])),
            ], $group['accounts']),
        ];
    }
}
