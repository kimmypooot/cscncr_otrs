<x-mail::message>
Dear Mr./Ms. **{{ $name }}**,

Greetings from the Civil Service Commission National Capital Region (CSC NCR)!

Thank you for your registration. This is the Zoom link for **{{ $trainingName }}** on **{{ $dates }}**.@if ($hasFiles) Please find the attached files for details on the requirements and preparations needed for the session.@endif


<x-mail::button :url="$zoomLink">
Join Zoom Meeting
</x-mail::button>

If the button does not work, copy this link: {{ $zoomLink }}

Thank you, and have a great training session!

Best Regards,

@include('mail.participant-signature')
</x-mail::message>
