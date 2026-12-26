<?php

namespace App\Http\Controllers;

use App\Enums\RefundStatus;
use App\Models\RefundRequest;
use App\Services\RefundService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** HRD's list of refund requests. */
class RefundController extends Controller
{
    public function __construct(private readonly RefundService $refunds) {}

    public function index(Request $request): Response
    {
        $show = $request->string('show')->toString();
        $show = in_array($show, ['refunded', 'declined'], true) ? $show : '';

        return Inertia::render('refunds/Index', [
            'show'    => $show,
            'refunds' => RefundRequest::query()
                ->with(['participant', 'steps'])
                ->whereIn('status', $show === '' ? RefundStatus::open() : [$show])
                // Whoever has waited longest first; of those finished, the latest.
                ->orderBy('id', $show === '' ? 'asc' : 'desc')
                ->paginate(20)
                ->withQueryString()
                ->through(fn (RefundRequest $refund): array => [
                    'id'       => $refund->id,
                    'name'     => $refund->participant?->fullName() ?? 'A registration that was deleted',
                    'email'    => $refund->participant?->email,
                    'training' => $refund->participant?->training,
                    'dates'    => $refund->participant?->date_training,
                    'orno'     => $refund->participant?->orno,
                    'ordate'   => $refund->participant?->ordate,
                    'amount'   => $refund->amount,
                    'reason'   => $refund->reason,
                    'account'  => ['name' => $refund->account_name, 'bank' => $refund->bank_name, 'number' => $refund->account_number],
                    'status'   => $refund->status->value,
                    'label'    => $refund->status->label(),
                    'next'     => $refund->status->next()?->label(),
                    'history'  => $this->refunds->history($refund),
                ]),
        ]);
    }

    public function advance(Request $request, RefundRequest $refund): RedirectResponse
    {
        $data = $request->validate([
            'from'   => ['required', Rule::enum(RefundStatus::class)],
            'amount' => ['nullable', 'required_if:from,' . RefundStatus::Review->value, ...self::AMOUNT],
            'remark' => ['nullable', 'string', 'max:500'],
        ], ['amount.required_if' => 'Enter the amount on the receipt.', ...self::MESSAGES]);

        $moved = $this->refunds->advance($refund, RefundStatus::from($data['from']), isset($data['amount']) ? (string) $data['amount'] : null, $data['remark'] ?? null, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => "Refund no. {$moved->id} is now {$moved->status->label()}."]);

        return back();
    }

    public function decline(Request $request, RefundRequest $refund): RedirectResponse
    {
        $data = $request->validate([
            'from'   => ['required', Rule::enum(RefundStatus::class)],
            'remark' => ['required', 'string', 'max:500'],
        ], ['remark.required' => 'Please say why, so the participant knows.']);

        $this->refunds->decline($refund, RefundStatus::from($data['from']), $data['remark'], $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => "Refund no. {$refund->id} declined."]);

        return back();
    }

    public const AMOUNT = ['numeric', 'decimal:0,2', 'min:1', 'max:999999'];

    public const MESSAGES = [
        'amount.*' => 'Enter an amount in pesos, such as 2000 or 2000.50.',
    ];
}
