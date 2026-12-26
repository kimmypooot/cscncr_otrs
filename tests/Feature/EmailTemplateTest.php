<?php

namespace Tests\Feature;

use App\Mail\ParticipantNotice;
use App\Mail\SignInCode;
use App\Models\EmailLog;
use App\Models\EmailTemplate;
use App\Models\Participant;
use App\Models\Training;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Mime\Exception\RfcComplianceException;
use Tests\Concerns\CreatesLegacyTables;
use Tests\Concerns\CreatesStaffUsers;
use Tests\TestCase;

class EmailTemplateTest extends TestCase
{
    use CreatesLegacyTables;
    use CreatesStaffUsers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createTrainingsTable();
        $this->createParticipantsTable();
        $this->createExclusiveRegistrationsTable();
        $this->createCollectingOfficerTable();
        $this->createAuditLogTable();
    }

    private function training(): Training
    {
        return Training::forceCreate([
            'name' => 'Records Management Course', 'start_date' => '2030-03-02', 'end_date' => '2030-03-04',
            'deadline' => '2030-02-20', 'location' => 'Webinar Format', 'fee' => '3,200', 'mode' => 'Online',
            'status_trng' => Training::CYCLE_ONGOING_REGISTRATION, 'level' => 'Technical', 'slots' => 5, 'status' => 'Active',
        ]);
    }

    private function participant(array $overrides = []): Participant
    {
        $blank = array_fill_keys(array_diff(Schema::getColumnListing('participants'), ['id']), '');

        return Participant::forceCreate([...$blank,
            'fname' => 'JUAN', 'lname' => 'SANTOS', 'email' => 'juan@example.ph', 'age' => 34,
            'training' => 'Records Management Course', 'date_training' => 'March 02-04, 2030',
            'training_start_date' => '2030-03-02', 'training_end_date' => '2030-03-04',
            'location' => 'DOH', 'status' => Participant::STATUS_PENDING, ...$overrides,
        ]);
    }

    private function html(string $key, Participant $participant, Training $training): string
    {
        return (new ParticipantNotice($key, $participant, $training, 'https://zoom.us/j/1'))->render();
    }

    public function test_edited_wording_is_used_until_it_is_restored(): void
    {
        $training = $this->training();
        $participant = $this->participant();
        $this->actingAs($this->hrdAdmin());

        $this->put(route('email-templates.update', 'advisory'), [
            'subject' => 'Please pay, {first_name}',
            'body'    => "Hello {first_name},\nyour fee is {fee}, due {payment_deadline}.\n\n{bank_details}",
        ])->assertRedirect(route('email-templates.index'))->assertSessionHasNoErrors();

        $mail = new ParticipantNotice('advisory', $participant, $training);
        $this->assertSame('Please pay, JUAN', $mail->envelope()->subject);
        $html = $mail->render();
        $this->assertMatchesRegularExpression('/Hello JUAN,<br[^>]*>\s*your fee is Php 3,200\.00, due on or before February 20, 2030\./', $html);
        $this->assertStringContainsString('0662-1002-18', $html);
        $this->assertStringNotContainsString('TRAINING ADVISORY', $html);
        $this->assertDatabaseHas('audit_log', ['action' => 'EMAIL_TEMPLATE_UPDATED']);

        $this->delete(route('email-templates.destroy', 'advisory'))->assertRedirect();
        $this->assertStringContainsString('TRAINING ADVISORY', $this->html('advisory', $participant, $training));
        $this->assertDatabaseHas('audit_log', ['action' => 'EMAIL_TEMPLATE_RESTORED']);
    }

    public function test_a_fill_in_that_would_go_out_unfilled_is_refused(): void
    {
        $this->actingAs($this->hrdAdmin());
        $save = fn (string $subject, string $body, string $key = 'advisory') => $this->put(route('email-templates.update', $key), compact('subject', 'body'));

        foreach (['Hi {frist_name}', 'Hi {First_Name}', 'Hi {first_name', 'Hi first_name}', 'Hi { first_name }', 'Hi {}', 'Join {zoom_link}'] as $wrong) {
            $save('Subject', $wrong)->assertSessionHasErrors('body');
            $save($wrong, 'Body')->assertSessionHasErrors('subject');
        }

        // A button cannot be put in a subject.
        $save('{proof_button}', 'Body')->assertSessionHasErrors('subject');
        // A Zoom email nobody can join from.
        $save('Subject', 'See you!', 'zoom')->assertSessionHasErrors('body');
        $save('Subject', 'Join: {zoom_link}', 'zoom')->assertSessionHasNoErrors();
        $this->assertSame(1, EmailTemplate::query()->count());
    }

    /** HRD's text and participants' own details are both text, never code or HTML. */
    public function test_wording_and_values_cannot_inject_anything(): void
    {
        $training = $this->training();
        $participant = $this->participant(['fname' => '<img src=x> {bank_details}']);
        $template = EmailTemplate::forceCreate([
            'name' => 'Odd', 'subject' => 'S', 'updated_by' => 'hrd',
            'body' => "{first_name}\n\n<script>alert(1)</script> {{ 6*7 }} @php echo 'ran'; @endphp",
        ]);

        $html = $this->html($template->key(), $participant, $training);

        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringNotContainsString('<img src=x>', $html);
        $this->assertStringNotContainsString('0662-1002-18', $html);
        $this->assertStringContainsString('6*7', $html);
        $this->assertStringContainsString("@php echo 'ran'", html_entity_decode($html, ENT_QUOTES));
    }

    public function test_an_office_sends_an_added_template_to_its_own_participants_only(): void
    {
        Mail::fake();
        $training = $this->training();
        $ours = $this->participant();
        $theirs = $this->participant(['location' => 'MANILA', 'email' => 'theirs@example.ph']);

        $this->actingAs($this->hrdAdmin())->post(route('email-templates.store'), [
            'name' => 'Payment reminder', 'subject' => 'Reminder: {training_title}', 'body' => 'Dear {participant_name}',
        ])->assertSessionHasNoErrors();
        $template = EmailTemplate::query()->sole();

        // The name is how staff tell them apart.
        foreach (['Payment reminder', 'Zoom Link'] as $taken) {
            $this->post(route('email-templates.store'), ['name' => $taken, 'subject' => 'S', 'body' => 'B'])->assertSessionHasErrors('name');
        }

        $this->actingAs($this->fieldOffice('DOH'));
        $this->get(route('participants.index', $training))->assertInertia(fn ($page) => $page
            ->has('emails', 4)->where('emails.3.name', 'Payment reminder'));
        $send = fn (string $type) => $this->post(route('participants.notify', $training), ['type' => $type, 'ids' => [$ours->id, $theirs->id]]);

        $send((string) $template->id)->assertSessionHasNoErrors();
        Mail::assertSent(ParticipantNotice::class, 1);
        Mail::assertSent(ParticipantNotice::class, fn ($m) => $m->hasTo('juan@example.ph')
            && $m->envelope()->subject === 'Reminder: Records Management Course');

        // Deleted while the page was open.
        $template->delete();
        $send((string) $template->id)->assertSessionHasErrors('type');
        Mail::assertSent(ParticipantNotice::class, 1);
    }

    public function test_only_hrd_changes_or_previews_wording(): void
    {
        $this->actingAs($this->fieldOffice('DOH'));
        $input = ['name' => 'N', 'subject' => 'S', 'body' => 'B'];

        $this->post(route('email-templates.store'), $input)->assertForbidden();
        $this->put(route('email-templates.update', 'advisory'), $input)->assertForbidden();
        $this->delete(route('email-templates.destroy', 'advisory'))->assertForbidden();
        $this->post(route('email-templates.preview'), $input)->assertForbidden();
        $this->assertSame(0, EmailTemplate::query()->count());
    }

    public function test_the_preview_fills_in_unsaved_wording_and_sends_nothing(): void
    {
        Mail::fake();
        $this->actingAs($this->hrdAdmin());

        $response = $this->postJson(route('email-templates.preview'), ['key' => 'zoom', 'subject' => 'For {first_name}', 'body' => "Dear {participant_name}\n\n{zoom_button}"])->assertOk();
        $this->assertSame('For Juana', $response->json('subject'));
        $this->assertStringContainsString('Dear Juana Dela Cruz', $response->json('html'));
        $this->assertStringContainsString('https://zoom.us/j/1234567890', $response->json('html'));

        $this->postJson(route('email-templates.preview'), ['key' => null, 'subject' => 'S', 'body' => '{nope}'])->assertJsonValidationErrors('body');
        $this->assertSame(0, EmailTemplate::query()->count());
        $this->assertSame(0, EmailLog::query()->count());
        Mail::assertNothingSent();
    }

    public function test_the_screens_open(): void
    {
        $this->actingAs($this->hrdAdmin());
        $added = EmailTemplate::forceCreate(['name' => 'Added', 'subject' => 'S', 'body' => 'B', 'updated_by' => 'hrd']);

        $this->get(route('email-templates.index'))->assertInertia(fn ($page) => $page->has('templates', 4)->where('templates.0.updatedAt', null));
        $this->get(route('email-templates.create'))->assertInertia(fn ($page) => $page->where('template.key', null));
        $this->get(route('email-templates.edit', 'zoom'))->assertInertia(fn ($page) => $page->where('template.builtIn', true));
        $this->get(route('email-templates.edit', $added->key()))->assertInertia(fn ($page) => $page->where('template.name', 'Added'));
        $this->get(route('email-templates.edit', '99'))->assertNotFound();
    }

    public function test_the_log_records_sent_and_failed_without_the_text(): void
    {
        $participant = $this->participant();
        $this->actingAs($this->fieldOffice('DOH'));

        // The array mailer: a real send, up to handing it over.
        EmailLog::send('juan@example.ph', new SignInCode('123456', 10), $participant);
        $told = false;

        try {
            EmailLog::send('not an address', new SignInCode('654321', 10), $participant);
        } catch (RfcComplianceException) {
            $told = true;
        }

        $this->assertTrue($told, 'The caller must be told.');
        [$sent, $failed] = EmailLog::query()->orderBy('id')->get()->all();
        $this->assertTrue($sent->sent);
        $this->assertSame('doh', $sent->sent_by);
        $this->assertSame($participant->id, $sent->participant_id);
        $this->assertFalse($failed->sent);
        $this->assertSame('not an address', $failed->recipient_email);
        $this->assertStringNotContainsString('123456', (string) json_encode($sent->getAttributes()));

        // Written after the email left, so it must not report that email as failed.
        Schema::drop('email_logs');
        EmailLog::send('juan@example.ph', new SignInCode('123456', 10));
    }

    public function test_an_office_sees_the_log_of_its_own_participants_only(): void
    {
        $row = fn (?Participant $p, string $email, bool $sent) => DB::table('email_logs')->insert([
            'participant_id' => $p?->id, 'recipient_email' => $email, 'subject' => 'Hello', 'sent' => $sent, 'created_at' => now(),
        ]);
        $row($this->participant(), 'ours@example.ph', true);
        $row($this->participant(['location' => 'MANILA']), 'theirs@example.ph', false);
        $row(null, 'staff@example.ph', true);

        $this->actingAs($this->fieldOffice('DOH'));
        $this->get(route('email-log.index'))->assertInertia(fn ($page) => $page->has('emails.data', 1)->where('emails.data.0.email', 'ours@example.ph'));
        $this->get(route('email-log.index', ['q' => 'theirs']))->assertInertia(fn ($page) => $page->has('emails.data', 0));

        $this->actingAs($this->hrdAdmin());
        $this->get(route('email-log.index'))->assertInertia(fn ($page) => $page->has('emails.data', 3));
        $this->get(route('email-log.index', ['status' => 'failed']))->assertInertia(fn ($page) => $page->has('emails.data', 1)->where('emails.data.0.email', 'theirs@example.ph'));

        auth()->logout();
        $this->get(route('email-log.index'))->assertRedirect(route('login'));
    }
}
