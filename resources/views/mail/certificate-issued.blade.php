<x-mail::message>
Dear {{ $certificate->recipient_name }},

Your {{ $certificate->type->label() }} for **{{ $certificate->training_name }}** ({{ $certificate->date_text }}) is attached.

You can also open it at any time from the Certificates page of your OTRS account:

<x-mail::button :url="route('my-trainings.section', 'certificates')">
Open My Certificates
</x-mail::button>

If a detail on it is wrong, please contact us so we can correct it.

Human Resource Division
</x-mail::message>
