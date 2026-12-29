<?php

namespace App\Support;

use App\Models\Participant;
use App\Models\Training;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

require_once dirname(__DIR__, 2) . '/third_party/fpdf/fpdf.php';

/**
 * A proof of payment with whose it is and what it pays for.
 *
 * Made each time it is opened, so it says what the registration says today and works
 * for files sent before this existed. The uploaded file itself is never changed. A
 * picture goes under the details on one page; a PDF gets the details as its first page. The details are a table.
 */
class ProofOfPaymentPdf extends \FPDF
{
    private const MARGIN = 12;

    /** Width of the table's first column. */
    private const LABEL = 45;

    /** Splitting a see-through picture needs several times its size in memory. */
    private const MOST_PIXELS = 25_000_000;

    /** @return string|null The PDF's bytes, or null when this file can only be shown as it is. */
    public static function of(Participant $participant, ?Training $training, string $path): ?string
    {
        try {
            $details = self::details($participant, $training);
            $bytes = (string) file_get_contents($path);

            return str_contains(substr($bytes, 0, 1024), '%PDF-')
                ? (new PdfFile($bytes))->withFirstPage(new PdfFile(self::draw($details, null)))
                : self::draw($details, $path);
        } catch (Throwable $e) {
            Log::info('A proof of payment is shown without its details.', ['participant' => $participant->id, 'reason' => $e->getMessage()]);

            return null;
        }
    }

    /** @return array<string, string> */
    public static function details(Participant $participant, ?Training $training): array
    {
        $agency = trim((string) $participant->agency_name);

        return [
            // Nobody is asked who paid: it is the agency, or the person when there is none.
            'Payor/Agency'        => $agency === '' ? $participant->fullName() : $agency,
            'Training'            => trim($participant->training . "\n" . $participant->date_training),
            // The fonts have no peso sign.
            'Training Fee'        => $training === null ? 'Not on record' : str_replace('₱', 'PHP ', $training->feeLabel()),
            'Name of Participant' => $participant->fullName(),
        ];
    }

    /** @param  array<string, string>  $details */
    private static function draw(array $details, ?string $picture): string
    {
        $pdf = new self('P', 'mm', 'A4');
        $pdf->SetMargins(self::MARGIN, self::MARGIN);
        $pdf->SetAutoPageBreak(false);
        $pdf->AddPage();
        $pdf->SetFont('Helvetica', 'B', 13);
        $pdf->Cell(0, 8, 'PROOF OF PAYMENT', 0, 1);
        $pdf->SetDrawColor(120);
        $pdf->SetFillColor(232, 236, 246);
        $valueWidth = 210 - 2 * self::MARGIN - self::LABEL;

        foreach ($details as $label => $value) {
            $top = $pdf->GetY();
            // The value first: how many lines it takes is how tall the row is.
            $pdf->SetXY(self::MARGIN + self::LABEL, $top + 1.5);
            $pdf->SetFont('Helvetica', '', 10);
            $pdf->MultiCell($valueWidth, 5, mb_convert_encoding($value, 'Windows-1252', 'UTF-8'), 0, 'L');
            $height = $pdf->GetY() + 1.5 - $top;
            $pdf->Rect(self::MARGIN + self::LABEL, $top, $valueWidth, $height);
            $pdf->SetXY(self::MARGIN, $top);
            $pdf->SetFont('Helvetica', 'B', 10);
            $pdf->Cell(self::LABEL, $height, $label, 1, 1, 'L', true);
        }

        if ($picture !== null) {
            $pdf->picture($picture, $pdf->GetY() + 5);
        }

        return $pdf->Output('S');
    }

    /** As large as fits below the details, and the way up a browser shows it. */
    private function picture(string $path, float $top): void
    {
        [$width, $height, $type] = @getimagesize($path) ?: throw new RuntimeException('Not a picture.');

        if ($width * $height > self::MOST_PIXELS && $type === IMAGETYPE_PNG) {
            throw new RuntimeException('The picture is too large.');
        }

        // By what the file is: some are named .png and hold a JPEG.
        $format = match ($type) {
            IMAGETYPE_JPEG => 'JPG',
            IMAGETYPE_PNG  => 'PNG',
            default        => throw new RuntimeException('This kind of picture cannot go in a PDF.'),
        };

        // Phones save a photo as the camera was held, and note how to turn it.
        $turn = $type === IMAGETYPE_JPEG ? (int) ((@exif_read_data($path) ?: [])['Orientation'] ?? 1) : 1;
        // Where the picture's right and up directions end up: [a, b, c, d] of the PDF matrix.
        [$a, $b, $c, $d] = match ($turn) {
            2       => [-1, 0, 0, 1],
            3       => [-1, 0, 0, -1],
            4       => [1, 0, 0, -1],
            5       => [0, -1, -1, 0],
            6       => [0, -1, 1, 0],
            7       => [0, 1, 1, 0],
            8       => [0, 1, -1, 0],
            default => [1, 0, 0, 1],
        };
        [$across, $down] = $a === 0 ? [$height, $width] : [$width, $height];
        $scale = min((210 - 2 * self::MARGIN) / $across, (297 - self::MARGIN - $top) / $down);
        $w = $width * $scale;
        $h = $height * $scale;
        $centreX = 105 * $this->k;
        $centreY = (297 - $top - $down * $scale / 2) * $this->k;

        // Turned about its own middle, which is then put in place.
        $this->_out(sprintf('q %d %d %d %d %.2F %.2F cm', $a, $b, $c, $d, $centreX, $centreY));
        $this->Image($path, -$w / 2, 297 - $h / 2, $w, $h, $format);
        $this->_out('Q');
    }

    /**
     * FPDF refuses 16-bit PNGs, which some phones make of screenshots, though a PDF can hold them.
     *
     * @param  string  $file
     * @return array<string, mixed>
     */
    protected function _parsepng($file): array
    {
        $bytes = (string) file_get_contents($file);
        $deep = ord($bytes[24] ?? "\0") === 16;

        if ($deep && ord($bytes[25]) >= 4) {
            throw new RuntimeException('A see-through 16-bit picture cannot go in a PDF.');
        }

        if ($deep) {
            $bytes[24] = "\x08";
        }

        $stream = fopen('php://memory', 'r+b') ?: throw new RuntimeException('No memory for the picture.');
        fwrite($stream, $bytes);
        rewind($stream);
        $info = $this->_parsepngstream($stream, $file);
        fclose($stream);

        if ($deep) {
            $info['bpc'] = 16;
            $info['dp'] = str_replace('/BitsPerComponent 8', '/BitsPerComponent 16', $info['dp']);
            $info['trns'] = '';
            $this->PDFVersion = '1.5';
        }

        return $info;
    }
}
