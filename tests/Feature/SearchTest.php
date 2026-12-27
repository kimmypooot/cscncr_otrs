<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesLegacyTables;
use Tests\Concerns\CreatesStaffUsers;
use Tests\Concerns\MakesRegistrations;
use Tests\TestCase;

class SearchTest extends TestCase
{
    use CreatesLegacyTables;
    use CreatesStaffUsers;
    use MakesRegistrations;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createTrainingsTable();
        $this->createParticipantsTable();
        $this->register($this->training(), ['location' => 'DOH']);
        $this->register($this->training(['name' => 'Leadership Series']), ['fname' => 'MARIA', 'lname' => 'CRUZ', 'location' => 'MANILA']);
    }

    public function test_a_person_is_found_by_name_in_either_order(): void
    {
        foreach (['juan santos', 'Santos, Juan'] as $q) {
            $this->actingAs($this->hrdAdmin())->get('/admin/search?q=' . urlencode($q))->assertInertia(fn ($page) => $page
                ->component('Search')
                ->has('participants', 1)
                ->where('participants.0.name', 'SANTOS, JUAN'));
        }
    }

    public function test_a_field_office_finds_only_its_own_people_but_any_training(): void
    {
        $doh = $this->fieldOffice('DOH');

        $this->actingAs($doh)->get('/admin/search?q=cruz')->assertInertia(fn ($page) => $page->has('participants', 0));
        $this->actingAs($doh)->get('/admin/search?q=leadership')->assertInertia(fn ($page) => $page->has('trainings', 1));
    }

    public function test_a_curly_quote_is_made_plain_and_an_emoji_finds_nothing(): void
    {
        $this->register($this->training(), ['lname' => "O'BRIEN"]);
        $this->actingAs($this->hrdAdmin());

        $this->get('/admin/search?q=' . urlencode('O’Brien'))->assertInertia(fn ($page) => $page->has('participants', 1));
        $this->get('/admin/search?q=' . urlencode('santos 😀'))->assertInertia(fn ($page) => $page->where('tooShort', false)->has('participants', 0));
    }

    public function test_one_letter_returns_nothing_and_a_visitor_must_sign_in(): void
    {
        $this->get('/admin/search?q=santos')->assertRedirect('/login');
        $this->actingAs($this->hrdAdmin())->get('/admin/search?q=a')->assertInertia(fn ($page) => $page
            ->where('tooShort', true)->has('participants', 0)->has('trainings', 0));
    }
}
