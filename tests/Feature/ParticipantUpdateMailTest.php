<?php

namespace Tests\Feature;

use App\Mail\ParticipantUpdate;
use App\Models\Participant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\CreatesLegacyTables;
use Tests\Concerns\CreatesStaffUsers;
use Tests\Concerns\PreparesCertificates;
use Tests\TestCase;

/** What a participant is told about their payment. */
class ParticipantUpdateMailTest extends TestCase
{
    use CreatesLegacyTables;
    use CreatesStaffUsers;
    use PreparesCertificates;
    use RefreshDatabase;

    private const AHEAD = ['training_start_date' => '2099-03-02', 'training_end_date' => '2099-03-04'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->createTrainingsTable();
        $this->createParticipantsTable();
        $this->prepareCertificateStorage();
        Mail::fake();
        $this->actingAs($this->hrdAdmin());
    }

    protected function tearDown(): void
    {
        $this->removeCertificateStorage();

        parent::tearDown();
    }

    private function pay(Participant $p, string $status, string $or = ''): void
    {
        $this->post(route('participants.payment', $p), ['status' => $status, 'orno' => $or])->assertSessionHasNoErrors();
    }

    public function test_a_confirmed_payment_is_emailed_once(): void
    {
        $p = $this->participant(self::AHEAD + ['status' => 'Pending']);

        $this->pay($p, 'Paid', '4821');
        $this->pay($p, 'Paid', '4822');

        Mail::assertSentCount(1);
        $this->assertDatabaseHas('email_logs', ['participant_id' => $p->id, 'sent' => true]);
        Mail::assertSent(ParticipantUpdate::class, function (ParticipantUpdate $mail): bool {
            $mail->assertSeeInHtml('Your payment is confirmed')->assertSeeInHtml('4821')->assertSeeInHtml('Records Management Course');

            return $mail->hasTo('juan@example.ph');
        });
    }

    public function test_no_email_for_other_statuses_an_old_training_or_no_address(): void
    {
        $this->pay($this->participant(self::AHEAD + ['status' => 'Pending']), 'Promissory Note');
        $this->pay($this->participant(['status' => 'Pending']), 'Paid');
        $this->pay($this->participant(self::AHEAD + ['status' => 'Pending', 'email' => '']), 'Paid');

        Mail::assertNothingSent();
    }

    public function test_deleting_a_receipt_needs_a_reason_and_sends_it(): void
    {
        $p = $this->participant(self::AHEAD + ['status' => 'Pending', 'proof_file' => 'outputs/x/proof.pdf']);

        $this->delete(route('participants.proof.destroy', $p))->assertSessionHasErrors('reason');
        $this->assertSame('outputs/x/proof.pdf', $p->refresh()->proof_file);

        $this->delete(route('participants.proof.destroy', $p), ['reason' => 'The amount cannot be read.'])->assertSessionHasNoErrors();
        $this->assertSame('', $p->refresh()->proof_file);
        $this->assertStringContainsString('cannot be read', DB::table('audit_log')->where('action', 'PROOF_OF_PAYMENT_DELETED')->value('after_json'));
        Mail::assertSent(ParticipantUpdate::class, function (ParticipantUpdate $mail): bool {
            $mail->assertSeeInHtml('was not accepted')->assertSeeInHtml('The amount cannot be read.');

            return true;
        });
    }

    public function test_someone_already_paid_is_not_told_their_receipt_failed(): void
    {
        $p = $this->participant(self::AHEAD + ['status' => 'Paid', 'proof_file' => 'outputs/x/proof.pdf']);

        $this->delete(route('participants.proof.destroy', $p), ['reason' => 'Uploaded twice.'])->assertSessionHasNoErrors();

        Mail::assertNothingSent();
    }
}
