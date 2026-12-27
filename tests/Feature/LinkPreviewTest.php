<?php

namespace Tests\Feature;

use App\Models\Training;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\CreatesLegacyTables;
use Tests\Concerns\MakesRegistrations;
use Tests\TestCase;

/** What Facebook and Messenger read. They do not run JavaScript, so it must be in the HTML itself. */
class LinkPreviewTest extends TestCase
{
    use CreatesLegacyTables, MakesRegistrations, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createTrainingsTable();
        $this->createParticipantsTable();
        $this->createSystemSettingsTable();
    }

    /** @return array<string,string> */
    private function tags(string $url): array
    {
        $html = (string) $this->get($url)->assertOk()->getContent();
        preg_match_all('/<meta (?:property|name)="([^"]+)" content="([^"]*)">/', $html, $found);

        return array_map(fn (string $value): string => html_entity_decode($value, ENT_QUOTES), array_combine($found[1], $found[2]));
    }

    public function test_a_shared_training_shows_its_name_dates_and_picture(): void
    {
        $training = $this->training([
            'name'        => 'Ethics "101" <b>& Values</b>',
            'start_date'  => '2027-01-30',
            'end_date'    => '2027-02-01',
            'link'        => 'https://zoom.us/j/secret',
            'description' => "First line.\n\nSecond line. " . str_repeat('More words. ', 60),
        ]);

        $tags = $this->tags(route('trainings.show', $training->id));

        $this->assertSame('Ethics "101" <b>& Values</b>', $tags['og:title']);
        $this->assertStringStartsWith('January 30, 2027 - February 01, 2027. Face to Face, CSC NCR.', $tags['og:description']);
        $this->assertStringContainsString('First line. Second line.', $tags['og:description']);
        $this->assertLessThanOrEqual(303, mb_strlen($tags['og:description']));
        $this->assertSame(route('trainings.show', $training->id), $tags['og:url']);
        $this->assertStringStartsWith('http', $tags['og:image']);
        $this->assertFileExists(public_path('assets/share-preview.png'));
        $this->assertSame([1200, 630], array_slice((array) getimagesize(public_path('assets/share-preview.png')), 0, 2));

        $html = (string) $this->get(route('trainings.show', $training->id))->getContent();
        $this->assertStringNotContainsString('<b>& Values</b>', $html);
        $this->assertStringNotContainsString('zoom.us', $html);
    }

    public function test_the_address_opens_the_details_of_that_training(): void
    {
        $this->training();
        $shared = $this->training(['name' => 'Second Course']);

        $this->get(route('trainings.show', $shared->id))->assertInertia(fn (AssertableInertia $page) => $page
            ->component('public/Trainings')->has('register', 2)->where('opened', $shared->id));
        $this->get(route('trainings.index'))->assertInertia(fn (AssertableInertia $page) => $page->where('opened', null));
    }

    public function test_an_unpublished_training_is_not_found_and_not_named(): void
    {
        $hidden = $this->training(['name' => 'Not Yet Announced', 'status' => Training::STATUS_UNPUBLISHED]);

        $this->get(route('trainings.show', $hidden->id))->assertNotFound()->assertDontSee('Not Yet Announced');
        $this->get('/trainings/999999')->assertNotFound();
    }

    public function test_other_pages_show_the_site_itself(): void
    {
        foreach ([route('home'), route('trainings.index'), route('public.help')] as $url) {
            $tags = $this->tags($url);
            $this->assertSame('CSC NCR Online Training Registration System', $tags['og:title']);
            $this->assertNotSame('', $tags['og:description']);
            $this->assertArrayNotHasKey('og:url', $tags);
        }
    }
}
