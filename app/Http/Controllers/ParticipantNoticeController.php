<?php

namespace App\Http\Controllers;

use App\Http\Requests\SendParticipantNoticeRequest;
use App\Models\EmailTemplate;
use App\Models\Training;
use App\Services\ParticipantNoticeService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class ParticipantNoticeController extends Controller
{
    public function __invoke(SendParticipantNoticeRequest $request, Training $training, ParticipantNoticeService $notices): RedirectResponse
    {
        $data = $request->validated();
        $template = EmailTemplate::findByKey($data['type']);
        abort_if($template === null, 404);

        $result = $notices->send(
            $template,
            $training,
            $data['ids'],
            $request->user(),
            $data['zoom_link'] ?? null,
            array_values(array_filter([$data['advisory'] ?? null, $data['background'] ?? null])),
        );

        $message = $template->name . ' sent to ' . $result['sent'] . ' participant(s).';

        if ($result['skipped'] > 0) {
            $message .= ' ' . $result['skipped'] . ' skipped.';
        }

        if ($result['failed'] !== []) {
            $message .= ' NOT sent to: ' . implode('; ', $result['failed']) . '.';
        }

        Inertia::flash('toast', [
            'type'    => $result['failed'] === [] && $result['sent'] > 0 ? 'success' : 'error',
            'message' => $message,
        ]);

        return back();
    }
}
