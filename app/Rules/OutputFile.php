<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;
use ZipArchive;

/**
 * A PDF, a picture or an Office file, by its name and its content alike.
 *
 * Office files are looked into, because by content alone some are only "zip".
 * Their stated kind also tells a macro-enabled file from a plain one.
 */
class OutputFile implements ValidationRule
{
    private const MIMES = [
        'pdf'  => 'application/pdf',
        'jpg'  => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png'  => 'image/png',
    ];

    private const OFFICE = [
        'docx' => 'wordprocessingml.document.main+xml',
        'xlsx' => 'spreadsheetml.sheet.main+xml',
        'pptx' => 'presentationml.presentation.main+xml',
    ];

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $extension = $value instanceof UploadedFile ? strtolower($value->getClientOriginalExtension()) : '';

        $accepted = $value instanceof UploadedFile && (isset(self::OFFICE[$extension])
            ? $this->isOffice((string) $value->getRealPath(), self::OFFICE[$extension])
            : isset(self::MIMES[$extension]) && $value->getMimeType() === self::MIMES[$extension]);

        if (! $accepted) {
            $fail('Please use a PDF, DOCX, XLSX, PPTX, JPG or PNG file. Save an older Office file in the newer format first, and remove any password.');
        }
    }

    private function isOffice(string $path, string $kind): bool
    {
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            return false;
        }

        $types = (string) $zip->getFromName('[Content_Types].xml', 1_000_000);
        $zip->close();

        return str_contains($types, $kind);
    }
}
