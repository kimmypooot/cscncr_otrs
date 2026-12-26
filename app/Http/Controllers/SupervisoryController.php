<?php

namespace App\Http\Controllers;

use App\Models\Participant;
use App\Models\Training;
use App\Services\SupervisoryService;
use App\Support\SupervisoryRule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Who has attended a supervisory course, and which courses are supervisory. HRD only. */
class SupervisoryController extends Controller
{
    private const PER_PAGE = 50;

    public function __construct(private readonly SupervisoryService $supervisory) {}

    public function index(Request $request): Response
    {
        $q = trim($request->string('q')->toString());
        $year = $request->integer('year') ?: null;
        $words = preg_split('/[\s,]+/', mb_strtolower($q), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        $attended = $this->supervisory->attended()->orderBy('training_start_date')->orderBy('id')->get([
            'id', 'fname', 'mname', 'lname', 'email', 'agency_name', 'location', 'training', 'date_training', 'training_start_date',
        ]);

        // One row per person, by email address. The filters choose who is listed; the history stays whole.
        $people = $attended
            ->groupBy(fn (Participant $p): string => mb_strtolower(trim($p->email)) ?: 'registration ' . $p->id)
            ->filter(fn (Collection $runs): bool => $year === null || $runs->contains(fn (Participant $p) => $p->training_start_date?->year === $year))
            ->map(function (Collection $runs): array {
                $latest = $runs->last();

                return [
                    'id'     => $latest->id,
                    'name'   => $latest->fullName(),
                    'agency' => $latest->agency_name,
                    'office' => $latest->officeCode(),
                    'runs'   => $runs->map(fn (Participant $p): array => ['id' => $p->id, 'training' => $p->training, 'dates' => $p->date_training])->values(),
                ];
            })
            ->filter(function (array $person) use ($words): bool {
                $text = mb_strtolower($person['name'] . ' ' . $person['agency']);

                return collect($words)->every(fn (string $word): bool => str_contains($text, $word));
            })
            ->sortBy('name')
            ->values();

        $page = LengthAwarePaginator::resolveCurrentPage();
        $marked = $this->supervisory->courses();

        return Inertia::render('supervisory/Index', [
            'people' => (new LengthAwarePaginator($people->forPage($page, self::PER_PAGE)->values(), $people->count(), self::PER_PAGE, $page, [
                'path' => $request->url(),
            ]))->withQueryString(),
            'filters' => ['q' => $q, 'year' => $year],
            'years'   => $attended->map(fn (Participant $p) => $p->training_start_date?->year)->filter()->unique()->sortDesc()->values(),
            'courses' => Training::query()->distinct()->orderBy('name')->pluck('name')->merge($marked)
                ->unique(fn (string $name): string => mb_strtolower(trim($name)))
                ->map(fn (string $name): array => [
                    'name'   => $name,
                    'marked' => $marked->contains(fn (string $m): bool => mb_strtolower(trim($m)) === mb_strtolower(trim($name))),
                ])
                // Not by tick: the list must not move under the pointer.
                ->sortBy(fn (array $c): string => (stripos($c['name'], 'supervis') !== false ? 0 : 1) . mb_strtolower($c['name']))
                ->values(),
            'rule' => SupervisoryRule::isOn() ? ['minimum' => SupervisoryRule::minimum(), 'assumed' => SupervisoryRule::assumed()] : null,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name'        => ['required', 'string', 'max:254', $request->boolean('supervisory') ? Rule::exists('trainings', 'name') : 'string'],
            'supervisory' => ['required', 'boolean'],
        ]);

        $this->supervisory->mark($data['name'], $request->boolean('supervisory'), $request->user());

        return back();
    }
}
