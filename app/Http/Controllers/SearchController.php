<?php

namespace App\Http\Controllers;

use App\Http\Requests\RegisterParticipantRequest;
use App\Models\Participant;
use App\Models\Training;
use App\Services\ParticipantService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The search box on every staff page: trainings, and participants this account may see. */
class SearchController extends Controller
{
    private const MAX_TRAININGS = 20;

    private const MAX_PARTICIPANTS = 50;

    public function __invoke(Request $request): Response
    {
        $q = trim($request->string('q')->toString());

        // Each word on its own, so "Juan Santos" is found across two columns.
        // The columns are latin1: a curly quote is made plain, and what still does not fit cannot be in them.
        $text = RegisterParticipantRequest::foldToLatin1($q);
        $tooShort = mb_strlen($q) < 2;
        $words = $tooShort || ! RegisterParticipantRequest::isLatin1Representable($text) ? [] : array_slice(preg_split('/[\s,]+/', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [], 0, 10);

        $trainings = Training::query();
        $participants = Participant::query()->visibleTo($request->user());

        foreach ($words as $word) {
            $trainings->where('name', 'like', '%' . $word . '%');
            $participants->search($word);
        }

        return Inertia::render('Search', [
            'q'         => $q,
            'tooShort'  => $tooShort,
            'trainings' => $words === [] ? [] : $trainings
                ->orderByDesc('start_date')->limit(self::MAX_TRAININGS)->get()
                ->map(fn (Training $t): array => ['id' => $t->id, 'name' => $t->name, 'dates' => $t->dateRange()]),
            'participants' => $words === [] ? [] : $participants
                ->inRosterOrder()->orderByDesc('training_start_date')->limit(self::MAX_PARTICIPANTS)->get()
                ->map(fn (Participant $p): array => [
                    'id'       => $p->id,
                    'name'     => $p->fullName(),
                    'agency'   => $p->agency_name,
                    'email'    => $p->email,
                    'training' => $p->training,
                    'dates'    => $p->date_training,
                    'status'   => app(ParticipantService::class)->trainingOf($p)?->statusLabel($p->status) ?? $p->status,
                ]),
            'limits' => ['trainings' => self::MAX_TRAININGS, 'participants' => self::MAX_PARTICIPANTS],
        ]);
    }
}
