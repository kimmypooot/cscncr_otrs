<x-mail::message>
Dear {{ $participant->fullName() }},

@switch($news)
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
A fee already paid is not returned automatically. Please contact us about it.
@break
@case(\App\Mail\ParticipantUpdate::NOT_WITHDRAWN)
Your request to withdraw from **{{ $participant->training }}** ({{ $participant->date_training }}) was not approved. You are still registered.

Reason: {{ $note }}
@break
@endswitch

<x-mail::button :url="route('my-trainings.index')">
Open My Trainings
</x-mail::button>

Human Resource Division
</x-mail::message>
