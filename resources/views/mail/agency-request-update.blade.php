<x-mail::message>
Dear {{ $request->requester_name }},

This is about the training **{{ $request->title }}** you asked for on behalf of {{ $request->agency }} (request no. {{ $request->id }}).

{{ $request->status->message() }}

@if ($note)
{{ $note }}

@endif
<x-mail::button :url="route('my-trainings.agency-requests.index')">
Open your training requests
</x-mail::button>

Human Resource Division
</x-mail::message>
