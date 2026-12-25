<?php

namespace App\Support;

use App\Enums\CertificateType;
use App\Models\IssuedCertificate;
use App\Services\QrCodeService;
use Closure;

/*
 * FPDF has no Composer package here, so it cannot be autoloaded: the require
 * has to run before the `extends` below is evaluated, which means at file
 * scope. See third_party/NOTICE.md for why FPDF specifically.
 */
require_once dirname(__DIR__, 2) . '/third_party/fpdf/fpdf.php';

/**
 * One training certificate, rendered exactly as the legacy generator rendered
 * it.
 *
 * ---------------------------------------------------------------------------
 * The layout is a reproduction, not a design
 * ---------------------------------------------------------------------------
 *
 * Every font, size, cell height and line of wording below is copied from
 * admin/hrd/generate_certificates.php, because the office already issues
 * certificates in this form and a reprint has to be indistinguishable from the
 * original. **Do not tidy the wording, re-space the cells or swap the font.**
 * "(Credit of [8] Technical Training Hours)" keeps its literal square brackets
 * for the same reason.
 *
 * What did change is where the names come from. The legacy endpoint took a
 * batch of names from an uploaded CSV and emitted one multi-page PDF per batch,
 * with nothing tying a page back to a participant row. Here each certificate is
 * a single page for one participant, named from that participant's own record
 * and recorded on `participants.cert_file`, so "who has a certificate, and for
 * what" is answerable from the database instead of from a filename.
 *
 * ---------------------------------------------------------------------------
 * No images, and why that matters
 * ---------------------------------------------------------------------------
 *
 * The legacy layout draws no image — its Header() has the logo call commented
 * out — so this one does not either. That is worth stating explicitly because
 * this host has neither GD nor Imagick: FPDF 1.86 can still embed JPEG and PNG
 * (it parses them itself, and extracts PNG alpha with zlib), so an image COULD
 * be added later, but only GIF is outright impossible. Check
 * CertificateServiceTest before adding one.
 */
class CertificatePdf extends \FPDF
{
    /** Millimetres in one px of the layout, which is drawn on a 794 x 1123 px sheet (A4 at 96 dpi). */
    private const MM = 25.4 / 96;

    private const SHEET_WIDTH = 794;

    private const RED = [236, 28, 45];

    private const NAVY = [42, 51, 143];

    private const INK = [31, 41, 55];

    /** Where the sheet being drawn starts, in px, and its scale. Only a combined format changes them. */
    private float $left = 0;

    private float $scale = 1;

    private bool $isFormat = false;

    /** Text size in px, before scaling. */
    private float $px = 19;

    /**
     * @param  array{name: string|null, title: string|null, signature: string|null}  $signatory  `signature` is a PNG path
     * @return string The PDF's bytes.
     */
    public static function render(IssuedCertificate $certificate, array $signatory, bool $compress = true): string
    {
        $sheets = $certificate->type->sheets();
        $combined = count($sheets) > 1;

        $pdf = new static($combined ? 'L' : 'P', 'mm', 'A4');
        $pdf->isFormat = true;
        $pdf->SetCompression($compress);
        $pdf->SetAutoPageBreak(false);
        $pdf->SetTitle(self::encode($certificate->type->label()));

        foreach (['Carlito', 'Roboto'] as $font) {
            $pdf->AddFont($font, '', $font . '-Regular.php', resource_path('fonts/fpdf'));
            $pdf->AddFont($font, 'B', $font . '-Bold.php', resource_path('fonts/fpdf'));
        }

        $pdf->AddPage();

        foreach ($sheets as $index => $sheet) {
            // Half a landscape page each: 1/√2, less a hair for rounding.
            $pdf->left = $index * 562;
            $pdf->scale = $combined ? 0.7065 : 1;
            $pdf->sheet($certificate, $sheet, $signatory);
        }

        return $pdf->Output('S');
    }

