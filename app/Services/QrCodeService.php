<?php

namespace App\Services;

use RuntimeException;

/**
 * Renders a document's verification QR as a self-contained SVG.
 *
 * Port of the legacy root-level QrCodeService.php. The constants and the
 * rendering geometry are kept IDENTICAL to it on purpose: both apps write into
 * the same document_qr/ directory under the same filenames, so a QR regenerated
 * by either must be indistinguishable from one the other produced.
 *
 * SVG rather than PNG is not a stylistic choice. This host has neither GD nor
 * Imagick loaded, which rules out phpqrcode's usual raster output path
 * (QRcode::png()) and any raster compositing for the centre-seal requirement.
 * SVG also prints crisply at any size, which matters for something stamped onto
 * a physical document.
 *
 * How it works:
 *   1. phpqrcode's pure encoder produces the dark/light module matrix via
 *      QRcode::text() — no image rendering happens inside the library at all.
 *   2. This class draws that matrix as <rect> elements and overlays a white
 *      rounded plate plus the base64-embedded CSC seal in the centre.
 *
 * Error correction is fixed at level H (~30% of modules recoverable) precisely
 * so the centre logo never threatens scannability. The logo spans
 * LOGO_MODULE_FRACTION of the code's WIDTH, and the budget is a fraction of
 * module AREA, so it obscures roughly fraction² — about 7% at 0.26, well inside
 * budget. Do not lower the error-correction level or raise that fraction
 * without re-checking that arithmetic.
 */
class QrCodeService
{
    /**
     * Pixel size of one module in the SVG's own coordinate space. Arbitrary,
     * since SVG is scalable — chosen so the raw markup is easy to read.
     */
    private const MODULE_PX = 8;

    /**
     * Quiet zone in modules. 4 is the minimum the QR spec requires around a
     * symbol; less risks misreads against busy print backgrounds.
     */
    private const QUIET_ZONE_MODULES = 4;

    /** Logo footprint as a fraction of the module-grid width, quiet zone excluded. */
    private const LOGO_MODULE_FRACTION = 0.26;

    /**
     * Renders and saves the QR for one document, returning the web-relative
     * path to store in hrd_documents.qr_path.
     *
     * $documentCode must already be assigned — this runs AFTER the row has its
     * code, so the filename is stable and human-meaningful. The filename is not
     * the secret; the token inside the encoded URL is.
     */
    public function generate(string $documentCode, string $verifyUrl): string
    {
        $svg = $this->buildSvg($verifyUrl);

        $safeName = preg_replace('/[^A-Za-z0-9_-]/', '_', $documentCode);
        $dir      = $this->outputDir();
        $path     = $dir . '/' . $safeName . '.svg';

        if (file_put_contents($path, $svg) === false) {
            throw new RuntimeException("Failed to write QR file: {$path}");
        }

        @chmod($path, 0644);

        return config('otrs.qr.path_prefix') . $safeName . '.svg';
    }

    /** Builds the SVG markup for a URL. */
    public function buildSvg(string $verifyUrl): string
    {
        return $this->buildSvgFromMatrix($this->matrix($verifyUrl, 'H'));
    }

    /**
     * @param  string  $level  'H' or 'Q': the logo covers the centre, so anything lower may not scan. 'Q' has larger squares.
     * @return array<int, string> One string of 0s and 1s per row, without the quiet zone.
     */
    public function matrix(string $url, string $level): array
    {
        $this->loadEncoder();

        return \QRcode::text($url, false, $level, 1, 0);
    }

