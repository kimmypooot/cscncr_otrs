<?php

namespace App\Http\Controllers;

use App\Models\Participant;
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
    public function __invoke(Request $request): Response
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
                'person.id as person_id', 'r.id', 'r.training', 'r.date_training', 'r.timereg',
                'r.status', 'r.status_training', 'r.email', 'r.agency_name',
            ])
            ->groupBy('person_id');

        return Inertia::render('participants/Manage', [
            'participants' => $people->through(function (stdClass $row) use ($latest, $trainings): array {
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
                        'status'         => $t->status,
                        'statusTraining' => $t->status_training,
                        'email'          => $t->email,
                        'agency'         => $t->agency_name,
                    ])->values(),
                ];
            }),
            'filters' => ['q' => $search, 'office' => $office],
            'offices' => Office::options(),
        ]);
    }
}