    /** @param  array{name: string|null, title: string|null, signature: string|null}  $signatory */
    private function sheet(IssuedCertificate $certificate, CertificateType $sheet, array $signatory): void
    {
        $background = (string) config('otrs.certificates.background');

        if ($background !== '') {
            $this->Image($background, $this->x(0), $this->y(0), $this->mm(self::SHEET_WIDTH), $this->mm(1123), 'JPG');
        }

        // The others are signed by hand.
        if ($certificate->mode !== 'Online') {
            $signatory['signature'] = null;
        }

        match ($sheet) {
            CertificateType::Certification => $this->certification($certificate, $signatory),
            CertificateType::Appearance    => $this->appearance($certificate, $signatory),
            default                        => $this->completion($certificate, $signatory),
        };

        if ($sheet->provesCompletion()) {
            $this->qrCode($certificate);
        }
    }

    // ------------------------------------------------------------- the formats

    /** @param  array{name: string|null, title: string|null, signature: string|null}  $signatory */
    private function completion(IssuedCertificate $certificate, array $signatory): void
    {
        $online = $certificate->mode === 'Online';

        $this->font('Carlito', '', 19);
        $this->centred('This', 223);
        $this->font('Roboto', 'B', 32, self::RED);
        $this->centred('CERTIFICATE OF COMPLETION', 257);
        $this->font('Carlito', '', 19);
        $this->centred('is given to', 310);

        $name = mb_strtoupper($certificate->recipient_name);
        $this->font('Carlito', 'B', 35, self::NAVY);
        $this->shrinkUntil(fn (): bool => $this->widthOf($name) <= 643, 8);
        $this->centred($name, 355 + (35 - $this->px) / 2);
        $this->SetDrawColor(...self::NAVY);
        $this->SetLineWidth($this->mm(1));
        $this->Line($this->x(189), $this->y(400), $this->x(605), $this->y(400));

        $this->font('Carlito', '', 19);
        $this->centred('for having successfully completed the', 412);

        $this->font('Carlito', 'B', 32, self::NAVY);
        $this->shrinkUntil(fn (): bool => count($this->wrap($certificate->training_name, 700)) <= 2, 20);
        $top = $this->centredLines($certificate->training_name, 442, 700) + 14;

        $this->font('Carlito', '', 19);

        if ($certificate->hours !== null) {
            $this->centred('(Credit of ' . ucfirst(self::inWords($certificate->hours)) . " [{$certificate->hours}] {$this->hoursLabel($certificate)})", $top);
            $top += 32;
        }

        if ($online) {
            $this->centred('conducted online by the', $top);
            $this->centred(config('otrs.certificates.office_name') . ' on', $top + 26);
            $this->centred($certificate->date_text . '.', $top + 52);
            $top += 78;
        } else {
            $top = $this->centredLines("held on {$certificate->date_text} at the {$certificate->venue}.", $top, 600);
        }

        $this->centred("Given this {$this->givenDate($certificate)}.", $top + 18);
        $this->signature($signatory, min(max(762, $top + 128), 880));
    }

    /** @param  array{name: string|null, title: string|null, signature: string|null}  $signatory */
    private function certification(IssuedCertificate $certificate, array $signatory): void
    {
        $this->font('Roboto', 'B', 35, self::RED);
        $this->centred('Certification', 265);

        $post = match (true) {
            filled($certificate->recipient_position) && filled($certificate->recipient_agency) => ", {$certificate->recipient_position} of the {$certificate->recipient_agency},",
            filled($certificate->recipient_position) => ", {$certificate->recipient_position},",
            filled($certificate->recipient_agency)   => " of the {$certificate->recipient_agency}",
            default                                  => '',
        };
        $hours = $certificate->hours === null
            ? ''
            : ' with ' . self::inWords($certificate->hours) . " ({$certificate->hours}) {$this->hoursLabel($certificate)}";

        $end = $this->letter('Roboto', 17.3, 14.7, 363, 106, 582, [
            [
                ['This is to certify that ', ''], [mb_strtoupper($certificate->recipient_name), 'B'], ["{$post} attended the ", ''],
                [$certificate->training_name, 'B'], [" {$this->held($certificate)} on {$certificate->date_text}{$hours}.", ''],
            ],
            [["Issued this {$this->givenDate($certificate)} for whatever purpose it may serve.", '']],
        ]);

        $this->signature($signatory, max(640, $end + 90));
    }

