<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\CreatesLegacyTables;
use Tests\Concerns\CreatesStaffUsers;
use Tests\TestCase;

class HelpPageTest extends TestCase
{
    use CreatesLegacyTables;
    use CreatesStaffUsers;
    use RefreshDatabase;

    public function test_hrd_and_field_offices_can_open_it_and_the_page_knows_which_one_is_reading(): void
    {
        foreach ([[$this->hrdAdmin(), true], [$this->fieldOffice(), false]] as [$staff, $isHrd]) {
            $this->actingAs($staff)->get(route('help'))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Help')
                ->where('auth.isHrdAdmin', $isHrd));
        }
    }

    public function test_a_visitor_is_sent_to_log_in(): void
    {
        $this->get(route('help'))->assertRedirect(route('login'));
    }
}
