<?php

namespace App\Http\Controllers;

use App\Models\Training;
use App\Services\TrainingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * The publish gate, and nothing else.
 *
 * Separate from TrainingProgrammeController because publishing is the only
 * action in this module with an effect outside the office: it puts a programme
 * on the public catalogue and opens registration to anyone on the internet. The
 * legacy screen reached the same column through an Active/Inactive dropdown in
 * the middle of the edit form, where it was one mis-click from the deadline
 * field.
 *
 * POST, not GET: a prefetcher, a crawler or a mistyped link must never be able
 * to publish a programme, which is exactly what a GET /publish route invites.
 */
class TrainingPublicationController extends Controller
{
    public function __construct(private readonly TrainingService $trainings)
    {
    }

    /**
     * Publish.
     *
     * Refused unless the record is complete and its deadline is still ahead —
     * TrainingService::publish() throws a validation error naming each reason,
     * so the screen can say why rather than failing silently.
     */
    public function store(Request $request, Training $training): RedirectResponse
    {
        $this->trainings->publish($training, $request->user());

        Inertia::flash('toast', [
            'type'    => 'success',
            'message' => $training->name . ' is now live on the public catalogue.',
        ]);

        return back();
    }

    /**
     * Unpublish.
     *
     * Registrations already taken are kept — withdrawing a programme from the
     * catalogue is not cancelling it, and the people who signed up keep their
     * places and stay visible to staff.
     */
    public function destroy(Request $request, Training $training): RedirectResponse
    {
        $this->trainings->unpublish($training, $request->user());

        Inertia::flash('toast', [
            'type'    => 'success',
            'message' => $training->name . ' has been withdrawn from the public catalogue.',
        ]);

        return back();
    }
}
