<x-mail::message>
Dear Mr./Ms. **{{ $name }}**,

Greetings from the Civil Service Commission National Capital Region (CSC NCR)!

This is a reminder that your training is about to start.

**Training:** {{ $trainingName }}<br>
**Date:** {{ $dates }}<br>
**Venue:** {{ $venue }}

@if ($inPerson)
Please bring your QR code, on your phone or printed. We scan it to record your attendance.

<x-mail::button :url="$accountUrl">
Open My Trainings
</x-mail::button>
@else
The link to join is sent in a separate email. If you have not received it, please contact us.
@endif

If you can no longer attend, please let us know as soon as possible.

Best Regards,

@include('mail.participant-signature')
</x-mail::message>