    /**
     * Renders an already-encoded module matrix.
     *
     * Split from buildSvg() so a matrix recovered some other way can go through
     * the exact same rendering path. The case that matters: re-rendering a
     * saved QR with updated logo or sizing constants WITHOUT re-encoding, which
     * would otherwise need the verify URL — i.e. the raw token, which this
     * module deliberately never keeps after showing it once. Every module is
     * drawn in the file regardless of what the logo visually covers, so the
     * full grid is always recoverable from a saved file.
     *
     * @param  array<int, string>  $matrix
     */
    public function buildSvgFromMatrix(array $matrix): string
    {
        $moduleCount = count($matrix);
        $quiet       = self::QUIET_ZONE_MODULES;
        $px          = self::MODULE_PX;
        $sizePx      = ($moduleCount + 2 * $quiet) * $px;

        $rects = '';
        for ($y = 0; $y < $moduleCount; $y++) {
            $row = $matrix[$y];
            for ($x = 0; $x < $moduleCount; $x++) {
                if ($row[$x] !== '1') {
                    continue;
                }
                $rects .= '<rect x="' . (($x + $quiet) * $px) . '" y="' . (($y + $quiet) * $px)
                        . '" width="' . $px . '" height="' . $px . '"/>';
            }
        }

        return '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
            . '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" '
            . 'viewBox="0 0 ' . $sizePx . ' ' . $sizePx . '" width="' . $sizePx . '" height="' . $sizePx . '" '
            . 'role="img" aria-label="QR code — scan to verify this document on the CSC NCR HRD verification page">'
            . '<rect width="100%" height="100%" fill="#ffffff"/>'
            . '<g fill="#000000">' . $rects . '</g>'
            . $this->buildLogoOverlay($moduleCount, $quiet, $px, $sizePx)
            . '</svg>';
    }

    /** How many modules wide the logo is. Its white plate is one more on each side. */
    public static function logoModules(int $moduleCount): int
    {
        return max(5, (int) round($moduleCount * self::LOGO_MODULE_FRACTION));
    }

    private function buildLogoOverlay(int $moduleCount, int $quiet, int $px, int $sizePx): string
    {
        $dataUri = $this->logoDataUri();

        // A missing seal degrades to a plain QR rather than failing the whole
        // creation — the code still scans and still verifies, which is the part
        // that matters.
        if ($dataUri === null) {
            return '';
        }

        $logoPx = self::logoModules($moduleCount) * $px;
        $center      = $sizePx / 2;

        $platePad  = $px;
        $plateSize = $logoPx + $platePad * 2;
        $plateXY   = $center - $plateSize / 2;
        $logoXY    = $center - $logoPx / 2;

        return '<rect x="' . $plateXY . '" y="' . $plateXY . '" width="' . $plateSize . '" height="' . $plateSize
            . '" rx="' . $px . '" fill="#ffffff" stroke="#010483" stroke-width="' . max(1, (int) ($px / 4)) . '"/>'
            . '<image x="' . $logoXY . '" y="' . $logoXY . '" width="' . $logoPx . '" height="' . $logoPx
            . '" href="' . $dataUri . '" xlink:href="' . $dataUri . '" preserveAspectRatio="xMidYMid meet"/>';
    }

    private function logoDataUri(): ?string
    {
        static $cached = null; // false = checked and unavailable; null = not checked

        if ($cached !== null) {
            return $cached === false ? null : $cached;
        }

        $source = config('otrs.qr.logo');

        if (! is_file($source) || ($bytes = @file_get_contents($source)) === false) {
            $cached = false;

            return null;
        }

        return $cached = 'data:image/png;base64,' . base64_encode($bytes);
    }

    private function outputDir(): string
    {
        $dir = config('otrs.qr.output_dir');

        if (! is_dir($dir) && ! @mkdir($dir, 0755, true) && ! is_dir($dir)) {
            throw new RuntimeException("QR output directory is not writable: {$dir}");
        }

        return $dir;
    }

    /**
     * Loads the legacy phpqrcode encoder.
     *
     * Required as a plain file because the library predates autoloading and
     * declares a global QRcode class. Guarded so a missing vendored library
     * fails loudly here rather than as "Class QRcode not found" deeper in.
     */
    private function loadEncoder(): void
    {
        if (class_exists(\QRcode::class, false)) {
            return;
        }

        $library = config('otrs.qr.library');

        if (! is_file($library)) {
            throw new RuntimeException("phpqrcode library not found at: {$library}");
        }

        require_once $library;
    }
}
