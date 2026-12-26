<?php

namespace App\Http\Controllers;

use App\Models\EmailLog;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The emails OTRS sent or could not send, to the participants this account may see. */
class EmailLogController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $search = trim($request->string('q')->toString());
        $status = $request->string('status')->toString();
        $status = in_array($status, ['sent', 'failed'], true) ? $status : '';

        return Inertia::render('email-log/Index', [
            'emails' => EmailLog::query()
                ->visibleTo($request->user())
                ->when($search !== '', fn ($q) => $q->whereAny(['recipient_name', 'recipient_email', 'subject'], 'like', '%' . $search . '%'))
                ->when($status !== '', fn ($q) => $q->where('sent', $status === 'sent'))
                ->orderByDesc('id')
                ->paginate(50)
                ->withQueryString()
                ->through(fn (EmailLog $email): array => [
                    'id'      => $email->id,
                    'name'    => $email->recipient_name,
                    'email'   => $email->recipient_email,
                    'subject' => $email->subject,
                    'sent'    => $email->sent,
                    'by'      => $email->sent_by,
                    'at'      => $email->created_at->timezone('Asia/Manila')->format('M j, Y g:i A'),
                ]),
            'filters' => ['q' => $search, 'status' => $status],
        ]);
    }
}
