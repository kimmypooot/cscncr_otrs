<?php

namespace Tests\Feature;

use App\Models\Participant;
use App\Models\Training;
use App\Support\PdfFile;
use App\Support\ProofOfPaymentPdf;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** The payor, training, fee and participant, inside the proof of payment itself. */
class ProofOfPaymentPdfTest extends TestCase
{
    private string $path;

    protected function setUp(): void
    {
        parent::setUp();
        $this->path = (string) tempnam(sys_get_temp_dir(), 'pop');
    }

    protected function tearDown(): void
    {
        @unlink($this->path);
        parent::tearDown();
    }

    private function person(string $agency = 'Department of Health'): Participant
    {
        return (new Participant)->forceFill([
            'id' => 1, 'fname' => 'JUAN', 'lname' => 'PEÑA', 'agency_name' => $agency,
            'training' => 'Records Management Course', 'date_training' => 'March 02-04, 2027',
        ]);
    }

    private function pdfOf(string $bytes): ?string
    {
        file_put_contents($this->path, $bytes);

        return ProofOfPaymentPdf::of($this->person(), (new Training)->forceFill(['fee' => '3200']), $this->path);
    }

    private static function png(int $depth): string
    {
        $chunk = fn (string $type, string $data): string => pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data));

        return "\x89PNG\r\n\x1a\n" . $chunk('IHDR', pack('NNCCCCC', 1, 1, $depth, 2, 0, 0, 0))
            . $chunk('IDAT', (string) gzcompress("\0" . str_repeat("\x7f", 3 * intdiv($depth, 8)))) . $chunk('IEND', '');
    }

    public function test_the_details_are_the_four_asked_for(): void
    {
        $training = (new Training)->forceFill(['fee' => '3200']);

        $this->assertSame([
            'Payor/Agency'        => 'Department of Health',
            'Training'            => "Records Management Course\nMarch 02-04, 2027",
            'Training Fee'        => 'PHP 3,200',
            'Name of Participant' => $this->person()->fullName(),
        ], ProofOfPaymentPdf::details($this->person(), $training));

        $this->assertSame($this->person()->fullName(), ProofOfPaymentPdf::details($this->person(' '), $training)['Payor/Agency']);
    }

    #[DataProvider('depths')]
    public function test_a_picture_becomes_one_page_with_the_details(int $depth): void
    {
        $pdf = (string) $this->pdfOf(self::png($depth));

        $this->assertStringContainsString('/Count 1', $pdf);
        $this->assertStringContainsString('/BitsPerComponent ' . $depth, $pdf);
    }

    /** @return array<string, array{int}> */
    public static function depths(): array
    {
        return ['ordinary' => [8], 'a deep screenshot' => [16]];
    }

    public function test_a_pdf_gets_a_first_page_and_keeps_every_byte(): void
    {
        $original = (string) $this->pdfOf(self::png(8));
        $pdf = (string) $this->pdfOf($original);

        $this->assertStringStartsWith(rtrim($original), $pdf);
        $this->assertMatchesRegularExpression('~/Kids \[\d+ 0 R 3 0 R~', substr($pdf, strlen($original)));
        $this->assertStringContainsString('/Count 2', $pdf);
        new PdfFile($pdf);
    }

    public function test_a_file_that_cannot_be_read_is_left_as_it_is(): void
    {
        $this->assertNull($this->pdfOf("%PDF-1.4\n%%EOF"));
        $this->assertNull($this->pdfOf('not a picture'));

        // Its length is its own length.
        $loop = "%PDF-1.5\n1 0 obj\n<</Type /XRef /W [1 2 1] /Size 2 /Root 1 0 R /Length 1 0 R>>\nstream\n\nendstream\nendobj\n";
        $this->assertNull($this->pdfOf($loop . "startxref\n9\n%%EOF"));
        $table = "%PDF-1.4\n1 0 obj\n<</Length 1 0 R>>\nstream\n\nendstream\nendobj\n";
        $this->assertNull($this->pdfOf($table . "xref\n1 1\n0000000009 00000 n \ntrailer\n<</Root 1 0 R /Size 2>>\nstartxref\n" . strlen($table) . "\n%%EOF"));
    }
}
