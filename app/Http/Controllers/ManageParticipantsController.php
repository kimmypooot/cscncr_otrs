<?php

namespace App\Http\Controllers;

use App\Http\Requests\RegisterParticipantRequest;
use App\Models\Participant;
use App\Models\ParticipantProfile;
use App\Models\Training;
use App\Services\ParticipantService;
use App\Support\Office;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use stdClass;

/**
 * Every person who has registered, with all the trainings they registered for.
 *
 * Port of the legacy admin/hrd/index-participants.php. HRD only: it crosses
 * offices by design.
 *
 * There is no person record, only registrations, so people are grouped by name
 * as the legacy page does. Namesakes therefore share a row. Each registration
 * carries its own email and agency so staff can tell them apart.
 */
class ManageParticipantsController extends Controller
{
    /** What may differ from one training to the next, after the name the form shows. */
    private const PER_TRAINING = [
        'fname', 'lname', 'email', 'positiontitle', 'agency_name', 'status_training', 'prime_hrm_discount', 'remarks', 'location',
    ];

    public function __invoke(Request $request, ParticipantService $service): Response
    {
        $office = Office::normalize($request->string('office')->toString());
        $office = Office::isAllowed($office) ? $office : '';
        $search = trim($request->string('q')->toString());

        $people = Participant::query()
            ->visibleTo($request->user())
            ->when($office !== '', fn ($q) => $q->whereRaw('UPPER(TRIM(location)) = ?', [$office]));

        if ($search !== '' && Participant::query()->where('training', $search)->exists()) {
            // A training's full name means that training, not others sharing its words.
            $people->where('training', $search);
        } else {
            // Each word on its own, so "Juan Santos" is found across two columns.
            foreach (array_slice(preg_split('/[\s,]+/', $search, -1, PREG_SPLIT_NO_EMPTY) ?: [], 0, 20) as $word) {
                $people->where(fn ($q) => $q->search($word)->orWhere('training', 'like', '%' . $word . '%'));
            }
        }

        $people = $people
            ->toBase()
            ->selectRaw('MAX(id) as id')
            ->groupBy('lname', 'fname', 'mname')
            ->orderBy('lname')->orderBy('fname')->orderBy('mname')
            ->paginate(50)
            ->withQueryString();

        $ids = $people->getCollection()->pluck('id');
        $latest = Participant::query()->whereKey($ids)->get()->keyBy('id');

        // Joined in SQL rather than matched in PHP: the column's collation
        // decides which spellings are the same name, as it did in the GROUP BY.
        $trainings = DB::table('participants as r')
            ->join('participants as person', function ($join): void {
                $join->on('r.lname', '=', 'person.lname')
                    ->on('r.fname', '=', 'person.fname')
                    ->on('r.mname', '=', 'person.mname');
            })
            ->whereIn('person.id', $ids)
            ->orderByDesc('r.training_start_date')->orderByDesc('r.id')
            ->get([
                'person.id as person_id', 'r.id', 'r.training', 'r.training_start_date', 'r.training_end_date', 'r.date_training', 'r.timereg',
                'r.status', 'r.status_training', 'r.email', 'r.positiontitle', 'r.agency_name',
            ])
            ->groupBy('person_id');
        $runs = Training::query()->get()->keyBy(fn (Training $t): string => Training::runKey($t->name, $t->start_date?->toDateString(), $t->end_date?->toDateString()));

        return Inertia::render('participants/Manage', [
            'participants' => $people->through(function (stdClass $row) use ($latest, $trainings, $runs): array {
                $p = $latest[$row->id];

                return [
                    'id'            => $p->id,
                    'name'          => $p->fullName(),
                    'positiontitle' => $p->positiontitle,
                    'mobileno'      => $p->mobileno,
                    'email'         => $p->email,
                    'agency'        => $p->agency_name,
                    'office'        => $p->officeCode(),
                    'trainings'     => $trainings->get($row->id, collect())->map(fn (stdClass $t): array => [
                        'id'             => $t->id,
                        'training'       => $t->training,
                        'date'           => $t->date_training,
                        'registered'     => $t->timereg,
                        'status'         => $runs->get(Training::runKey($t->training, $t->training_start_date, $t->training_end_date))?->statusLabel($t->status) ?? $t->status,
                        'statusTraining' => $t->status_training,
                        'email'          => $t->email,
                        'position'       => $t->positiontitle,
                        'agency'         => $t->agency_name,
                    ])->values(),
                ];
            }),
            'filters' => ['q' => $search, 'office' => $office],
            'offices' => Office::options(),
            // Personal details: sent only for the person or training being edited.
            'editing' => Inertia::optional(function () use ($request, $service): array {
                $registration = Participant::query()->visibleTo($request->user())->findOrFail($request->integer('edit'));

                if ($request->boolean('person')) {
                    return $this->person($registration, $service);
                }

                return [
                    'id'      => $registration->id,
                    'record'  => $registration->only(self::PER_TRAINING),
                    'choices' => ['training_statuses' => Participant::TRAINING_STATUSES],
                    'training' => ['name' => $registration->training, 'date' => $registration->date_training],
                ];
            }),
        ]);
    }

    /**
     * The form that corrects a person on all their trainings. It is filled from
     * their latest unfinished one, the only kind that takes every field.
     *
     * @return array<string,mixed>
     */
    private function person(Participant $row, ParticipantService $service): array
    {
        $own = $service->registrationsOf($row)->latest('id')->get();
        $source = $own->first(fn (Participant $p): bool => ! $service->isOver($p)) ?? $row;

        return [
            'id'      => $source->id,
            'record'  => $source->only(ParticipantService::PERSONAL),
            'choices' => RegisterParticipantRequest::options(),
            'person'  => [
                'email'    => $source->email,
                'trainings' => $own->count(),
                'finished' => $own->filter($service->isOver(...))->count(),
                // Under the same name but another address: perhaps somebody else, so not changed.
                'others'   => Participant::query()->where($row->only(ParticipantProfile::NAMES))->count() - $own->count(),
            ],
        ];
    }
}
