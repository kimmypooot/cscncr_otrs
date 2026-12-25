<?php

namespace App\Http\Controllers;

use App\Rules\PrintableOnCertificate;
use App\Support\CertificatePdf;
use App\Support\CertificateSignatory;
use Closure;
use Exception;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Who signs the certificates. HRD only. */
class CertificateSignatoryController extends Controller
{
    public function edit(): Response
    {
        $signatory = CertificateSignatory::current();

        return Inertia::render('certificates/Signatory', [
            'signatory' => [
                'name'         => $signatory['name'],
                'title'        => $signatory['title'],
                'hasSignature' => $signatory['signature'] !== null,
            ],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name'      => ['required', 'string', 'max:100', new PrintableOnCertificate],
            'title'     => ['required', 'string', 'max:100', new PrintableOnCertificate],
            'signature' => ['nullable', 'bail', 'file', 'mimes:png', 'max:1024', function (string $attribute, UploadedFile $file, Closure $fail): void {
                try {
                    // The certificate's own library decides, here rather than while issuing.
                    $pdf = new CertificatePdf;
                    $pdf->AddPage();
                    $pdf->Image((string) $file->getRealPath(), 0, 0, 10, 0, 'PNG');
                } catch (Exception) {
                    $fail('This PNG cannot be printed. Save it again as a normal 8-bit PNG without interlacing.');
                }
            }],
        ]);

        CertificateSignatory::save($validated['name'], $validated['title'], $request->file('signature'), $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Saved. New certificates will use these details.']);

        return back();
    }

    public function image(): BinaryFileResponse
    {
        $path = CertificateSignatory::current()['signature'];
        abort_if($path === null, 404);

        $response = response()->file($path, ['Content-Type' => 'image/png', 'X-Content-Type-Options' => 'nosniff']);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }
}
