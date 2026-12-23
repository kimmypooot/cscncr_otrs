<?php

namespace App\Http\Controllers;

use App\Http\Requests\SendParticipantNoticeRequest;
use App\Mail\ParticipantNotice;
use App\Models\Training;
use App\Services\ParticipantNoticeService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class ParticipantNoticeController extends Controller
{
    public function __invoke(SendParticipantNoticeRequest $request, Training $training, ParticipantNoticeService $notices): RedirectResponse
    {
        $data = $request->validated();

        $result = $notices->send(
            $data['type'],
            $training,
            $data['ids'],
            $request->user(),
            $data['zoom_link'] ?? null,
            array_values(array_filter([$data['advisory'] ?? null, $data['background'] ?? null])),
        );

        $message = ParticipantNotice::LABELS[$data['type']] . ' sent to ' . $result['sent'] . ' participant(s).';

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
