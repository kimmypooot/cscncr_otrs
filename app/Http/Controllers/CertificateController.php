<?php

namespace App\Http\Controllers;

use App\Http\Requests\IssueCertificateRequest;
use App\Models\Participant;
use App\Models\Training;
use App\Services\CertificateService;
use App\Support\Office;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Training certificates.
 *
 * Not gated by the `hrd` middleware, on purpose: a field office issues
 * certificates for the people it trained, the same way it manages their
 * payments. Isolation is per-record instead, and it is the service that
 * enforces it — see CertificateService and ParticipantService::assertCanManage.
 *
 * The list is additionally scoped by Participant::scopeVisibleTo(), so a field
 * office is never shown another office's participants. That scoping is a
 * courtesy to the UI, not the security boundary; the boundary is the re-check
 * on every action, because a scoped list does not stop someone posting an id it
 * never contained.
 */
class CertificateController extends Controller
{
    public function __construct(private readonly CertificateService $certificates)
    {
    }

    /**
     * Who on this programme is eligible, and who already has a certificate.
     *
     * Only 'Completed' rows are listed. Showing the whole roster here would
     * make "issue a certificate" one misclick away for someone who did not
     * attend, which is precisely the failure this module exists to prevent.
     */
    public function index(Request $request, Training $training): Response
    {
        $user = $request->user();

        $rows = Participant::query()
            ->forTraining($training)
            ->visibleTo($user)
            ->where('status_training', Participant::TRAINING_COMPLETED)
            ->inRosterOrder()
            ->paginate(50)
            ->withQueryString()
            ->through(fn (Participant $participant): array => [
                'id'             => $participant->id,
                'name'           => $participant->rosterName(),
                'office'         => $participant->officeCode(),
                'officeLabel'    => Office::label($participant->location),
                'dateTraining'   => $participant->date_training,
                // Whether the bytes are on disk, not merely whether a path is
                // stored: a row pointing at a file that has gone should read as
                // "not issued" rather than offer a download that 404s.
                'hasCertificate' => $this->certificates->exists($participant),
            ]);

        return Inertia::render('certificates/Index', [
            'training' => [
                'id'        => $training->id,
                'name'      => $training->name,
                'dateRange' => $training->dateRange(),
                'level'     => $training->level,
            ],
            'participants' => $rows,
            'hourTypes'    => CertificateService::HOUR_TYPES,
            'officeLabel'  => $user?->isHrdAdmin() ? 'All offices' : Office::label($user?->type),
        ]);
    }

    /** Issue for every eligible participant this account may act on who has no certificate yet. */
    public function generate(IssueCertificateRequest $request, Training $training): RedirectResponse
    {
        $result = $this->certificates->issueForTraining(
            $training,
            $request->hours(),
            $request->hourType(),
            $request->user(),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => ($result['issued'] + $result['skipped'] + $result['remaining'] === 0
                ? 'Everyone eligible already has a certificate. Use Re-issue to correct one.'
                : $result['issued'] . ' certificate(s) issued.')
            . ($result['skipped'] > 0 ? ' ' . $result['skipped'] . ' skipped.' : '')
            . ($result['remaining'] > 0
                ? ' ' . $result['remaining'] . ' still to do — run it again.'
                : '')]);

        return back();
    }

    /** Issue, or re-issue, one participant's certificate. */
    public function store(IssueCertificateRequest $request, Participant $participant): RedirectResponse
    {
        $this->certificates->issueFor(
            $participant,
            $request->hours(),
            $request->hourType(),
            $request->user(),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Certificate issued for ' . $participant->rosterName() . '.']);

        return back();
    }

    /**
     * Serve a certificate PDF.
     *
     * The ONLY read path to these bytes. They live outside the web root so that
     * no URL reaches them, and the path served here is re-derived from the
     * participant's own row — the request supplies a participant id and nothing
     * else. A `file`, `path` or `name` parameter is not merely rejected, it is
     * never consulted.
     */
    public function download(Request $request, Participant $participant): StreamedResponse
    {
        $realPath = $this->certificates->resolveFor($participant, $request->user());

        abort_if($realPath === null, 404, 'No certificate has been issued for this participant.');

        $this->certificates->recordDownload($participant, $realPath);

        return response()->streamDownload(
            function () use ($realPath): void {
                readfile($realPath);
            },
            basename($realPath),
            [
                'Content-Type' => 'application/pdf',
                // The legacy serve_certificate.php sets this too: the bytes are
                // user-influenced only in their filename, but a sniffed
                // content type is how a PDF endpoint turns into an XSS one.
                'X-Content-Type-Options' => 'nosniff',
            ],
            // Fourth argument, not a Content-Disposition header: streamDownload
            // builds that header itself from this value and overwrites anything
            // passed in $headers, so setting it there looks right and does
            // nothing. The legacy endpoint served certificates inline.
            'inline',
        );
    }
}
