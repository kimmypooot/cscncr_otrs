<?php

namespace App\Http\Controllers;

use App\Models\Training;
use App\Services\ReminderService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

class TrainingReminderController extends Controller
{
    public function __invoke(Request $request, Training $training, ReminderService $reminders): RedirectResponse
    {
        $result = $reminders->send($training, $request->user());

        $message = 'Reminder sent to ' . $result['sent'] . ' participant(s).';

        if ($result['left'] > 0) {
            $message .= ' ' . $result['left'] . ' still to send: press Send reminders again.';
        }

        if ($result['failed'] !== []) {
            $message .= ' NOT sent to: ' . implode('; ', $result['failed']) . '.';
        }

        Inertia::flash('toast', ['type' => $result['failed'] === [] ? 'success' : 'error', 'message' => $message]);

        return back();
    }
}
