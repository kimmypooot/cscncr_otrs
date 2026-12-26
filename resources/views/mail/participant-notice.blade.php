<x-mail::message>
@foreach ($parts as $i => $part)
@if ($i % 2 === 0)
{{ $part }}
@elseif ($part === 'proof_button')
<x-mail::button :url="$proofUrl">
{{ $proofLabel }}
</x-mail::button>
@elseif ($part === 'zoom_button')
<x-mail::button :url="$zoomLink">
Join Zoom Meeting
</x-mail::button>
@elseif ($part === 'bank_details')
@include('mail.participant-payment-details')
@elseif ($part === 'signature')
@include('mail.participant-signature')
@endif


@endforeach
</x-mail::message>
