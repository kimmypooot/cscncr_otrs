<x-mail::message>
# TRAINING ADVISORY

**{{ $trainingName }}**<br>
{{ $dates }}

Good day, Ma'am/Sir:

This is to inform you that your registration to attend the **{{ $trainingName }}** on **{{ $dates }}** is hereby **confirmed**.

Further, in our database, we noticed that your registration fee of **{{ $fee }}** is still tagged as **{{ $status }}**. In this regard, kindly settle your payment {{ $overdue ? 'as soon as possible' : 'on or before ' . $deadline }} or kindly present a Promissory Note.

Please be guided by the following bank details for your payment:

@include('mail.participant-payment-details')

<x-mail::button :url="$proofUrl">
Submit Proof of Payment
</x-mail::button>

Registered participants will be charged with an amount equivalent to 100% of the registration fee if they fail to attend the training or fail to cancel their registration before the conduct of training.

**Kindly disregard this email if you have already paid the said registration fee.**

For clarification, please call the CSC NCR - HRD at **8781-1156** or any of the CSC field offices.

Thank you so much.

@include('mail.participant-signature')
</x-mail::message>