    /** @param  array{name: string|null, title: string|null, signature: string|null}  $signatory */
    private function appearance(IssuedCertificate $certificate, array $signatory): void
    {
        $this->font('Roboto', 'B', 37, self::RED);
        $this->centred('Certificate of Appearance', 257);

        $place = $certificate->mode === 'Online'
            ? config('otrs.certificates.office_name') . ', ' . config('otrs.certificates.office_address')
            : $certificate->venue;

        $end = $this->letter('Carlito', 20, 17.3, 360, 98, 597, [
            [
                ['This is to certify that ', ''], [mb_strtoupper($certificate->recipient_name), 'B'], [' attended the ', ''],
                [$certificate->training_name, 'B'], [" on {$certificate->date_text}, {$this->held($certificate)}.", ''],
            ],
            [['This further certifies that this Certificate of Appearance shall not substitute for the Certificate of Training '
                . 'which shall only be issued upon full payment of the registration fee and completion of the required training hours.', '']],
            [["Issued this {$this->givenDate($certificate)} at the {$place} for whatever purpose it may serve.", '']],
        ]);

        $this->signature($signatory, max(740, $end + 90));
    }

    // ---------------------------------------------------------------- wording

    private function held(IssuedCertificate $certificate): string
    {
        return match ($certificate->mode) {
            'Online' => "held online via {$certificate->venue}",
            'Hybrid' => 'held via a hybrid (in-person and online) setup',
            default  => "held at the {$certificate->venue}",
        };
    }

    private function hoursLabel(IssuedCertificate $certificate): string
    {
        return trim("{$certificate->hour_type} Training Hours");
    }

    /** "4th day of March 2026": the training's last day, or the issue date when it has none. */
    private function givenDate(IssuedCertificate $certificate): string
    {
        $date = $certificate->ends_on ?? $certificate->starts_on ?? $certificate->issued_at;

        return $date->format('jS') . ' day of ' . $date->format('F Y');
    }

    /** 1 to 999, spelled out. */
    private static function inWords(int $number): string
    {
        $ones = ['', 'one', 'two', 'three', 'four', 'five', 'six', 'seven', 'eight', 'nine', 'ten', 'eleven', 'twelve',
            'thirteen', 'fourteen', 'fifteen', 'sixteen', 'seventeen', 'eighteen', 'nineteen'];
        $tens = ['', '', 'twenty', 'thirty', 'forty', 'fifty', 'sixty', 'seventy', 'eighty', 'ninety'];

        return match (true) {
            $number < 20  => $ones[$number],
            $number < 100 => $tens[intdiv($number, 10)] . ($number % 10 ? '-' . $ones[$number % 10] : ''),
            default       => $ones[intdiv($number, 100)] . ' hundred' . ($number % 100 ? ' ' . self::inWords($number % 100) : ''),
        };
    }

    // ---------------------------------------------------------------- drawing

    /** @param  array{name: string|null, title: string|null, signature: string|null}  $signatory */
    private function signature(array $signatory, float $top): void
    {
        if ($signatory['signature'] !== null) {
            // Sized to sit over the name without being stretched.
            [$width, $height] = getimagesize($signatory['signature']) ?: [1, 1];
            $fit = min(204 / $width, 80 / $height);
            $this->Image(
                $signatory['signature'],
                $this->x((self::SHEET_WIDTH - $width * $fit) / 2),
                $this->y($top + 8 - $height * $fit),
                $this->mm($width * $fit),
                $this->mm($height * $fit),
                'PNG',
            );
        }

        $this->font('Carlito', 'B', 20);
        $this->centred((string) $signatory['name'], $top);
        $this->font('Carlito', '', 17);
        $this->centred((string) $signatory['title'], $top + 24);
    }

