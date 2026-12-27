<?php

namespace Tests\Feature;

use App\Enums\AgencyRequestStatus as Status;
use App\Mail\AgencyRequestUpdate;
use App\Models\AgencyRequest;
use App\Models\AgencyRequestFile;
use App\Models\ParticipantProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\CreatesLegacyTables;
use Tests\Concerns\CreatesStaffUsers;
use Tests\TestCase;

/** An agency asks for its own training, and the papers go back and forth until it is paid. */
class AgencyRequestTest extends TestCase
{
    use CreatesLegacyTables;
    use CreatesStaffUsers;
    use RefreshDatabase;

    private string $storage;

    protected function setUp(): void
    {
        parent::setUp();

        $this->storage = sys_get_temp_dir() . '/otrs-agency-' . Str::random(8);
        config(['otrs.secure_storage.root' => $this->storage]);
        $this->createTrainingsTable();
        $this->createParticipantsTable();
        $this->createSystemSettingsTable();
        $this->createAuditLogTable();
        Mail::fake();
        $this->withoutDefer();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->storage);

        parent::tearDown();
    }

    private function pdf(string $name = 'letter.pdf'): UploadedFile
    {
        // A real file: a fake one stays open, and Windows cannot delete an open file.
        $path = (string) tempnam(sys_get_temp_dir(), 'otrs');
        file_put_contents($path, "%PDF-1.4\n%%EOF");

        return new UploadedFile($path, $name, 'application/pdf', null, true);
    }

    private function asAgency(string $email = 'juan@example.ph'): static
    {
        auth()->logout();
        ParticipantProfile::query()->firstWhere('email', $email)
            ?? ParticipantProfile::forceCreate(['email' => $email, 'password' => Hash::make('a-long-password-1'), 'data' => ['fname' => 'JUAN', 'lname' => 'SANTOS', 'agency_name' => 'Sample Agency']]);

        return $this->withSession(['participant_email' => $email, 'participant_key' => ParticipantProfile::sessionKey($email)]);
    }

    private function asHrd(): static
    {
        return $this->actingAs($this->hrdAdmin(['username' => 'hrd.one']));
    }

    /** @param  array<string, mixed>  $data */
    private function ask(array $data = []): TestResponse
    {
        $day = now('Asia/Manila')->addMonth()->toDateString();

        return $this->asAgency()->post(route('my-trainings.agency-requests.store'), $data + [
            'agency' => 'Sample Agency', 'title' => 'Records Management Course', 'start_date' => $day, 'end_date' => $day, 'venue' => 'Sample Hall', 'people' => '30', 'letter' => $this->pdf(),
        ]);
    }

    /** @param  array<string, mixed>  $data */
    private function hrd(string $step, AgencyRequest $request, array $data = []): TestResponse
    {
        return $this->asHrd()->post(route("agency-requests.{$step}", $request), $data);
    }

    /** @param  array<string, mixed>  $data */
    private function agency(string $step, AgencyRequest $request, array $data = []): TestResponse
    {
        return $this->asAgency()->post(route("my-trainings.agency-requests.{$step}", $request), $data);
    }

    private function asked(Status $upTo = Status::Pending): AgencyRequest
    {
        $this->ask()->assertSessionHasNoErrors();
        $request = AgencyRequest::query()->latest('id')->firstOrFail();

        if ($upTo !== Status::Pending) {
            $this->hrd('handle', $request, ['name' => 'Ana Cruz'])->assertSessionHasNoErrors();
        }
        if (in_array($upTo, [Status::Requirements, Status::Confirmed], true)) {
            $this->hrd('requirements', $request, ['requirements' => 'Sign the form.', 'response' => $this->pdf('response.pdf'), 'form' => $this->pdf('form.pdf')])->assertSessionHasNoErrors();
        }
        if ($upTo === Status::Confirmed) {
            $this->agency('confirm', $request, ['confirmed_start' => '2027-02-01', 'confirmed_end' => '2027-02-02', 'confirmed_venue' => 'Other Hall', 'signed_form' => $this->pdf('signed.pdf')])->assertSessionHasNoErrors();
        }

        $this->assertSame($upTo, $request->refresh()->status);

        return $request;
    }

    private function waiting(): int
    {
        $count = 0;
        $this->asHrd()->get(route('agency-requests.index'))->assertInertia(function ($page) use (&$count): void {
            $count = $page->toArray()['props']['agencyRequestsWaiting'];
            $page->has('requests.data', $count);
        });

        return $count;
    }

    public function test_a_request_goes_from_the_letter_to_completed(): void
    {
        $request = $this->asked(Status::Confirmed);
        $this->assertNotSame($request->start_date->toDateString(), $request->confirmed_start?->toDateString());
        // Confirmed: HRD still has to add the training, then it waits for the agency.
        $this->assertSame(1, $this->waiting());
        $this->hrd('training-added', $request)->assertSessionHasNoErrors();
        $this->assertSame(0, $this->waiting());
        $this->get(route('agency-requests.index', ['show' => 'agency']))->assertInertia(fn ($page) => $page->has('requests.data', 1));

        $this->hrd('complete', $request)->assertSessionHasErrors('status');
        $this->agency('document', $request, ['kind' => 'duties', 'document' => $this->pdf()])->assertSessionHasNoErrors();
        $this->agency('document', $request, ['kind' => 'payment', 'document' => $this->pdf()])->assertSessionHasErrors('amount');
        $this->agency('document', $request, ['kind' => 'payment', 'amount' => '45000.50', 'document' => $this->pdf()])->assertSessionHasNoErrors();
        // The optional one does not finish the set.
        $this->agency('document', $request, ['kind' => 'people', 'document' => $this->pdf()])->assertSessionHasNoErrors();
        $this->assertNull($request->refresh()->documents_complete_at);
        $this->agency('document', $request, ['kind' => 'attendance', 'document' => $this->pdf()])->assertSessionHasNoErrors();
        $this->assertNotNull($request->refresh()->documents_complete_at);
        $this->assertSame(1, $this->waiting());

        $this->hrd('complete', $request)->assertSessionHasNoErrors();
        $request->refresh();
        $this->assertSame([Status::Completed, '45000.50', 'Ana Cruz'], [$request->status, $request->payment_amount, $request->handled_by]);
        $this->assertSame(8, $request->files()->count());
        $this->assertCount(8, File::allFiles($this->storage));
        // Taken, requirements, completed.
        Mail::assertSent(AgencyRequestUpdate::class, 3);
        Mail::assertSent(AgencyRequestUpdate::class, fn (AgencyRequestUpdate $mail): bool => $mail->hasTo('juan@example.ph') && str_contains($mail->render(), 'Sign the form.'));
    }

    public function test_the_form_needs_everything_but_the_number_of_people(): void
    {
        $yesterday = now('Asia/Manila')->subDay()->toDateString();

        foreach (['agency' => [''], 'title' => [''], 'venue' => [''], 'start_date' => ['', 'soon', $yesterday], 'end_date' => ['', $yesterday], 'people' => ['0', 'many'], 'letter' => [null, UploadedFile::fake()->create('a.exe', 5), UploadedFile::fake()->create('a.pdf', 10300, 'application/pdf')]] as $field => $values) {
            foreach ($values as $value) {
                $this->ask([$field => $value])->assertSessionHasErrors($field);
            }
        }
        $this->assertSame(0, AgencyRequest::query()->count());
        $this->ask(['people' => ''])->assertSessionHasNoErrors();
    }

    public function test_each_step_is_only_possible_in_its_turn_and_leaves_no_file_behind(): void
    {
        $request = $this->asked();
        $papers = ['requirements' => 'Sign the form.', 'response' => $this->pdf()];

        $this->hrd('requirements', $request, $papers)->assertSessionHasErrors('status');
        $this->agency('confirm', $request, ['confirmed_start' => '2027-02-01', 'confirmed_end' => '2027-02-02', 'confirmed_venue' => 'Hall', 'signed_form' => $this->pdf()])->assertSessionHasErrors('status');
        $this->agency('document', $request, ['kind' => 'duties', 'document' => $this->pdf()])->assertSessionHasErrors('status');
        $this->hrd('training-added', $request)->assertSessionHasErrors('status');
        // A paper that is not the agency's to send.
        $this->agency('document', $request, ['kind' => 'response', 'document' => $this->pdf()])->assertSessionHasErrors('kind');

        $this->assertSame(1, AgencyRequestFile::query()->count());
        $this->assertCount(1, File::allFiles($this->storage));
    }

    public function test_the_handler_can_change_and_the_regional_director_is_told_once(): void
    {
        $request = $this->asked(Status::Requirements);
        $this->hrd('handle', $request, ['name' => ''])->assertSessionHasErrors('name');
        $this->hrd('handle', $request, ['name' => 'Ben Reyes'])->assertSessionHasNoErrors();
        $this->assertSame([Status::Requirements, 'Ben Reyes'], [$request->refresh()->status, $request->handled_by]);

        $this->hrd('ord-told', $request)->assertSessionHasNoErrors();
        $this->hrd('ord-told', $request)->assertSessionHasErrors('status');
    }

    public function test_the_agency_can_cancel_until_it_confirms_and_hrd_can_decline_until_the_end(): void
    {
        $first = $this->asked(Status::Requirements);
        $this->agency('cancel', $first)->assertSessionHasErrors('reason');
        $this->agency('cancel', $first, ['reason' => 'No budget.'])->assertSessionHasNoErrors();
        $this->assertSame(Status::Cancelled, $first->refresh()->status);

        $second = $this->asked(Status::Confirmed);
        $this->agency('cancel', $second, ['reason' => 'No budget.'])->assertSessionHasErrors('status');
        $this->hrd('decline', $second)->assertSessionHasErrors('reason');
        $this->hrd('decline', $second, ['reason' => 'No speaker.'])->assertSessionHasNoErrors();
        $this->hrd('decline', $second, ['reason' => 'Again.'])->assertSessionHasErrors('status');
        $this->assertSame([Status::Declined, 'No speaker.'], [$second->refresh()->status, $second->reason]);
    }

    public function test_only_the_account_that_asked_and_hrd_can_see_a_request(): void
    {
        $request = $this->asked(Status::Requirements);
        $file = $request->files()->firstOrFail();

        $this->asAgency()->get(route('my-trainings.agency-requests.index'))->assertInertia(fn ($page) => $page
            ->has('requests', 1)->where('requests.0.handledBy', 'Ana Cruz')->missing('requests.0.ordTold')->missing('requests.0.email'));
        $this->get(route('my-trainings.agency-requests.file', $file))->assertOk();
        $this->asHrd()->get(route('agency-requests.file', $file))->assertOk()->assertHeader('Content-Type', 'application/pdf');

        $this->asAgency('ana@example.ph')->get(route('my-trainings.agency-requests.index'))->assertInertia(fn ($page) => $page->has('requests', 0));
        $this->get(route('my-trainings.agency-requests.file', $file))->assertNotFound();
        $this->post(route('my-trainings.agency-requests.cancel', $request), ['reason' => 'x'])->assertNotFound();

        $this->flushSession();
        $this->get(route('my-trainings.agency-requests.index'))->assertRedirect(route('my-trainings.index'));
        $this->get(route('my-trainings.agency-requests.file', $file))->assertNotFound();
        $this->get(route('agency-requests.file', $file))->assertRedirect(route('login'));

        $this->actingAs($this->fieldOffice('DOH'));
        $this->get(route('agency-requests.index'))->assertForbidden();
        $this->get(route('agency-requests.file', $file))->assertForbidden();
        $this->post(route('agency-requests.decline', $request), ['reason' => 'x'])->assertForbidden();
        $this->get(route('dashboard'))->assertInertia(fn ($page) => $page->where('agencyRequestsWaiting', 0));
    }
}
