<?php

namespace App\Http\Controllers;

use App\Models\HrdDocument;
use App\Models\IssuedCertificate;
use App\Services\DocumentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * The public authenticity page of documents and certificates: /verify/{token}.
 *
 * No authentication. Whoever is holding a printed Order or Memo scans its QR
 * and lands here, so everything about this controller is shaped by the fact
 * that the caller is anonymous and may be hostile.
 *
 * What it deliberately does NOT do:
 *   - look a document up by id, document_code, or anything else guessable. The
 *     only way in is a raw 256-bit token, so there is no enumeration path to
 *     another document's record.
 *   - reference the attached file. Verifying that a document is genuine is
 *     independent of being able to download it; the file is an HRD-only read.
 *   - disclose remarks, created_by/updated_by, or anything from the audit log.
 *
 * Status handling, which is the subtle part:
 *   - ARCHIVED resolves and is shown as archived, not as an error. A genuine
 *     past record should still be confirmable as genuine.
 *   - REVOKED resolves and shows an explicit revoked notice. Returning
 *     not-found would make revocation indistinguishable from "this token never
 *     existed", which is precisely the ambiguity someone presenting a revoked
 *     document would want.
 *   - DRAFT resolves as not-found. It was never issued to anyone, even though
 *     a token has existed for it since creation.
 */
class VerificationController extends Controller
{
    public function __construct(private readonly DocumentService $documents) {}

    public function __invoke(Request $request, string $token): SymfonyResponse
    {
        $this->throttle($request);

        $document = $this->documents->findByToken($token);

        // An Appearance has no number and prints no code, so it has no page here.
        $certificate = $document === null
            ? IssuedCertificate::query()->where('token', $token)->whereNotNull('number')->first()
            : null;

        if ($certificate !== null) {
            $this->documents->logAudit(null, 'VERIFY_SUCCESS', null, 'Certificate ' . $certificate->number, request: $request);

            return Inertia::render('verify/Certificate', ['certificate' => [
                'name'      => $certificate->recipient_name,
                'type'      => $certificate->type->label(),
                'number'    => $certificate->number,
                'training'  => $certificate->training_name,
                'dates'     => $certificate->date_text,
                'issued_on' => $certificate->issued_at->timezone('Asia/Manila')->format('j F Y'),
            ]])->toResponse($request);
        }

        // An unrecognised or malformed token still gets recorded, with no
        // document to attach it to. Those rows are the only signal that
        // someone is probing the verification endpoint.
        if (! $document || ! $document->isPubliclyVerifiable()) {
            $this->documents->logAudit(
                $document?->isPubliclyVerifiable() === false ? $document->id : null,
                'VERIFY_NOT_FOUND',
                null,
                'Token did not resolve to an issued document',
                request: $request,
            );

            // 404 so the response code itself says "no such record" — a
            // revoked document takes the branch below instead and returns 200
            // with an explicit notice, which is what keeps the two states
            // distinguishable to anyone checking.
            return Inertia::render('verify/NotFound')
                ->toResponse($request)
                ->setStatusCode(404);
        }

        $this->documents->logAudit($document->id, 'VERIFY_SUCCESS', null, null, request: $request);

        return Inertia::render('verify/Show', [
            'document' => $this->presentPublic($document),
        ])->toResponse($request);
    }

    /**
     * Per-IP throttle on an endpoint with no other gate.
     *
     * Keyed on IP alone because this is genuinely anonymous traffic — there is
     * no session user to key on, which is the fallback case the legacy
     * Security::rateLimit() was reworked to handle. Generous enough that a
     * office sharing one NAT address can all verify documents.
     */
    private function throttle(Request $request): void
    {
        $key = 'verify:' . $request->ip();

        abort_if(RateLimiter::tooManyAttempts($key, maxAttempts: 60), 429, 'Too many verification attempts. Please try again shortly.');

        RateLimiter::hit($key, decaySeconds: 60);
    }

    /**
     * The public projection.
     *
     * Only these fields. Adding one here puts it on a page anyone on the
     * internet can read, so the list is explicit and short by design.
     *
     * @return array<string, mixed>
     */
    private function presentPublic(HrdDocument $doc): array
    {
        return [
            'document_code' => $doc->document_code,
            'document_type' => $doc->document_type,
            'series_label'  => $doc->seriesLabel(),
            'subject'       => $doc->subject,
            'to_for'        => $doc->to_for,
            'date_issued'   => $doc->date_issued?->toDateString(),
            'status'        => $doc->effectiveStatus(),
            'issuing_office' => $doc->issuing_office,
            'issuing_unit'  => $doc->issuing_unit,
        ];
    }
}
