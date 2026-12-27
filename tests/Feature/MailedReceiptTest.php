<?php

namespace Tests\Feature;

use App\Enums\MailedReceiptStatus;
use App\Mail\ParticipantUpdate;
use App\Models\MailedReceipt;
use App\Models\Participant;
use App\Models\ParticipantProfile;
use App\Services\SecureStorage;
use App\Support\CourierSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\CreatesLegacyTables;
use Tests\Concerns\CreatesStaffUsers;
use Tests\Concerns\MakesRegistrations;
use Tests\TestCase;

/** Who can have a receipt mailed, and how HRD walks it to delivery. */
class MailedReceiptTest extends TestCase
{
    use CreatesLegacyTables;
    use CreatesStaffUsers;
    use MakesRegistrations;
    use RefreshDatabase;

    private const SETTINGS = ['gcash_number' => '0917 123 4567', 'account_name' => 'A Cashier', 'courier_fee' => '150', 'instructions' => ''];

    private Participant $person;

    private string $storage;

    protected function setUp(): void
    {
        parent::setUp();

        $this->storage = sys_get_temp_dir() . '/otrs-mailed-' . Str::random(8);
        config(['otrs.secure_storage.root' => $this->storage]);
        $this->createTrainingsTable();
        $this->createParticipantsTable();
        $this->createExclusiveRegistrationsTable();
        $this->createSystemSettingsTable();
        $this->createAuditLogTable();
        Mail::fake();
        $this->withoutDefer();

        $this->person = $this->register($this->training(), ['orno' => '123456', 'email' => 'juan@example.ph']);
        $this->asHrd();
        $this->put(route('site-maintenance.courier'), ['enabled' => true])->assertSessionHasNoErrors();
        $this->open();
    }

    public function test_turned_off_in_site_settings_nobody_can_ask(): void
    {
        $this->assertNotNull(CourierSettings::open());

        $this->asHrd();
        $this->put(route('site-maintenance.courier'), ['enabled' => false])->assertSessionHasNoErrors();
        $this->get(route('mailed-receipts.index'))->assertInertia(fn ($page) => $page->where('courierShown', false)->where('enabled', false));

        $this->assertNull(CourierSettings::open());
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->storage);

