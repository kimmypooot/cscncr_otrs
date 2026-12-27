<?php

namespace App\Http\Controllers;

use App\Models\Participant;
use App\Services\MailedReceiptService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** A participant asking for their own official receipt to be mailed. */
class MyMailedReceiptController extends Controller
{
    public function __construct(private readonly MailedReceiptService $receipts) {}

    public function store(Request $request, int $participant): RedirectResponse
    {
        $registration = $this->mine($request, $participant);

        if ($registration === null) {
            return to_route('my-trainings.index');
        }

        $data = $request->validate([
            'address'    => ['required', 'string', 'max:500'],
            'mobile'     => ['required', 'string', MailedReceiptController::MOBILE],
            'proof_file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'extensions:pdf,jpg,jpeg,png', 'max:3072'],
        ], [
            'address.required'      => 'Please enter the address to send it to.',
            'mobile.*'              => 'Please enter an 11-digit mobile number, such as 0917 123 4567.',
            'proof_file.required'   => 'Please attach the proof that you paid the courier fee.',
            'proof_file.mimes'      => 'Only PDF, JPG, and PNG files are accepted.',
            'proof_file.extensions' => 'Only PDF, JPG, and PNG files are accepted.',
            'proof_file.max'        => 'Maximum allowed file size is 3MB.',
            'proof_file.uploaded'   => 'Maximum allowed file size is 3MB.',
        ]);

        $this->receipts->request($registration, ['address' => $data['address'], 'mobile' => $data['mobile']], $request->file('proof_file'));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Your request has been sent.']);

        return to_route('my-trainings.index');
    }

    public function cancel(Request $request, int $participant): RedirectResponse
    {
        $registration = $this->mine($request, $participant);

        if ($registration === null) {
            return to_route('my-trainings.index');
        }

        $this->receipts->cancel($registration->mailedReceipts()->reorder()->latest('id')->firstOrFail());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Your request has been cancelled.']);

        return to_route('my-trainings.index');
    }

    /** Null when nobody is logged in; another person's registration is simply not found. */
    private function mine(Request $request, int $participant): ?Participant
    {
        $email = $request->session()->get('participant_email');

        return $email === null ? null : Participant::query()->registeredWith($email)->findOrFail($participant);
    }
}