    /** Drawn as squares, so it needs no image library and prints sharp at any size. */
    private function qrCode(IssuedCertificate $certificate): void
    {
        $matrix = app(QrCodeService::class)->matrix($certificate->verifyUrl(), 'M');
        $size = 110;
        $module = $size / count($matrix);
        [$left, $top] = [70, 915];

        // The quiet zone a scanner needs, whatever the artwork has there.
        $this->SetFillColor(255);
        $this->Rect($this->x($left - 4 * $module), $this->y($top - 4 * $module), $this->mm($size + 8 * $module), $this->mm($size + 8 * $module), 'F');
        $this->SetFillColor(0);

        foreach ($matrix as $row => $modules) {
            // One rectangle for each unbroken run, which leaves no hairlines inside it.
            preg_match_all('/1+/', $modules, $runs, PREG_OFFSET_CAPTURE);

            foreach ($runs[0] as [$run, $column]) {
                $this->Rect($this->x($left + $column * $module), $this->y($top + $row * $module), $this->mm(strlen($run) * $module), $this->mm($module), 'F');
            }
        }

        $this->font('Carlito', '', 12);
        $number = "Cert No: {$certificate->number}";
        $this->put($number, max(20, $left + ($size - $this->widthOf($number)) / 2), $top + $size + 12);
    }

    /**
     * Justified paragraphs that can mix bold and regular words, which FPDF cannot do itself.
     *
     * @param  list<list<array{string, string}>>  $paragraphs  runs of [text, style]
     * @return float Where the text ends, in px.
     */
    private function letter(string $family, float $size, float $smallest, float $top, float $left, float $width, array $paragraphs): float
    {
        $length = array_sum(array_map(fn (array $runs): int => mb_strlen(implode('', array_column($runs, 0))), $paragraphs));
        $px = max($smallest, $size - max(0, $length - 450) / 100);

        foreach ($paragraphs as $runs) {
            $this->font($family, '', $px);
            $space = $this->widthOf(' ');
            $lines = [[]];
            $used = 0;

            foreach ($this->words($runs) as $word) {
                $wide = 0;

                foreach ($word as [$text, $style]) {
                    $this->font($family, $style, $px);
                    $wide += $this->widthOf($text);
                }

                if ($used > 0 && $used + $space + $wide > $width) {
                    $lines[] = [];
                    $used = 0;
                }

                $lines[count($lines) - 1][] = [$word, $wide];
                $used += ($used > 0 ? $space : 0) + $wide;
            }

            foreach ($lines as $index => $line) {
                $gaps = count($line) - 1;
                $gap = $index === count($lines) - 1 || $gaps < 1 ? $space : ($width - array_sum(array_column($line, 1))) / $gaps;
                $x = $left;

                foreach ($line as [$word, $wide]) {
                    foreach ($word as [$text, $style]) {
                        $this->font($family, $style, $px);
                        $this->put($text, $x, $top);
                        $x += $this->widthOf($text);
                    }

                    $x += $gap;
                }

                $top += $px * 1.5;
            }

            $top += $px;
        }

        return $top;
    }

    /**
     * Words as runs of [text, style]: a bold name and the comma after it are one word.
     *
     * @param  list<array{string, string}>  $runs
     * @return list<list<array{string, string}>>
     */
    private function words(array $runs): array
    {
        $words = [[]];

        foreach ($runs as [$text, $style]) {
            foreach (explode(' ', $text) as $index => $part) {
                if ($index > 0) {
                    $words[] = [];
                }

                if ($part !== '') {
                    $words[count($words) - 1][] = [$part, $style];
                }
            }
        }

        return array_values(array_filter($words));
    }

    /** @param  array{int, int, int}  $colour */
    private function font(string $family, string $style, float $px, array $colour = self::INK): void
    {
        $this->px = $px;
        $this->SetFont($family, $style, $px * 0.75 * $this->scale);
        $this->SetTextColor(...$colour);
    }

    /** @param  Closure(): bool  $fits */
    private function shrinkUntil(Closure $fits, float $smallest): void
    {
        while (! $fits() && $this->px > $smallest) {
            $this->px--;
            $this->SetFontSize($this->px * 0.75 * $this->scale);
        }
    }

