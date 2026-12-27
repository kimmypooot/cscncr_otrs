<?php

namespace Tests\Feature;

use App\Enums\CertificateSigner;
use App\Support\CertificateSignatory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesLegacyTables;
use Tests\Concerns\CreatesStaffUsers;
use Tests\Concerns\PreparesCertificates;
use Tests\TestCase;

class CertificateSignatoryTest extends TestCase
{
    use CreatesLegacyTables;
    use CreatesStaffUsers;
    use PreparesCertificates;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createSystemSettingsTable();
        $this->prepareCertificateStorage();
    }

    protected function tearDown(): void
    {
        $this->removeCertificateStorage();

        parent::tearDown();
    }

    public function test_hrd_saves_the_signatory(): void
    {
        $this->actingAs($this->hrdAdmin())
            ->post(route('certificate-signatory.update', 'director'), ['name' => 'Atty. Ana O\'Cruz', 'title' => 'Director IV', 'signature' => $this->png()])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $saved = CertificateSignatory::current(CertificateSigner::Director);
        $this->assertSame('Atty. Ana O\'Cruz', $saved['name']);
        $this->assertSame('Director IV', $saved['title']);
        $this->assertFileExists((string) $saved['signature']);
        $this->assertStringStartsWith((string) realpath($this->root), (string) $saved['signature']);
        $this->assertSame(1, DB::table('audit_log')->where('action', 'CERTIFICATE_SIGNATORY_CHANGED')->count());

        $response = $this->get(route('certificate-signatory.image', 'director'))->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->get(route('certificate-signatory.edit'))->assertOk()
            ->assertInertia(fn ($page) => $page->where('signatories.0.name', 'Atty. Ana O\'Cruz')->where('signatories.0.hasSignature', true)->missing('signatories.0.signature')
                ->where('signatories.1.signs', ['Certification', 'Certificate of Appearance'])->where('signatories.1.name', null)->where('signatories.1.hasSignature', false));

        $this->get(route('certificate-signatory.image', 'chief'))->assertNotFound();
        $this->post(route('certificate-signatory.update', 'nobody'), ['name' => 'X', 'title' => 'Y'])->assertNotFound();
    }

    public function test_a_field_office_cannot_see_or_change_it(): void
    {
        $this->actingAs($this->fieldOffice());

        $this->get(route('certificate-signatory.edit'))->assertForbidden();
        $this->get(route('certificate-signatory.image', 'director'))->assertForbidden();
        $this->post(route('certificate-signatory.update', 'director'), ['name' => 'X', 'title' => 'Y'])->assertForbidden();
        $this->assertNull(CertificateSignatory::current(CertificateSigner::Director)['name']);
    }

    public function test_saving_without_a_new_image_keeps_the_old_one(): void
    {
        $hrd = $this->hrdAdmin();
        CertificateSignatory::save(CertificateSigner::Director, 'Ana Cruz', 'Director IV', $this->png(), $hrd);
        $before = CertificateSignatory::current(CertificateSigner::Director)['signature'];

        $this->actingAs($hrd)->post(route('certificate-signatory.update', 'director'), ['name' => 'Ana Cruz', 'title' => 'Director III'])->assertSessionHasNoErrors();

        $this->assertSame('Director III', CertificateSignatory::current(CertificateSigner::Director)['title']);
        $this->assertSame($before, CertificateSignatory::current(CertificateSigner::Director)['signature']);
    }

    /** @return array<string, array{int, int}> */
    public static function unreadable(): array
    {
        return ['interlaced' => [8, 1], '16-bit' => [16, 0]];
    }

    #[DataProvider('unreadable')]
    public function test_a_png_fpdf_cannot_read_is_refused(int $depth, int $interlace): void
    {
        $this->actingAs($this->hrdAdmin())
            ->post(route('certificate-signatory.update', 'director'), ['name' => 'Ana Cruz', 'title' => 'Director IV', 'signature' => $this->png($depth, $interlace)])
            ->assertSessionHasErrors(['signature' => 'This PNG cannot be printed. Save it again as a normal 8-bit PNG without interlacing.']);

        $this->assertNull(CertificateSignatory::current(CertificateSigner::Director)['name']);
    }

    public function test_a_name_the_certificate_font_lacks_is_refused(): void
    {
        $this->actingAs($this->hrdAdmin())
            ->post(route('certificate-signatory.update', 'director'), ['name' => 'Ana Şahin', 'title' => 'Director IV'])
            ->assertSessionHasErrors('name');
    }
}
