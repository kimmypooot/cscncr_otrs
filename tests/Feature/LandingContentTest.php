<?php

namespace Tests\Feature;

use App\Support\LandingContent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesLegacyTables;
use Tests\Concerns\CreatesStaffUsers;
use Tests\TestCase;

/** The page HRD changes the landing page's words and photos on. */
class LandingContentTest extends TestCase
{
    use CreatesLegacyTables;
    use CreatesStaffUsers;
    use RefreshDatabase;

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    private string $photos;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createTrainingsTable();
        $this->createSystemSettingsTable();
        $this->createAuditLogTable();
        // Never the real public folder.
        $this->photos = storage_path('framework/testing/site-photos-' . getmypid());
        config(['otrs.landing_photos' => $this->photos]);
        $this->actingAs($this->hrdAdmin());
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->photos);
        parent::tearDown();
    }

    private function photo(string $name = 'photo.png'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, (string) base64_decode(self::PNG));
    }

    /** @param  array<string, mixed>  $changes */
    private function saveHero(array $changes = [])
    {
        return $this->post(route('landing-page.update', 'hero'), [
            'welcome' => 'Hello', 'title' => 'OTRS', 'text' => 'Some text',
            'src' => LandingContent::current()['hero']['photo'], ...$changes,
        ]);
    }

    /** @param  list<array<string, mixed>>  $photos */
    private function saveAnnouncements(array $photos)
    {
        return $this->post(route('landing-page.update', 'announcements'), ['heading' => 'News', 'text' => 'Text', 'photos' => $photos]);
    }

    public function test_the_landing_page_shows_the_original_until_it_is_changed(): void
    {
        $this->get(route('home'))->assertOk()->assertInertia(fn ($page) => $page
            ->where('content.hero.welcome', 'Welcome to CSC NCR')
            ->has('content.steps.items', 4)
            ->has('content.announcements.photos', 2));

        $this->saveHero()->assertSessionHasNoErrors();

        $this->get(route('home'))->assertInertia(fn ($page) => $page
            ->where('content.hero.welcome', 'Hello')
            ->where('content.about.heading', 'About CSC NCR'));
        $this->assertSame(1, DB::table('audit_log')->where('action', 'LANDING_PAGE_CHANGED')->count());
    }

    public function test_every_section_accepts_what_it_shows_now(): void
    {
        foreach (LandingContent::current() as $section => $content) {
            if (isset($content['photo'])) {
                $content['src'] = $content['photo'];
                unset($content['photo']);
            }

            $before = LandingContent::current();
            $this->post(route('landing-page.update', $section), $content)->assertSessionHasNoErrors();
            $this->assertEquals($before, LandingContent::current(), $section);
        }

        $this->assertSame(LandingContent::SECTIONS, LandingContent::changed());
    }

    public function test_a_replaced_photo_is_shown_and_the_one_before_it_is_deleted(): void
    {
        $this->saveHero(['file' => $this->photo()])->assertSessionHasNoErrors();
        $first = LandingContent::current()['hero']['photo'];
        $this->assertMatchesRegularExpression('#^/site-photos/[a-z0-9]{24}\.png$#', $first);
        $this->assertFileExists($this->photos . '/' . basename($first));

        $this->saveHero(['file' => $this->photo()])->assertSessionHasNoErrors();

        $this->assertNotSame($first, LandingContent::current()['hero']['photo']);
        $this->assertCount(1, File::files($this->photos));
    }

    public function test_pictures_are_added_moved_and_removed(): void
    {
        [$one, $two] = LandingContent::current()['announcements']['photos'];

        $this->saveAnnouncements([$two, ['file' => $this->photo(), 'alt' => 'New'], $one])->assertSessionHasNoErrors();
        $photos = LandingContent::current()['announcements']['photos'];
        $this->assertSame([$two['alt'], 'New', $one['alt']], array_column($photos, 'alt'));

        $this->saveAnnouncements([])->assertSessionHasNoErrors();
        $this->assertSame([], LandingContent::current()['announcements']['photos']);
        $this->assertSame([], File::files($this->photos));
    }

    public function test_restoring_brings_back_the_original_and_deletes_the_upload(): void
    {
        $original = LandingContent::current();
        $this->saveHero(['file' => $this->photo()]);

        $this->delete(route('landing-page.restore', 'hero'))->assertRedirect();

        $this->assertSame($original, LandingContent::current());
        $this->assertSame([], LandingContent::changed());
        $this->assertSame([], File::files($this->photos));
    }

    public function test_only_a_real_photo_is_accepted(): void
    {
        $script = UploadedFile::fake()->createWithContent('photo.jpg', '<?php echo 1;');
        $svg = UploadedFile::fake()->createWithContent('photo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script/></svg>');

        $this->saveHero(['file' => $script])->assertSessionHasErrors('file');
        $this->saveHero(['file' => $svg])->assertSessionHasErrors('file');
        $this->saveHero(['src' => 'https://elsewhere.example/photo.jpg'])->assertSessionHasErrors('src');
        $this->saveHero(['src' => ''])->assertSessionHasErrors('src');
        $this->saveAnnouncements([['alt' => 'No photo']])->assertSessionHasErrors('photos.0.src');

        $this->assertSame([], LandingContent::changed());
    }

    public function test_the_stored_name_does_not_come_from_the_uploaded_one(): void
    {
        $this->saveHero(['file' => $this->photo('shell.php.png')])->assertSessionHasNoErrors();

        $this->assertStringNotContainsString('php', (string) pathinfo(LandingContent::current()['hero']['photo'], PATHINFO_EXTENSION));
        $this->assertStringNotContainsString('shell', LandingContent::current()['hero']['photo']);
    }

    /** @return array<string, array{string, bool}> */
    public static function links(): array
    {
        return [
            'a web address'  => ['https://drive.google.com/x?a=1&b=2', true],
            'a page here'    => ['/trainings', true],
            'a script'       => ['javascript:alert(1)', false],
            'another scheme' => ['data:text/html,x', false],
            'a hidden site'  => ['//elsewhere.example', false],
            'only words'     => ['drive.google.com', false],
        ];
    }

    #[DataProvider('links')]
    public function test_a_link_goes_to_a_web_address_or_a_page_here(string $url, bool $accepted): void
    {
        $response = $this->post(route('landing-page.update', 'links'), [
            'heading' => 'Links', 'items' => [['icon' => 'file', 'title' => 'One', 'text' => '', 'url' => $url]],
        ]);

        $accepted ? $response->assertSessionHasNoErrors() : $response->assertSessionHasErrors('items.0.url');
    }

    public function test_a_field_office_can_change_nothing(): void
    {
        $this->actingAs($this->fieldOffice('DOH'));

        $this->saveHero()->assertForbidden();
        $this->delete(route('landing-page.restore', 'hero'))->assertForbidden();
        $this->assertSame([], LandingContent::changed());
    }

    public function test_an_unknown_section_is_not_found(): void
    {
        $this->post('/admin/landing-page/other', [])->assertNotFound();
    }
}