        parent::tearDown();
    }

    /** @param  array<string, string>  $settings */
    private function open(array $settings = []): TestResponse
    {
        $this->asHrd();
        $response = $this->post(route('mailed-receipts.settings'), $settings + self::SETTINGS);
        auth()->logout();

        return $response;
    }

    private function asHrd(): void
    {
        $this->actingAs($this->hrdAdmin(['username' => 'hrd.one']));
    }

    private function asParticipant(): static
    {
        ParticipantProfile::query()->firstWhere('email', 'juan@example.ph')
            ?? ParticipantProfile::forceCreate(['email' => 'juan@example.ph', 'password' => Hash::make('a-long-password-1'), 'data' => ['fname' => 'JUAN']]);

        return $this->withSession(['participant_email' => 'juan@example.ph', 'participant_key' => ParticipantProfile::sessionKey('juan@example.ph')]);
    }

    /** @param  array<string, mixed>  $data */
    private function ask(array $data = [], ?Participant $for = null): TestResponse
    {
        return $this->asParticipant()->post(route('my-trainings.mailed-receipt.store', $for ?? $this->person), $data + [
            'address' => '1 Example Street, Quezon City', 'mobile' => '09171234567', 'proof_file' => UploadedFile::fake()->create('gcash.pdf', 20, 'application/pdf'),
        ]);
    }

    /** @param  array<string, mixed>  $data */
    private function advance(MailedReceipt $receipt, array $data = []): TestResponse
    {
        return $this->post(route('mailed-receipts.advance', $receipt), $data + ['from' => $receipt->refresh()->status->value]);
    }

    public function test_a_paid_participant_can_ask_once(): void
    {
        $this->ask()->assertSessionHasNoErrors();
        $this->ask()->assertSessionHasErrors('address');

        $receipt = MailedReceipt::query()->sole();
        $this->assertSame([MailedReceiptStatus::Checking, '150.00'], [$receipt->status, $receipt->courier_fee]);
        $this->assertNotNull(SecureStorage::resolveOutputPath($receipt->proof_file));
        // The refused second one left nothing behind.
        $this->assertCount(1, File::allFiles($this->storage));
        $this->assertStringNotContainsString('Example Street', (string) json_encode(DB::table('audit_log')->get()));
        $this->get(route('my-trainings.index'))->assertInertia(fn ($page) => $page
            ->where('courier.gcash_number', '0917 123 4567')
            ->where('registrations.0.canMailReceipt', false)
            ->where('registrations.0.mailedReceipt.canCancel', true)
            ->missing('registrations.0.mailedReceipt.history.0.by'));
    }

    public function test_nobody_else_can_ask(): void
    {
        $training = $this->training(['name' => 'Another Course']);
        $mine = ['email' => 'juan@example.ph', 'orno' => '123'];

        foreach ([['status' => Participant::STATUS_CANCELLED], ['status' => Participant::STATUS_PENDING], ['orno' => ' ']] as $row) {
            $this->ask([], $this->register($training, $row + $mine))->assertSessionHasErrors('address');
        }
        $this->ask([], $this->register($training, ['orno' => '9']))->assertNotFound();
        $this->assertSame(0, MailedReceipt::query()->count());
    }

    public function test_the_form_needs_an_address_a_mobile_number_and_a_proof(): void
    {
        $bad = [
            'address'    => ['', str_repeat('a', 501)],
            'mobile'     => ['', '12345', 'my phone', '091712345678'],
            'proof_file' => [null, UploadedFile::fake()->create('a.exe', 5), UploadedFile::fake()->create('a.pdf', 4000, 'application/pdf')],
        ];

        foreach ($bad as $field => $values) {
            foreach ($values as $value) {
                $this->ask([$field => $value])->assertSessionHasErrors($field);
            }
        }
        $this->assertSame(0, MailedReceipt::query()->count());
    }

    public function test_it_is_closed_until_hrd_says_where_to_pay(): void
    {
        foreach (['gcash_number' => '123', 'account_name' => '', 'courier_fee' => 'free'] as $field => $value) {
            $this->open([$field => $value])->assertSessionHasErrors($field);
        }
        $this->open(['gcash_number' => '', 'account_name' => '', 'courier_fee' => ''])->assertSessionHasNoErrors();

        $this->ask()->assertSessionHasErrors('address');
        $this->get(route('my-trainings.index'))->assertInertia(fn ($page) => $page->where('courier', null));
    }

    public function test_it_moves_one_step_at_a_time_and_each_step_is_emailed(): void
    {
        $this->ask();
        // A new fee does not change a request already made.
        $this->open(['courier_fee' => '200']);
        $receipt = MailedReceipt::query()->sole();
        $this->asHrd();

        // Too early for these; they are not kept.
        $this->advance($receipt, ['courier' => 'Early', 'tracking_number' => 'E1'])->assertSessionHasNoErrors();
        // An old page, still showing the first step.
        $this->advance($receipt, ['from' => 'checking'])->assertSessionHasErrors('status');
        $this->advance($receipt)->assertSessionHasNoErrors();
        $this->advance($receipt)->assertSessionHasNoErrors();
        $this->assertNull($receipt->refresh()->courier);
        $this->advance($receipt)->assertSessionHasErrors(['courier', 'tracking_number']);
        $this->advance($receipt, ['courier' => 'Example Express', 'tracking_number' => 'EX-42'])->assertSessionHasNoErrors();
        $this->advance($receipt)->assertSessionHasNoErrors();
        $this->advance($receipt)->assertSessionHasErrors('status');
        $this->post(route('mailed-receipts.decline', $receipt), ['from' => 'delivered', 'remark' => 'No'])->assertSessionHasErrors('status');

        $receipt->refresh();
        $this->assertSame([MailedReceiptStatus::Delivered, 'Example Express', 'EX-42', '150.00'], [$receipt->status, $receipt->courier, $receipt->tracking_number, $receipt->courier_fee]);
        $this->assertSame([null, 'hrd.one', 'hrd.one', 'hrd.one', 'hrd.one', 'hrd.one'], $receipt->steps->pluck('made_by')->all());
        Mail::assertSent(ParticipantUpdate::class, 5);
        Mail::assertSent(ParticipantUpdate::class, fn (ParticipantUpdate $mail): bool => str_contains($mail->render(), 'Tracking number: EX-42') && ! str_contains($mail->render(), 'Example Street'));

        auth()->logout();
        $this->ask()->assertSessionHasErrors('address');
    }

    public function test_the_participant_can_cancel_only_before_the_fee_is_confirmed(): void
    {
        $this->ask();
        $this->post(route('my-trainings.mailed-receipt.cancel', $this->person))->assertSessionHasNoErrors();
        $this->assertSame(MailedReceiptStatus::Cancelled, MailedReceipt::query()->sole()->status);

        // Asking again is a new request, and that one is what a second cancel reaches.
        $this->ask()->assertSessionHasNoErrors();
        $second = MailedReceipt::query()->latest('id')->firstOrFail();
        $this->asHrd();
        $this->advance($second);
        auth()->logout();
        $this->asParticipant()->post(route('my-trainings.mailed-receipt.cancel', $this->person))->assertSessionHasErrors('status');
        $this->assertSame(MailedReceiptStatus::Verified, $second->refresh()->status);

        $other = $this->register($this->training(['name' => 'Another Course']), ['orno' => '9']);
        $this->post(route('my-trainings.mailed-receipt.cancel', $other))->assertNotFound();
    }

    public function test_declining_needs_a_reason_and_the_participant_can_ask_again(): void
    {
        $this->ask();
        $receipt = MailedReceipt::query()->sole();
        $this->asHrd();

        $this->post(route('mailed-receipts.decline', $receipt), ['from' => 'checking'])->assertSessionHasErrors('remark');
        $this->post(route('mailed-receipts.decline', $receipt), ['from' => 'checking', 'remark' => 'No payment arrived.'])->assertSessionHasNoErrors();
        $this->assertSame(MailedReceiptStatus::Declined, $receipt->refresh()->status);

        auth()->logout();
        $this->ask()->assertSessionHasNoErrors();
        $this->assertSame(2, MailedReceipt::query()->count());
    }

    public function test_only_hrd_sees_the_list_the_proof_and_the_count(): void
    {
        $this->ask();
        $receipt = MailedReceipt::query()->sole();
        $this->asHrd();
        $this->get(route('mailed-receipts.index'))->assertInertia(fn ($page) => $page
            ->where('mailedReceiptsWaiting', 1)
            ->where('taking', true)
            ->where('receipts.data.0.address', '1 Example Street, Quezon City')
            ->where('receipts.data.0.hasProof', true)
            ->where('receipts.data.0.next', 'Payment Verified'));
        $this->get(route('mailed-receipts.index', ['show' => 'closed']))->assertInertia(fn ($page) => $page->has('receipts.data', 0));
        $this->get(route('mailed-receipts.proof', $receipt))->assertOk()->assertHeader('Content-Type', 'application/pdf');

        $this->actingAs($this->fieldOffice('DOH'));
        $this->get(route('mailed-receipts.index'))->assertForbidden();
        $this->get(route('mailed-receipts.proof', $receipt))->assertForbidden();
        $this->post(route('mailed-receipts.settings'), self::SETTINGS)->assertForbidden();
        $this->advance($receipt)->assertForbidden();
        $this->post(route('mailed-receipts.decline', $receipt), ['from' => 'checking', 'remark' => 'x'])->assertForbidden();
        $this->get(route('dashboard'))->assertInertia(fn ($page) => $page->where('mailedReceiptsWaiting', 0));
    }
}
