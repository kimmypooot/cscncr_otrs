<?php

namespace Tests\Feature;

use App\Enums\CertificateSigner;
use App\Enums\CertificateType;
use App\Models\IssuedCertificate;
use App\Support\CertificatePdf;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\PreparesCertificates;
use Tests\TestCase;

/** The drawn page. The live server has no GD and no Imagick, so nothing here may need them. */
class CertificatePdfTest extends TestCase
{
    use PreparesCertificates;

    private const NUMBER = 'CSCNCR-2026-00001';

    protected function setUp(): void
    {
        parent::setUp();

        $this->root = storage_path('framework/testing/certificate_pdf_' . getmypid());
        File::ensureDirectoryExists($this->root);
        File::put($this->root . '/background.jpg', (string) base64_decode(self::JPEG));
        File::put($this->root . '/signature.png', $this->rgbaPngBytes());
        config([
            'otrs.certificates.background'     => $this->root . '/background.jpg',
            'otrs.certificates.office_address' => 'Sample Street, Sample City',
        ]);
    }

    protected function tearDown(): void
    {
        $this->removeCertificateStorage();

        parent::tearDown();
    }

    /** @param  array<string, mixed>  $overrides */
    private function certificate(CertificateType $type, array $overrides = []): IssuedCertificate
    {
        return new IssuedCertificate(array_merge([
            'type'               => $type,
            'recipient_name'     => 'JUAN D. PEÑA',
            'recipient_position' => 'Records Officer II',
            'recipient_agency'   => 'Department of Health',
            'number'             => $type->provesCompletion() ? self::NUMBER : null,
            'token'              => str_repeat('ab', 32),
            'training_name'      => 'Records Management Course',
            'date_text'          => '2-4 March 2026',
            'starts_on'          => '2026-03-02',
            'ends_on'            => '2026-03-04',
            'mode'               => 'Face to Face',
            'venue'              => 'Sample Hall',
            'hours'              => 24,
            'hour_type'          => 'Technical',
            'issued_at'          => '2026-03-10 09:00:00',
        ], $overrides));
    }

    private function draw(IssuedCertificate $certificate): string
    {
        return CertificatePdf::render($certificate, fn (CertificateSigner $signer): array => [
            ...($signer === CertificateSigner::Director ? ['name' => 'ANA B. CRUZ', 'title' => 'Director IV'] : ['name' => 'Ben C. Diaz', 'title' => 'Chief HRS']),
            'signature' => $this->root . '/signature.png',
        ], compress: false);
    }

    /** Every piece of text drawn, joined: the letter formats place each word on its own. */
    private function text(string $pdf): string
    {
        preg_match_all('/\(((?:[^()\\\\]|\\\\.)*)\) Tj/s', $pdf, $found);

        // A bold name and the comma after it are drawn apart, with no space between them.
        return str_replace(' ,', ',', mb_convert_encoding(stripslashes(implode(' ', $found[1])), 'UTF-8', 'Windows-1252'));
    }

    /** @return array<string, array{CertificateType}> */
    public static function formats(): array
    {
        return array_combine(
            array_column(CertificateType::cases(), 'value'),
            array_map(fn (CertificateType $type) => [$type], CertificateType::cases()),
        );
    }

    #[DataProvider('formats')]
    public function test_every_format_is_drawn_without_gd_or_imagick(CertificateType $type): void
    {
        $this->assertFalse(extension_loaded('gd'), 'This host is expected to have no GD.');
        $this->assertFalse(extension_loaded('imagick'), 'This host is expected to have no Imagick.');

        $pdf = $this->draw($this->certificate($type));

        $this->assertStringStartsWith('%PDF', $pdf);
        $this->assertStringContainsString('/Count 1', $pdf);
        $this->assertStringContainsString('JUAN D. PEÑA', $this->text($pdf));
    }

    public function test_each_sheet_names_its_own_signatory(): void
    {
        $signed = [
            'completion'           => [1, 0],
            'certification'        => [0, 1],
            'appearance'           => [0, 1],
            'merged'               => [1, 1],
            'merged_certification' => [0, 2],
        ];

        foreach (CertificateType::cases() as $type) {
            $text = $this->text($this->draw($this->certificate($type)));

            $this->assertSame($signed[$type->value], [substr_count($text, 'ANA B. CRUZ'), substr_count($text, 'BEN C. DIAZ')], $type->value);
        }
    }

    public function test_the_wording_of_a_completion(): void
    {
        $online = $this->text($this->draw($this->certificate(CertificateType::Completion, ['mode' => 'Online', 'venue' => 'Zoom'])));

        foreach ([
            'CERTIFICATE OF COMPLETION', 'is given to', 'for having successfully completed the', 'Records Management Course',
            '(Credit of Twenty-four [24] Technical Training Hours)', 'conducted online by the',
            'Civil Service Commission National Capital Region on', '2-4 March 2026.', 'Given this 4th day of March 2026.',
            'ANA B. CRUZ', 'Director IV', 'Cert No: ' . self::NUMBER,
        ] as $line) {
            $this->assertStringContainsString($line, $online);
        }

        $this->assertStringContainsString('held on 2-4 March 2026 at the Sample Hall.', $this->text($this->draw($this->certificate(CertificateType::Completion))));
    }

