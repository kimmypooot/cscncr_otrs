<?php

namespace Tests\Feature;

use App\Enums\RefundStatus;
use App\Mail\ParticipantUpdate;
use App\Models\Participant;
use App\Models\ParticipantProfile;
use App\Models\RefundRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\CreatesLegacyTables;
use Tests\Concerns\CreatesStaffUsers;
use Tests\Concerns\MakesRegistrations;
use Tests\TestCase;

/** Who can ask for a fee back, and how HRD walks it to payment. */
class RefundTest extends TestCase
{
    use CreatesLegacyTables;
    use CreatesStaffUsers;
    use MakesRegistrations;
    use RefreshDatabase;

    private const ASK = [
        'amount' => '2000', 'reason' => 'I was on duty.', 'account_name' => 'Juan Santos', 'bank_name' => 'Example Bank', 'account_number' => '1234-5678-90',
    ];

    private Participant $person;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createTrainingsTable();
        $this->createParticipantsTable();
        $this->createExclusiveRegistrationsTable();
        $this->createSystemSettingsTable();
        $this->createAuditLogTable();
        Mail::fake();
        $this->withoutDefer();

        $this->person = $this->register($this->training(), ['status' => Participant::STATUS_CANCELLED, 'orno' => '123456', 'email' => 'juan@example.ph']);
    }

    /** @param  array<string, mixed>  $data */
    private function ask(array $data = [], ?Participant $for = null): TestResponse
    {
        ParticipantProfile::query()->firstWhere('email', 'juan@example.ph')
            ?? ParticipantProfile::forceCreate(['email' => 'juan@example.ph', 'password' => Hash::make('a-long-password-1'), 'data' => ['fname' => 'JUAN']]);

        return $this->withSession(['participant_email' => 'juan@example.ph', 'participant_key' => ParticipantProfile::sessionKey('juan@example.ph')])
            ->post(route('my-trainings.refund', $for ?? $this->person), $data + self::ASK);
    }

    private function asHrd(): void
    {
        $this->actingAs($this->hrdAdmin(['username' => 'hrd.one']));
    }

    /** @param  array<string, mixed>  $data */
    private function advance(RefundRequest $refund, array $data = []): TestResponse
    {
        return $this->post(route('refunds.advance', $refund), $data + ['from' => $refund->refresh()->status->value]);
    }

    public function test_a_cancelled_and_paid_participant_can_ask_once(): void
    {
        $this->ask()->assertSessionHasNoErrors();
        $this->ask()->assertSessionHasErrors('reason');

        $refund = RefundRequest::query()->sole();
        $this->assertSame(RefundStatus::Review, $refund->status);
        $this->get(route('my-trainings.index'))->assertInertia(fn ($page) => $page
            ->where('registrations.0.canRefund', false)
            ->where('registrations.0.refund.label', 'For Review')
            ->missing('registrations.0.refund.history.0.by'))
            ->assertDontSee('1234-5678-90');
    }

    public function test_the_account_number_is_encrypted_and_kept_out_of_the_log(): void
    {
        $this->ask();

        $this->assertSame('1234-5678-90', RefundRequest::query()->sole()->account_number);
        $this->assertStringNotContainsString('5678', (string) DB::table('refund_requests')->value('account_number'));
        $this->assertStringNotContainsString('5678', (string) json_encode(DB::table('audit_log')->get()));
    }

    public function test_nobody_else_can_ask(): void
    {
        $training = $this->training(['name' => 'Another Course']);
        $mine = ['email' => 'juan@example.ph', 'orno' => '123'];

        foreach ([['status' => Participant::STATUS_PAID], ['status' => Participant::STATUS_CANCELLED, 'orno' => ' ']] as $row) {
            $this->ask([], $this->register($training, $row + $mine))->assertSessionHasErrors('reason');
        }
        $this->ask([], $this->register($training, ['status' => Participant::STATUS_CANCELLED, 'orno' => '9']))->assertNotFound();
        $this->assertSame(0, RefundRequest::query()->count());
    }

    public function test_the_form_needs_a_real_amount_and_account(): void
    {
        foreach (['amount' => ['', '0', '-5', '12.345', 'abc'], 'account_number' => ['', '12', 'my savings'], 'bank_name' => [''], 'account_name' => [''], 'reason' => ['']] as $field => $values) {
            foreach ($values as $value) {
                $this->ask([$field => $value])->assertSessionHasErrors($field);
            }
        }
        $this->assertSame(0, RefundRequest::query()->count());
    }

    public function test_it_moves_one_step_at_a_time_and_each_step_is_emailed(): void
    {
        $this->ask();
        $refund = RefundRequest::query()->sole();
        $this->asHrd();

        $this->advance($refund)->assertSessionHasErrors('amount');
        $this->advance($refund, ['amount' => '1600'])->assertSessionHasNoErrors();
        // An old page, still showing the first step.
        $this->advance($refund, ['from' => 'review', 'amount' => '5'])->assertSessionHasErrors('status');
        $this->advance($refund, ['amount' => '999'])->assertSessionHasNoErrors();
        $this->advance($refund)->assertSessionHasNoErrors();
        $this->advance($refund, ['remark' => 'Paid by bank transfer.'])->assertSessionHasNoErrors();
        $this->advance($refund)->assertSessionHasErrors('status');
        $this->post(route('refunds.decline', $refund), ['from' => 'refunded', 'remark' => 'No'])->assertSessionHasErrors('status');

        $refund->refresh();
        $this->assertSame([RefundStatus::Refunded, '1600.00'], [$refund->status, $refund->amount]);
        $this->assertSame([null, 'hrd.one', 'hrd.one', 'hrd.one', 'hrd.one'], $refund->steps->pluck('made_by')->all());
        Mail::assertSent(ParticipantUpdate::class, 4);
        Mail::assertSent(ParticipantUpdate::class, fn (ParticipantUpdate $mail): bool => str_contains($mail->render(), 'Paid by bank transfer.') && ! str_contains($mail->render(), '5678'));

        auth()->logout();
        $this->ask()->assertSessionHasErrors('reason');
    }

    public function test_declining_needs_a_reason_and_the_participant_can_ask_again(): void
    {
        $this->ask();
        $refund = RefundRequest::query()->sole();
        $this->asHrd();

        $this->post(route('refunds.decline', $refund), ['from' => 'review'])->assertSessionHasErrors('remark');
        $this->post(route('refunds.decline', $refund), ['from' => 'review', 'remark' => 'Wrong receipt.'])->assertSessionHasNoErrors();
        $this->assertSame(RefundStatus::Declined, $refund->refresh()->status);

        auth()->logout();
        $this->ask()->assertSessionHasNoErrors();
        $this->assertSame(2, RefundRequest::query()->count());
    }

    public function test_a_registration_made_active_again_is_not_refunded(): void
    {
        $this->ask();
        $refund = RefundRequest::query()->sole();
        $this->person->forceFill(['status' => Participant::STATUS_PAID])->save();
        $this->asHrd();

        $this->advance($refund, ['amount' => '2000'])->assertSessionHasErrors('status');
        $this->post(route('refunds.decline', $refund), ['from' => 'review', 'remark' => 'Registered again.'])->assertSessionHasNoErrors();
    }

    public function test_only_hrd_sees_the_list_and_the_count(): void
    {
        $this->ask();
        $refund = RefundRequest::query()->sole();
        $this->asHrd();
        $this->get(route('refunds.index'))->assertInertia(fn ($page) => $page
            ->where('refundsWaiting', 1)
            ->where('refunds.data.0.account.number', '1234-5678-90')
            ->where('refunds.data.0.next', 'Processing'));
        $this->get(route('refunds.index', ['show' => 'refunded']))->assertInertia(fn ($page) => $page->has('refunds.data', 0));

        $this->actingAs($this->fieldOffice('DOH'));
        $this->get(route('refunds.index'))->assertForbidden();
        $this->advance($refund, ['amount' => '1'])->assertForbidden();
        $this->post(route('refunds.decline', $refund), ['from' => 'review', 'remark' => 'x'])->assertForbidden();
        $this->get(route('dashboard'))->assertInertia(fn ($page) => $page->where('refundsWaiting', 0));
    }

    public function test_cancelling_a_paid_person_keeps_the_receipt(): void
    {
        $paid = $this->register($this->training(['name' => 'Another Course']), ['orno' => '777', 'ordate' => '2026-02-01', 'collecting_officer' => 'A Cashier']);
        $this->asHrd();

        $this->post(route('participants.payment', $paid), ['status' => 'Cancelled'])->assertSessionHasNoErrors();
        $this->assertSame(['Cancelled', '777', '2026-02-01', 'A Cashier'], array_values($paid->refresh()->only('status', 'orno', 'ordate', 'collecting_officer')));

        // Any other status still clears it, and so does emptying the box.
        $this->post(route('participants.payment', $paid), ['status' => 'Cancelled', 'orno' => ''])->assertSessionHasNoErrors();
        $this->assertSame('', $paid->refresh()->orno);
    }
}
