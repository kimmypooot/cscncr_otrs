<?php

namespace Tests\Feature;

use App\Models\EventPage;
use App\Models\Speaker;
use App\Models\Training;
use App\Models\TrainingSpeaker;
use App\Services\TrainingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\CreatesLegacyTables;
use Tests\Concerns\CreatesStaffUsers;
use Tests\Concerns\MakesRegistrations;
use Tests\TestCase;

/** The public page of a special event, and the tab where HRD writes it. */
class EventPageTest extends TestCase
{
    use CreatesLegacyTables, CreatesStaffUsers, MakesRegistrations, RefreshDatabase;

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    private string $photos;

    private Training $event;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createTrainingsTable();
        $this->createParticipantsTable();
        $this->createExclusiveRegistrationsTable();
        $this->createSystemSettingsTable();
        $this->createAuditLogTable();
        // Never the real public folder.
        $this->photos = storage_path('framework/testing/event-photos-' . getmypid());
        config(['otrs.landing_photos' => $this->photos]);
        $this->event = $this->training(['name' => 'HR Congress', 'special_event' => 'Yes', 'link' => 'https://zoom.us/j/secret']);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->photos);

        parent::tearDown();
    }

    /** @param  array<string,mixed>  $changes */
    private function save(array $changes = [])
    {
        return $this->actingAs($this->hrdAdmin())->post(route('event-page.update', $this->event->id), $changes + [
            'programme'    => [['day' => 1, 'time' => '8:00 AM', 'title' => 'Opening'], ['day' => 3, 'time' => '', 'title' => 'Closing']],
            'show_experts' => '1',
        ]);
    }

    private function poster(string $name = 'poster.png'): UploadedFile
    {
        // Not a fake one: those stay open, and Windows does not delete an open file.
        $path = (string) tempnam(sys_get_temp_dir(), 'poster');
        file_put_contents($path, base64_decode(self::PNG));

        return new UploadedFile($path, $name, 'image/png', test: true);
    }

    private function expert(): void
    {
        $speaker = Speaker::query()->forceCreate(['name' => 'Maria Reyes', 'position' => 'Director', 'organization' => 'DBM', 'created_by' => 'hrd']);
        TrainingSpeaker::query()->create(['training_id' => $this->event->id, 'speaker_id' => $speaker->id, 'topic' => 'Budgets', 'days' => [1]]);
    }

    public function test_a_special_event_has_its_own_page_before_hrd_writes_anything(): void
    {
        $this->expert();

        $this->get(route('trainings.show', $this->event->id))->assertOk()->assertDontSee('zoom.us')->assertDontSee('Maria Reyes')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('public/Event')
                ->where('event.name', 'HR Congress')
                ->where('poster', null)
                ->where('programme', [])
                ->where('experts', []));
    }

    public function test_what_hrd_saves_is_shown_by_day(): void
    {
        $this->expert();
        $this->save(['file' => $this->poster(), 'poster_alt' => 'Congress poster'])->assertSessionHasNoErrors();

        $poster = EventPage::query()->sole()->poster;
        $this->assertFileExists($this->photos . '/' . basename($poster));

        $response = $this->get(route('trainings.show', $this->event->id));
        $response->assertInertia(fn (AssertableInertia $page) => $page
            ->where('poster', ['src' => $poster, 'alt' => 'Congress poster'])
            ->has('programme', 2)
            ->where('programme.0.label', 'Monday, March 2, 2026')
            ->where('programme.0.items', [['time' => '8:00 AM', 'title' => 'Opening']])
            ->where('programme.1.day', 3)
            ->where('experts', [['name' => 'Maria Reyes', 'title' => 'Director, DBM', 'topic' => 'Budgets']]));
        // The poster is also the picture of a shared link.
        $response->assertSee('<meta property="og:image" content="' . url($poster) . '">', false);
        $response->assertSee('<meta property="og:image:alt" content="Congress poster">', false);
        $response->assertDontSee('og:image:width');
    }

    public function test_the_experts_can_be_left_out(): void
    {
        $this->expert();
        $this->save(['show_experts' => '0'])->assertSessionHasNoErrors();

        $this->get(route('trainings.show', $this->event->id))->assertDontSee('Maria Reyes');
    }

    public function test_a_replaced_or_removed_poster_is_really_gone(): void
    {
        $this->save(['file' => $this->poster(), 'poster_alt' => 'One']);
        $first = EventPage::query()->sole()->poster;

        // Kept as it is.
        $this->save(['src' => $first, 'poster_alt' => 'One'])->assertSessionHasNoErrors();
        $this->assertFileExists($this->photos . '/' . basename($first));

        $this->save(['file' => $this->poster(), 'poster_alt' => 'Two']);
        $second = EventPage::query()->sole()->poster;
        $this->assertFileDoesNotExist($this->photos . '/' . basename($first));
        $this->assertFileExists($this->photos . '/' . basename($second));

        $this->save(['src' => ''])->assertSessionHasNoErrors();
        $this->assertNull(EventPage::query()->sole()->poster);
        $this->assertFileDoesNotExist($this->photos . '/' . basename($second));
    }

    public function test_wrong_entries_are_refused(): void
    {
        $script = UploadedFile::fake()->createWithContent('poster.jpg', '<?php echo 1;');

        $this->save(['file' => $script, 'poster_alt' => 'x'])->assertSessionHasErrors('file');
        $this->save(['src' => '/assets/csc-seal.png', 'poster_alt' => 'x'])->assertSessionHasErrors('src');
        $this->save(['file' => $this->poster()])->assertSessionHasErrors('poster_alt');
        // The event has three days.
        $this->save(['programme' => [['day' => 4, 'time' => '', 'title' => 'Late']]])->assertSessionHasErrors('programme.0.day');
        $this->save(['programme' => [['day' => 1, 'time' => '', 'title' => '']]])->assertSessionHasErrors('programme.0.title');

        $this->assertSame(0, EventPage::query()->count());
    }

    public function test_only_hrd_writes_it_and_only_for_a_special_event(): void
    {
        $url = route('event-page.edit', $this->event->id);
        $this->get($url)->assertRedirect(route('login'));
        $this->actingAs($this->fieldOffice('DOH'))->get($url)->assertForbidden();
        $this->post(route('event-page.update', $this->event->id))->assertForbidden();

        $this->actingAs($this->hrdAdmin())->get($url)->assertOk();
        $this->get(route('event-page.edit', $this->training(['name' => 'Ordinary'])->id))->assertNotFound();
    }

    public function test_an_unpublished_event_stays_hidden(): void
    {
        $this->save()->assertSessionHasNoErrors();
        $this->event->forceFill(['status' => Training::STATUS_UNPUBLISHED])->save();

        $this->get(route('trainings.show', $this->event->id))->assertNotFound();
    }

    public function test_a_day_the_event_no_longer_has_is_not_shown(): void
    {
        $this->save()->assertSessionHasNoErrors();
        $this->event->forceFill(['end_date' => '2026-03-02'])->save();

        $this->get(route('trainings.show', $this->event->id))->assertInertia(fn (AssertableInertia $page) => $page->has('programme', 1));
    }

    public function test_deleting_the_training_deletes_its_page_and_poster(): void
    {
        $this->save(['file' => $this->poster(), 'poster_alt' => 'One']);
        $poster = EventPage::query()->sole()->poster;
        $this->event->forceFill(['status' => Training::STATUS_UNPUBLISHED])->save();

        app(TrainingService::class)->delete($this->event, $this->hrdAdmin());

        $this->assertSame(0, EventPage::query()->count());
        $this->assertFileDoesNotExist($this->photos . '/' . basename($poster));
    }
}
