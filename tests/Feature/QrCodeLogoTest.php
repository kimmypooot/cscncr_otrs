<?php

namespace Tests\Feature;

use App\Services\QrCodeService;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Every QR code has the CSC NCR logo in its centre, and must still scan. */
class QrCodeLogoTest extends TestCase
{
    /** @return array<string, array{string, int}> Attendance and document codes use H, certificates Q. */
    public static function codes(): array
    {
        $codes = [];

        foreach (['H' => range(60, 150, 10), 'Q' => range(90, 150, 10)] as $level => $lengths) {
            foreach ($lengths as $length) {
                $codes["{$level}, {$length} characters"] = [$level, $length];
            }
        }

        return $codes;
    }

    /** Takes everything under the logo's plate as lost, and counts it against what each block can recover. */
    #[DataProvider('codes')]
    public function test_the_logo_covers_less_than_the_code_can_recover(string $level, int $length): void
    {
        $matrix = app(QrCodeService::class)->matrix(str_pad('https://', $length, 'a1b2'), $level);
        $width = count($matrix);
        $version = ($width - 17) / 4;

        $spec = [0, 0, 0, 0, 0];
        \QRspec::getEccSpec($version, $level === 'H' ? QR_ECLEVEL_H : QR_ECLEVEL_Q, $spec);
        [$few, $fewData, $ecc, $many, $manyData] = $spec;
        $blocks = $few + $many;

        // Which block each codeword belongs to, in the order they are laid out.
        $owners = [];
        for ($i = 0; $i < max($fewData, $manyData); $i++) {
            for ($block = 0; $block < $blocks; $block++) {
                if ($i < ($block < $few ? $fewData : $manyData)) {
                    $owners[] = $block;
                }
            }
        }
        for ($i = 0; $i < $ecc * $blocks; $i++) {
            $owners[] = $i % $blocks;
        }

        $plate = QrCodeService::logoModules($width) + 2;
        [$from, $to] = [($width - $plate) / 2, ($width + $plate) / 2];
        $covered = fn (int $at): bool => $at + 1 > $from && $at < $to;

        $frame = \QRspec::newFrame($version);
        $filler = new \FrameFiller($width, $frame);
        $lost = array_fill(0, $blocks, []);
        foreach ($owners as $codeword => $block) {
            for ($bit = 0; $bit < 8; $bit++) {
                $at = $filler->next();
                if ($covered($at['x']) && $covered($at['y'])) {
                    $lost[$block][$codeword] = true;
                }
            }
        }

        $worst = max(array_map(count(...), $lost));
        $this->assertGreaterThan(0, $worst);
        // At most three quarters of what can be recovered, which leaves some for dirt and folds.
        $this->assertLessThanOrEqual(intdiv($ecc, 2) * 0.75, $worst, "Version {$version}: {$worst} lost of " . intdiv($ecc, 2));
    }

    public function test_the_logo_is_on_the_svg_codes_and_small_enough_for_a_phone(): void
    {
        $svg = app(QrCodeService::class)->buildSvg('https://example.ph/attendance/1/abc');

        $this->assertStringContainsString('<image ', $svg);
        $this->assertStringContainsString(base64_encode((string) file_get_contents(config('otrs.qr.logo'))), $svg);
        $this->assertLessThan(150_000, strlen($svg));
    }
}
