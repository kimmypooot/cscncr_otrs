<x-mail::message>
Dear {{ $participant->fullName() }},

Your Day {{ $day }} output for **{{ $participant->training }}** ({{ $participant->date_training }}) was returned. Please correct it and upload it again.

Remark: {{ $remark }}

<x-mail::button :url="route('my-trainings.index')">
Open My Trainings
</x-mail::button>

Human Resource Division
</x-mail::message>
