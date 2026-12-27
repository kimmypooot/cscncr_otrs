<x-mail::message>
Dear {{ $participant->fullName() }},

@switch($news)
@case(\App\Mail\ParticipantUpdate::ADDED)
CSC NCR has registered you for **{{ $participant->training }}** ({{ $participant->date_training }}).

@if ($needsPassword)
To see your registration and what to do next, set a password for your account. Enter this email address and we will send you a code.
@else
My Trainings shows what to do next.
@endif

If you did not expect this, please contact us.
@break
@case(\App\Mail\ParticipantUpdate::PAID)
Your payment is confirmed for **{{ $participant->training }}** ({{ $participant->date_training }}).

@if (trim((string) $participant->orno) !== '')
Official Receipt No. {{ $participant->orno }}

@endif
My Trainings shows how to join.
@break
@case(\App\Mail\ParticipantUpdate::RECEIPT_REFUSED)
The receipt you sent for **{{ $participant->training }}** ({{ $participant->date_training }}) was not accepted.

Reason: {{ $note }}

My Trainings shows what to do next.
@break
@case(\App\Mail\ParticipantUpdate::WITHDRAWN)
You are now withdrawn from **{{ $participant->training }}** ({{ $participant->date_training }}), as you asked.

@if ($note)
Remark: {{ $note }}

@endif
@if (trim((string) $participant->orno) !== '')
A fee already paid is not returned automatically. You can ask for a refund in My Trainings.
@else
A fee already paid is not returned automatically. Please contact us about it.
@endif
@break
@case(\App\Mail\ParticipantUpdate::NOT_WITHDRAWN)
Your request to withdraw from **{{ $participant->training }}** ({{ $participant->date_training }}) was not approved. You are still registered.

Reason: {{ $note }}
@break
@case(\App\Mail\ParticipantUpdate::MAILED_RECEIPT)
This is about mailing your official receipt for **{{ $participant->training }}** ({{ $participant->date_training }}).

{{ $note }}
@break
@case(\App\Mail\ParticipantUpdate::REFUND)
This is about your refund for **{{ $participant->training }}** ({{ $participant->date_training }}).

{{ $note }}
@break
@endswitch

<x-mail::button :url="route($needsPassword ? 'my-trainings.forgot' : 'my-trainings.index')">
{{ $needsPassword ? 'Set your password' : 'Open My Trainings' }}
</x-mail::button>

Human Resource Division
</x-mail::message>
