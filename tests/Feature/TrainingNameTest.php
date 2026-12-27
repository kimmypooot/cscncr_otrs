<?php

namespace Tests\Feature;

use App\Models\TrainingName;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesLegacyTables;
use Tests\Concerns\CreatesStaffUsers;
use Tests\TestCase;

class TrainingNameTest extends TestCase
{
    use CreatesLegacyTables;
    use CreatesStaffUsers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createTrainingNamesTable();
        $this->createAuditLogTable();
    }

    public function test_hrd_adds_edits_and_deletes_a_name_and_each_is_audited(): void
    {
        $this->actingAs($this->hrdAdmin());

        $this->post('/admin/training-names', ['name' => '  Records Course  '])->assertSessionHasNoErrors();
        $entry = TrainingName::query()->sole();
        $this->assertSame('Records Course', $entry->name);

        $this->post('/admin/training-names', ['name' => 'Records Course'])->assertSessionHasErrors('name');
        $this->post('/admin/training-names', ['name' => ''])->assertSessionHasErrors('name');

        $this->put('/admin/training-names/' . $entry->id, ['name' => 'Records Course II'])->assertSessionHasNoErrors();
        $this->assertSame('Records Course II', $entry->refresh()->name);

        $this->delete('/admin/training-names/' . $entry->id);
        $this->assertSame(0, TrainingName::query()->count());

        $this->assertSame(
            ['TRAINING_NAME_ADDED', 'TRAINING_NAME_UPDATED', 'TRAINING_NAME_DELETED'],
            DB::table('audit_log')->orderBy('id')->pluck('action')->all(),
        );
    }

    public function test_a_field_office_cannot_change_the_list(): void
    {
        $this->actingAs($this->fieldOffice())->post('/admin/training-names', ['name' => 'X'])->assertForbidden();
        $this->assertSame(0, TrainingName::query()->count());
    }
}
