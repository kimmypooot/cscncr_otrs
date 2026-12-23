<x-mail::message>
# Registration received

Dear {{ $name }},

We have recorded your registration for **{{ $training }}** on {{ $dates }}.

Your slot is reserved but not yet confirmed. To confirm it, settle the registration
fee and upload your proof of payment.

<x-mail::panel>
**Payment details**

Account name: **CSC NCR**
Account number: **0662 1002 18**
Branch: LBP Quezon Avenue Branch

Disregard these details if the programme is free of charge.
</x-mail::panel>

<x-mail::button :url="config('otrs.legacy_base_url') . '/proof_payment'">
Upload proof of payment
</x-mail::button>

Thank you.

**(Sgd.) CHARL G. PABILLON**
Chief Human Resource Specialist
Human Resource Division

<small>This message may contain confidential information. If it reached you in error,
please let us know and delete it.</small>
</x-mail::message>
