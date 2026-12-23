<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreTrainingRequest;
use App\Http\Requests\UpdateTrainingRequest;
use App\Models\Training;
use App\Services\TrainingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * HRD management of the training catalogue — the port of
 * admin/hrd/index-trng.php.
 *
 * HRD ONLY, via the `hrd` middleware on every route. A field office manages its
 * own registrations but does not own the catalogue: one programme is offered to
 * all 24 offices at once, and there is no tenant column on `trainings` that
 * could scope it per office anyway.
 *
 * Publishing lives in TrainingPublicationController, not here, for the same
 * reason the documents module keeps its lifecycle transitions apart: `status`
 * decides what the public can see, and it should not be reachable through a
 * route whose job is "save the form".
 */
class TrainingProgrammeController extends Controller
{
    public function __construct(private readonly TrainingService $trainings)
    {
    }

    /**
     * The whole catalogue, filtered client-side.
     *
     * 90 rows today and bounded by how many programmes an office can run, so
     * one payload and live per-tab counts is the right trade — the same call
     * DocumentController::index() makes, and for the same reason. If this ever
     * reaches thousands of rows, move the filtering and the counts server-side.
     */
    public function index(): Response
    {
        $trainings = Training::query()
            ->orderByDesc('start_date')
            ->orderByDesc('id')
            ->get();

        $counts = $this->trainings->registrationCounts($trainings);

        return Inertia::render('programmes/Index', [
            'programmes' => $trainings
                ->map(fn (Training $training) => $this->presentRow($training, $counts))
                ->values(),
            'statusSuggestions' => $this->trainings->statusSuggestions(),
            'filters' => [
                'levels' => Training::LEVELS,
                'modes'  => Training::ENTRY_MODES,
                'cycles' => Training::CYCLES,
            ],
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('programmes/Form', [
            'programme'        => null,
            'registrations'    => 0,
            'nameSuggestions'  => $this->nameSuggestions(),
            'vocabulary'       => $this->vocabulary(),
        ]);
    }

    public function store(StoreTrainingRequest $request): RedirectResponse
    {
        $training = $this->trainings->create(
            $request->trainingAttributes(),
            $request->user(),
        );

        Inertia::flash('toast', [
            'type'    => 'success',
            'message' => 'Training saved as unpublished. Publish it when it is ready to go public.',
        ]);

        // Back to the list rather than to the new record: publishing is done
        // there, behind its own confirmation, and that is the next step.
        return redirect()->route('programmes.index');
    }

    public function edit(Training $training): Response
    {
        return Inertia::render('programmes/Form', [
            'programme'       => $this->presentForEdit($training),
            'registrations'   => $this->trainings->registrationCount($training),
            'nameSuggestions' => $this->nameSuggestions(),
            'vocabulary'      => $this->vocabulary(),
        ]);
    }

    public function update(UpdateTrainingRequest $request, Training $training): RedirectResponse
    {
        $this->trainings->update(
            $training,
            $request->trainingAttributes(),
            $request->user(),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Training updated.']);

        return redirect()->route('programmes.edit', $training);
    }

    public function destroy(Request $request, Training $training): RedirectResponse
    {
        $name = $training->name;

        $this->trainings->delete($training, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Deleted ' . $name . '.']);

        return redirect()->route('programmes.index');
    }

    // ------------------------------------------------------------ presenting

    /** Move the listed trainings to the status their dates and payments call for. */
    public function applyStatus(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in([Training::CYCLE_ACCEPTING_PAYMENTS, Training::CYCLE_COMPLETED])],
            'ids'    => ['required', 'array', 'max:1000'],
            'ids.*'  => ['integer'],
        ]);

        $count = $this->trainings->applySuggestedStatus($data['status'], $data['ids'], $request->user());

        Inertia::flash('toast', $count > 0
            ? ['type' => 'success', 'message' => $count . ' training(s) set to ' . $data['status'] . '.']
            : ['type' => 'error', 'message' => 'Nothing was changed. The list was out of date, please check it again.']);

        return back();
    }

    /**
     * The row the management list shows.
     *
     * Built explicitly rather than handing over the model: `link` is a dead
     * column ('.' on all 90 rows, read by nothing) and sending it would invite
     * someone to start rendering it.
     *
     * @param  array<int,array{total:int,paid:int}>  $counts
     * @return array<string,mixed>
     */
    private function presentRow(Training $training, array $counts): array
    {
        $registrations = $counts[$training->id] ?? ['total' => 0, 'paid' => 0];
        $blockers = $training->publishingBlockers();

        return [
            'id'                  => $training->id,
            'name'                => $training->name,
            'location'            => $training->location,
            'mode'                => $training->mode,
            'level'               => $training->level,
            'pillar'              => (string) $training->pillar,
            'cycle'               => $training->status_trng,
            'fee_label'           => $training->feeLabel(),
            'slots'               => $training->slots,
            'date_range'          => $training->dateRange(),
            'start_date'          => $training->start_date?->toDateString(),
            'deadline'            => $training->deadline?->toDateString(),
            'deadline_label'      => $training->deadline?->format('j F Y'),
            'days_until_deadline' => $training->daysUntilDeadline(),
            'registration_closed' => $training->registrationClosed(),
            'late_registration'   => $training->acceptsLateRegistration(),
            'special_event'       => trim((string) $training->special_event) !== '',

            // The publish gate, stated plainly rather than as a bare column
            // value, because "Active"/"Inactive" reads like a lifecycle label
            // next to status_trng and is not one.
            'is_published'        => $training->isPublished(),
            'status'              => $training->status,
            'publishing_blockers' => $blockers,
            'can_publish'         => ! $training->isPublished() && $blockers === [],

            'registrations'   => $registrations['total'],
            'paid'            => $registrations['paid'],

            // Both are refusals the server enforces; the UI only mirrors them.
            'can_rename'      => $registrations['total'] === 0,
            'can_delete'      => $registrations['total'] === 0 && ! $training->isPublished(),
        ];
    }

    /**
     * The raw values the edit form needs.
     *
     * `fee` goes back as digits, not as the stored "3,200": the input is a
     * number field and TrainingRequest re-formats it on the way in. `status` is
     * absent on purpose — the form has no publish control.
     *
     * @return array<string,mixed>
     */
    private function presentForEdit(Training $training): array
    {
        return [
            'id'            => $training->id,
            'name'          => $training->name,
            'location'      => $training->location,
            'start_date'    => $training->start_date?->toDateString(),
            'end_date'      => $training->end_date?->toDateString(),
            'deadline'      => $training->deadline?->toDateString(),
            'mode'          => $training->mode,
            'level'         => $training->level,
            'pillar'        => (string) $training->pillar,
            'status_trng'   => $training->status_trng,
            'slots'         => $training->slots,
            'fee'           => preg_replace('/[^0-9]/', '', (string) $training->fee),
            'target'        => $training->target,
            'description'   => $training->description,
            'special_event' => trim((string) $training->special_event) !== '',
            'allow_late_registration' => (bool) $training->allow_late_registration,
            'is_published'  => $training->isPublished(),
        ];
    }

    /** @return array<string,list<string>> */
    private function vocabulary(): array
    {
        return [
            'modes'  => Training::ENTRY_MODES,
            'levels' => Training::LEVELS,
            'pillars' => Training::availablePillars(),
            'cycles' => Training::CYCLES,
        ];
    }

    /**
     * The office's standing list of programme titles, as suggestions only.
     *
     * The legacy form made this a closed dropdown sourced from
     * `otrs_list_trainings`, but it is not actually authoritative: 16 of the 90
     * programmes carry a name that is not in that table, so enforcing it would
     * make several existing rows uneditable. It is offered as a datalist and
     * free text is still accepted.
     *
     * Managing the list itself (the legacy "Manage Training Names" modal over
     * add_training_name.php / update_single_training.php /
     * delete_single_training.php) is NOT ported — that is its own small CRUD
     * module and it still works in the legacy screen.
     *
     * @return list<string>
     */
    private function nameSuggestions(): array
    {
        if (! Schema::hasTable('otrs_list_trainings')) {
            return [];
        }

        return DB::table('otrs_list_trainings')
            ->orderBy('name')
            ->distinct()
            ->pluck('name')
            ->all();
    }
}