    public function test_the_wording_of_a_certification(): void
    {
        $this->assertStringContainsString(
            'This is to certify that JUAN D. PEÑA, Records Officer II of the Department of Health, attended the Records Management Course'
            . ' held online via Zoom on 2-4 March 2026 with twenty-four (24) Technical Training Hours.'
            . ' Issued this 4th day of March 2026 for whatever purpose it may serve.',
            $this->text($this->draw($this->certificate(CertificateType::Certification, ['mode' => 'Online', 'venue' => 'Zoom']))),
        );

        $this->assertStringContainsString(
            'certify that JUAN D. PEÑA attended the',
            $this->text($this->draw($this->certificate(CertificateType::Certification, ['recipient_position' => null, 'recipient_agency' => null]))),
        );
    }

    public function test_an_appearance_has_no_number_and_no_qr_code(): void
    {
        $pdf = $this->draw($this->certificate(CertificateType::Appearance));

        $this->assertStringNotContainsString('Cert No', $this->text($pdf));
        $this->assertSame(0, substr_count($pdf, ' re f'));
        $this->assertGreaterThan(200, substr_count($this->draw($this->certificate(CertificateType::Completion)), ' re f'));

        // The logo in the centre of the code.
        $size = getimagesize(config('otrs.qr.logo'));
        $logo = "/Width {$size[0]}\n/Height {$size[1]}";
        $this->assertStringNotContainsString($logo, $pdf);
        $this->assertStringContainsString($logo, $this->draw($this->certificate(CertificateType::Completion)));
        $this->assertStringContainsString('shall not substitute for the Certificate of Training', $this->text($pdf));
        $this->assertStringContainsString('at the Sample Hall for whatever purpose it may serve.', $this->text($pdf));
        $this->assertStringContainsString(
            'at the Civil Service Commission National Capital Region, Sample Street, Sample City for whatever',
            $this->text($this->draw($this->certificate(CertificateType::Appearance, ['mode' => 'Online']))),
        );
    }

    public function test_the_signature_is_printed_on_online_trainings_only(): void
    {
        $images = fn (string $mode) => substr_count($this->draw($this->certificate(CertificateType::Completion, ['mode' => $mode])), '/SMask');

        $this->assertSame(1, $images('Online'));
        $this->assertSame(0, $images('Face to Face'));
        $this->assertSame(0, $images('Hybrid'));
    }

    public function test_the_combined_formats_are_one_landscape_page_with_one_qr_code(): void
    {
        $pdf = $this->draw($this->certificate(CertificateType::Merged));

        $this->assertStringContainsString('/MediaBox [0 0 841.89 595.28]', $pdf);
        $this->assertSame(1, substr_count($this->text($pdf), 'Cert No'));
        $this->assertStringContainsString('CERTIFICATE OF COMPLETION', $this->text($pdf));
        $this->assertStringContainsString('Certificate of Appearance', $this->text($pdf));
    }

    public function test_long_names_titles_and_venues_stay_on_the_page(): void
    {
        $long = [
            'recipient_name' => str_repeat('MARIA CRISTINA ', 4),
            'training_name'  => trim(str_repeat('Supervisory Development Course Track ', 7)),
            'venue'          => trim(str_repeat('Regional Convention Center and Hotel ', 6)),
        ];

        foreach (CertificateType::cases() as $type) {
            $pdf = new class extends CertificatePdf
            {
                /** @var list<array{float, float, float}> */
                public static array $drawn = [];

                public function Text($x, $y, $txt): void
                {
                    self::$drawn[] = [$x, $x + $this->GetStringWidth($txt), $y];
                    parent::Text($x, $y, $txt);
                }
            };
            $pdf::$drawn = [];
            $pdf::render($this->certificate($type, $long), fn (): array => ['name' => 'ANA B. CRUZ', 'title' => 'Director IV', 'signature' => null]);

            $landscape = count($type->sheets()) > 1;
            $this->assertNotEmpty($pdf::$drawn);
            $this->assertGreaterThanOrEqual(0, min(array_column($pdf::$drawn, 0)), $type->value);
            $this->assertLessThanOrEqual($landscape ? 297.1 : 210.1, max(array_column($pdf::$drawn, 1)), $type->value);
            $this->assertLessThanOrEqual($landscape ? 210 : 297, max(array_column($pdf::$drawn, 2)), $type->value);
        }
    }

    public function test_it_knows_which_characters_it_can_print(): void
    {
        $this->assertTrue(CertificatePdf::canPrint('PEÑA – “José”'));
        $this->assertFalse(CertificatePdf::canPrint('Şahin'));
        $this->assertFalse(CertificatePdf::canPrint('李'));
    }
}