    /** @return list<string> */
    private function wrap(string $text, float $width): array
    {
        $lines = [];
        $line = '';

        foreach (preg_split('/\s+/u', trim($text)) ?: [] as $word) {
            $longer = $line === '' ? $word : "{$line} {$word}";

            if ($line !== '' && $this->widthOf($longer) > $width) {
                $lines[] = $line;
                $line = $word;
            } else {
                $line = $longer;
            }
        }

        return [...$lines, $line];
    }

    /** @return float Where the next line would start, in px. */
    private function centredLines(string $text, float $top, float $width): float
    {
        foreach ($this->wrap($text, $width) as $line) {
            $this->centred($line, $top);
            $top += max(26, $this->px * 1.15);
        }

        return $top;
    }

    private function centred(string $text, float $top): void
    {
        $this->put($text, (self::SHEET_WIDTH - $this->widthOf($text)) / 2, $top);
    }

    private function put(string $text, float $left, float $top): void
    {
        // FPDF places text by its baseline, about four fifths of the way down.
        $this->Text($this->x($left), $this->y($top + $this->px * 0.8), self::encode($text));
    }

    /** In px, whatever the sheet's scale. */
    private function widthOf(string $text): float
    {
        return $this->GetStringWidth(self::encode($text)) / self::MM / $this->scale;
    }

    private static function encode(string $text): string
    {
        return mb_convert_encoding($text, 'Windows-1252', 'UTF-8');
    }

    private function x(float $px): float
    {
        return ($this->left + $px * $this->scale) * self::MM;
    }

    private function y(float $px): float
    {
        return $px * $this->scale * self::MM;
    }

    private function mm(float $px): float
    {
        return $px * $this->scale * self::MM;
    }

    /** Whether the certificate fonts, which hold Western European letters only, have every character. */
    public static function canPrint(string $text): bool
    {
        return mb_check_encoding($text, 'UTF-8')
            && mb_convert_encoding(mb_convert_encoding($text, 'Windows-1252', 'UTF-8'), 'UTF-8', 'Windows-1252') === $text;
    }

    /**
     * Reprinted at the top of every page by FPDF itself.
     *
     * Kept as a Header() override rather than being inlined after AddPage(),
     * which would render identically today but would silently stop repeating
     * if a certificate ever grew past one page.
     */
    public function Header(): void // phpcs:ignore
    {
        if ($this->isFormat) {
            return;
        }

        $this->SetFont('Arial', 'B', 12);
        $this->Cell(0, 10, 'Civil Service Commission National Capital Region', 0, 1, 'C');
        $this->Ln(10);
    }

    /**
     * Append one participant's certificate page.
     *
     * @param  string  $name  Already uppercased by the caller.
     * @param  string  $trainingName  The programme, as the participant's row stores it.
     * @param  string  $hours  Credited training hours.
     * @param  string  $trainingType  "Technical", "Foundation", …
     * @param  string  $date  The programme's dates, as text.
     */
    public function addCertificate(
        string $name,
        string $trainingName,
        string $hours,
        string $trainingType,
        string $date,
    ): void {
        $this->AddPage();

        $this->SetFont('Arial', 'B', 20);
        $this->Cell(0, 15, 'Certificate of Completion', 0, 1, 'C');

        $this->SetFont('Arial', '', 16);
        $this->Cell(0, 10, 'This is to certify that', 0, 1, 'C');
        $this->SetFont('Arial', 'B', 18);
        $this->Cell(0, 10, strtoupper($name), 0, 1, 'C');
        $this->SetFont('Arial', '', 16);
        $this->Cell(0, 10, 'for having successfully completed the', 0, 1, 'C');
        $this->SetFont('Arial', 'I', 16);
        $this->Cell(0, 10, $trainingName, 0, 1, 'C');
        $this->SetFont('Arial', '', 14);
        $this->Cell(0, 10, "(Credit of [$hours] $trainingType Training Hours)", 0, 1, 'C');
        $this->Cell(0, 10, 'conducted online by the', 0, 1, 'C');
        $this->Cell(0, 10, "Civil Service Commission National Capital Region on $date", 0, 1, 'C');
    }
}
