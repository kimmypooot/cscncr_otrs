<?php

namespace App\Http\Controllers;

use App\Models\Participant;
use App\Models\Training;
use App\Support\Office;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * What a member of staff sees on signing in.
 *
 * The job of this page is to get them to a roster. Everything on it is counted
 * through Participant::scopeVisibleTo(), so a field office's totals are its own
 * office's totals — the page must not become a side channel for how many
 * registrations exist elsewhere.
 */
class DashboardController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();

        $scoped = fn () => Participant::query()->visibleTo($user);

        /*
         * Programmes with registrations this account can see, most recent
         * first. Joined on name because there is no training_id column — the
         * legacy table denormalises the programme name at registration time.
         */
        $counts = $scoped()
            ->selectRaw('training, COUNT(*) as registered')
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as paid', [Participant::STATUS_PAID])
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as pending', [Participant::STATUS_PENDING])
            ->groupBy('training')
            ->pluck('registered', 'training');

        $paid = $scoped()->where('status', Participant::STATUS_PAID)->count();
        $pending = $scoped()->where('status', Participant::STATUS_PENDING)->count();
        $total = $scoped()->count();

        $programmes = Training::query()
            ->whereIn('name', $counts->keys())
            ->orderByDesc('start_date')
            ->limit(25)
            ->get()
            ->map(fn (Training $training): array => [
                'id'         => $training->id,
                'name'       => $training->name,
                'dateRange'  => $training->dateRange(),
                'status'     => $training->status_trng,
                'published'  => $training->status === 'Active',
                'slots'      => $training->slots,
                'registered' => (int) ($counts[$training->name] ?? 0),
            ])
            ->values();

        return Inertia::render('Dashboard', [
            'scope' => [
                'label'      => $user?->isHrdAdmin() ? 'All offices' : Office::label($user?->type),
                'isHrdAdmin' => (bool) $user?->isHrdAdmin(),
            ],
            'totals' => [
                'registered' => $total,
                'paid'       => $paid,
                'pending'    => $pending,
            ],
            'programmes' => $programmes,
        ]);
    }
}
