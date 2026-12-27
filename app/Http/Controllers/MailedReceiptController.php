<?php

namespace App\Http\Controllers;

use App\Enums\MailedReceiptStatus;
use App\Models\MailedReceipt;
use App\Services\MailedReceiptService;
use App\Services\SecureStorage;
use App\Support\CourierSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** HRD's list of official receipts to send by courier, and where the courier fee is paid. */
class MailedReceiptController extends Controller
{
    public const MOBILE = 'regex:/^(09|\+?639)\d{2}[ -]?\d{3}[ -]?\d{4}$/';

    public function __construct(private readonly MailedReceiptService $receipts) {}

    public function index(Request $request): Response
    {
        $show = $request->string('show')->toString();
        $show = in_array($show, ['delivered', 'closed'], true) ? $show : '';

        return Inertia::render('mailed-receipts/Index', [
            'show'     => $show,
            'settings' => CourierSettings::current(),
            'taking'   => CourierSettings::open() !== null,
            'enabled'  => CourierSettings::enabled(),
            'receipts' => MailedReceipt::query()
                ->with(['participant', 'steps'])
                ->whereIn('status', match ($show) {
                    'delivered' => [MailedReceiptStatus::Delivered],
                    'closed'    => [MailedReceiptStatus::Declined, MailedReceiptStatus::Cancelled],
                    default     => MailedReceiptStatus::open(),
                })
                // Whoever has waited longest first; of those finished, the latest.
                ->orderBy('id', $show === '' ? 'asc' : 'desc')
                ->paginate(20)
                ->withQueryString()
                ->through(fn (MailedReceipt $receipt): array => [
                    'id'       => $receipt->id,
                    'name'     => $receipt->participant?->fullName() ?? 'A registration that was deleted',
                    'email'    => $receipt->participant?->email,
                    'training' => $receipt->participant?->training,
                    'dates'    => $receipt->participant?->date_training,
                    'orno'     => $receipt->participant?->orno,
                    'ordate'   => $receipt->participant?->ordate,
                    'address'  => $receipt->address,
                    'mobile'   => $receipt->mobile,
                    'fee'      => $receipt->courier_fee,
                    'hasProof' => SecureStorage::resolveOutputPath($receipt->proof_file) !== null,
                    'courier'  => $receipt->courier,
                    'tracking' => $receipt->tracking_number,
                    'status'   => $receipt->status->value,
                    'label'    => $receipt->status->label(),
                    'next'     => $receipt->status->next()?->label(),
                    'history'  => $this->receipts->history($receipt),
                ]),
        ]);
    }

    public function advance(Request $request, MailedReceipt $receipt): RedirectResponse
    {
        $needed = 'required_if:from,' . MailedReceiptStatus::Ready->value;
        $data = $request->validate([
            'from'            => ['required', Rule::enum(MailedReceiptStatus::class)],
            'courier'         => ['nullable', $needed, 'string', 'max:100'],
            'tracking_number' => ['nullable', $needed, 'string', 'max:100'],
            'remark'          => ['nullable', 'string', 'max:500'],
        ], [
            'courier.required_if'         => 'Enter the name of the courier.',
            'tracking_number.required_if' => 'Enter the tracking number.',
        ]);

        $moved = $this->receipts->advance(
            $receipt,
            MailedReceiptStatus::from($data['from']),
            isset($data['courier'], $data['tracking_number']) ? ['courier' => $data['courier'], 'tracking_number' => $data['tracking_number']] : null,
            $data['remark'] ?? null,
            $request->user(),
        );
        Inertia::flash('toast', ['type' => 'success', 'message' => "Mailed receipt no. {$moved->id} is now {$moved->status->label()}."]);

        return back();
    }

    public function decline(Request $request, MailedReceipt $receipt): RedirectResponse
    {
        $data = $request->validate([
            'from'   => ['required', Rule::enum(MailedReceiptStatus::class)],
            'remark' => ['required', 'string', 'max:500'],
        ], ['remark.required' => 'Please say why, so the participant knows.']);

        $this->receipts->decline($receipt, MailedReceiptStatus::from($data['from']), $data['remark'], $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => "Mailed receipt no. {$receipt->id} declined."]);

        return back();
    }

    /** Leaving all three empty stops new requests; the ones under way go on. */
    public function settings(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'gcash_number' => ['nullable', 'required_with:account_name,courier_fee', 'string', self::MOBILE],
            'account_name' => ['nullable', 'required_with:gcash_number,courier_fee', 'string', 'max:160'],
            'courier_fee'  => ['nullable', 'required_with:gcash_number,account_name', 'numeric', 'decimal:0,2', 'min:1', 'max:9999'],
            'instructions' => ['nullable', 'string', 'max:500'],
        ], [
            'gcash_number.*' => 'Enter the 11-digit GCash number, such as 0917 123 4567.',
            'account_name.required_with' => 'Enter the name on the GCash account.',
            'courier_fee.*'  => 'Enter the courier fee in pesos, such as 150.',
        ]);

        CourierSettings::save($data, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Saved.']);

        return back();
    }

    public function proof(MailedReceipt $receipt): BinaryFileResponse
    {
        $path = SecureStorage::resolveOutputPath($receipt->proof_file);
        abort_if($path === null, 404, 'That file is no longer available.');

        $response = response()->file($path, ['Content-Type' => SecureStorage::mimeTypeFor($path), 'X-Content-Type-Options' => 'nosniff']);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }
}
