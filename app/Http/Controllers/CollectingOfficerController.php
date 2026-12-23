<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreCollectingOfficerRequest;
use App\Http\Requests\UpdateCollectingOfficerRequest;
use App\Models\CollectingOfficer;
use App\Services\CollectingOfficerService;
use App\Support\Office;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * HRD maintenance of the collecting-officer list.
 *
 * Port of the legacy admin/hrd/index-co.php plus add_co.php / update_co.php /
 * delete_co.php. The legacy read path was a DataTable rendered inline from
 * `SELECT * FROM collecting_officer`; the three write endpoints were
 * unvalidated, unaudited, and — in delete's case — unconditional.
 *
 * The read side of the legacy module also includes fetch_co.php and
 * fetch_co_dropdown.php, which feed the office's collecting-officer picker on
 * the payment form. Those are NOT ported here: the payment form lives in the
 * participants module and still takes the officer as free text, so wiring the
 * picker up belongs with that form, not with this screen.
 */
class CollectingOfficerController extends Controller
{
    public function __construct(private readonly CollectingOfficerService $officers)
    {
    }

    /**
     * The list, every row carrying what it would cost to change it.
     *
     * Reference counts are sent with the rows rather than fetched on demand
     * because they decide what the UI may offer: an officer whose name is on
     * receipts and held by no other entry cannot be deleted at all, and
     * renaming them needs explicit consent. Computing that in the browser from
     * data it already has keeps the warning and the server's rule reading from
     * the same numbers.
     *
     * All 27 rows go down in one payload, as the legacy screen did. Sound at 27
     * and still sound at a few hundred; the reference counts are one grouped
     * query over `participants`, not one per officer.
     */
    public function index(): Response
    {
        $counts = $this->officers->referenceCounts();

        $officers = CollectingOfficer::query()
            ->orderBy('location')
            ->orderBy('name')
            ->get();

        // How many rows carry each name, so the page can tell "the last entry
        // for this person" from "one of several offices they collect for".
        $holders = $officers
            ->groupBy(fn (CollectingOfficer $officer) => $officer->nameKey())
            ->map(fn ($group) => $group->count());

        return Inertia::render('collecting-officers/Index', [
            'officers' => $officers->map(function (CollectingOfficer $officer) use ($counts, $holders) {
                $key = $officer->nameKey();
                $references = $counts[$key] ?? 0;
                $sharedWithAnotherEntry = ($holders[$key] ?? 1) > 1;

                return [
                    'id'       => $officer->id,
                    'name'     => $officer->name,
                    'position' => $officer->position,

                    // Normalised so the edit form's office select matches a
                    // code in the closed list. One production row stores
                    // "HRep" rather than "HREP" and only works in the legacy
                    // app because the column collation ignores case.
                    'location'      => Office::normalize($officer->location),
                    'locationLabel' => Office::label($officer->location),

                    'references'             => $references,
                    'sharedWithAnotherEntry' => $sharedWithAnotherEntry,

                    // The server's rules, restated for the UI. Both are
                    // re-decided in CollectingOfficerService on every write —
                    // these only choose what the page offers.
                    'canDelete'          => $references === 0 || $sharedWithAnotherEntry,
                    'renameNeedsConsent' => $references > 0 && ! $sharedWithAnotherEntry,
                ];
            }),

            // Names printed on receipts that no entry accounts for. 896
            // participant rows are in this state today, from legacy deletes.
            'unmatched' => $this->officers->unmatchedReceiptNames(),

            'offices' => Office::options(),
        ]);
    }

    public function store(StoreCollectingOfficerRequest $request): RedirectResponse
    {
        $officer = $this->officers->create($request->officerAttributes(), $request->user());

        // Inertia::flash('toast', ...) is what the front end actually renders
        // (resources/js/lib/flashToast.ts); a plain ->with('status') is read by
        // nothing in this app.
        Inertia::flash('toast', [
            'type'    => 'success',
            'message' => $officer->name . ' added as a collecting officer.',
        ]);

        return back();
    }

    public function update(
        UpdateCollectingOfficerRequest $request,
        CollectingOfficer $officer,
    ): RedirectResponse {
        $this->officers->update(
            $officer,
            $request->officerAttributes(),
            $request->user(),
            $request->rewriteReferences(),
        );

        Inertia::flash('toast', [
            'type'    => 'success',
            'message' => $officer->name . ' updated.',
        ]);

        return back();
    }

    public function destroy(Request $request, CollectingOfficer $officer): RedirectResponse
    {
        $name = $officer->name;

        $this->officers->delete($officer, $request->user());

        Inertia::flash('toast', [
            'type'    => 'success',
            'message' => $name . ' removed from the collecting officers.',
        ]);

        return back();
    }
}
