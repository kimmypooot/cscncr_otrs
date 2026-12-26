<?php

namespace App\Http\Controllers;

use App\Http\Requests\EmailTemplateRequest;
use App\Mail\ParticipantNotice;
use App\Models\EmailTemplate;
use App\Models\Participant;
use App\Models\Training;
use App\Services\AuditLog;
use App\Support\EmailFillIns;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/** The wording of the emails staff send to participants. HRD only. */
class EmailTemplateController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('email-templates/Index', [
            'templates' => EmailTemplate::available()->map(fn (EmailTemplate $t): array => [
                'key'       => $t->key(),
                'name'      => $t->name,
                'subject'   => $t->subject,
                'builtIn'   => $t->code !== null,
                'updatedBy' => $t->updated_by,
                'updatedAt' => $t->updated_at?->timezone('Asia/Manila')->format('F j, Y'),
            ]),
        ]);
    }

    public function create(): Response
    {
        return $this->form((new EmailTemplate)->forceFill(['name' => '', 'subject' => '', 'body' => "\n\n{signature}"]));
    }

    public function edit(string $key): Response
    {
        return $this->form($this->find($key));
    }

    private function form(EmailTemplate $template): Response
    {
        $list = fn (array $fillIns): array => array_map(
            fn (string $name, string $about): array => ['token' => '{' . $name . '}', 'about' => $about],
            array_keys($fillIns),
            $fillIns,
        );

        return Inertia::render('email-templates/Form', [
            'template' => [
                'key'     => $template->key() ?: null,
                'name'    => $template->name,
                'subject' => $template->subject,
                'body'    => $template->body,
                'builtIn' => $template->code !== null,
            ],
            'fillIns'        => $list(EmailFillIns::for($template->code)),
            'subjectFillIns' => array_map(fn (string $name): string => '{' . $name . '}', array_keys(EmailFillIns::TEXT)),
        ]);
    }

    public function store(EmailTemplateRequest $request): RedirectResponse
    {
        return $this->save(new EmailTemplate, $request, 'EMAIL_TEMPLATE_CREATED');
    }

    public function update(EmailTemplateRequest $request, string $key): RedirectResponse
    {
        return $this->save($this->find($key), $request, 'EMAIL_TEMPLATE_UPDATED');
    }

    private function save(EmailTemplate $template, EmailTemplateRequest $request, string $action): RedirectResponse
    {
        $data = $request->validated();
        $before = array_intersect_key($template->getAttributes(), $data);

        $template->forceFill([...$data, 'updated_by' => $request->user()->username])->save();

        AuditLog::recordChange($action, 'email_template', $template->id, $before, $data, $template->name);
        Inertia::flash('toast', ['type' => 'success', 'message' => $template->name . ' saved.']);

        return to_route('email-templates.index');
    }

    /** Deletes a template HRD added, or puts a built-in one back to its original wording. */
    public function destroy(string $key): RedirectResponse
    {
        $template = $this->find($key);

        if ($template->exists) {
            $template->delete();

            AuditLog::record(
                $template->code === null ? 'EMAIL_TEMPLATE_DELETED' : 'EMAIL_TEMPLATE_RESTORED',
                'email_template',
                $template->id,
                before: $template->only(['name', 'subject', 'body']),
                detail: $template->name,
            );
        }

        Inertia::flash('toast', [
            'type'    => 'success',
            'message' => $template->name . ($template->code === null ? ' deleted.' : ' is back to its original wording.'),
        ]);

        return to_route('email-templates.index');
    }

    /** What is on the form, saved or not, filled in for a made-up participant. */
    public function preview(EmailTemplateRequest $request): JsonResponse
    {
        $code = $request->code();
        $start = now('Asia/Manila')->addMonth()->startOfDay();

        $mail = new ParticipantNotice(
            (string) $code,
            (new Participant)->forceFill([
                'fname'         => 'Juana',
                'lname'         => 'Dela Cruz',
                'training'      => 'Sample Training',
                'date_training' => $start->format('F j, Y'),
                'status'        => Participant::STATUS_PENDING,
            ]),
            (new Training)->forceFill([
                'location'   => 'Zoom',
                'fee'        => '3,200',
                'start_date' => $start->toDateString(),
                'deadline'   => $start->subWeek()->toDateString(),
            ]),
            $code === ParticipantNotice::ZOOM_LINK ? 'https://zoom.us/j/1234567890' : null,
            template: (new EmailTemplate)->forceFill([...$request->validated(), 'code' => $code]),
        );

        return response()->json(['subject' => $mail->envelope()->subject, 'html' => $mail->render()]);
    }

    private function find(string $key): EmailTemplate
    {
        return EmailTemplate::findByKey($key) ?? abort(404);
    }
}
