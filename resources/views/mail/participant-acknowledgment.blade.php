<x-mail::message>
Dear Fellow Lingkod-Bayani:

Greetings from the CSC NCR-HRD!

The CSC NCR - Human Resource Division acknowledges your registration in our scheduled training entitled, **{{ $trainingName }}** on **{{ $dates }}** at {{ $venue }} with a registration fee amounting to **{{ $fee }}**.

By personally registering for the above-mentioned training, it is understood that **you agree to the terms and conditions of the training and bound yourself to the Data Privacy Policy**. Thus, to properly validate your attendance as well as a basis for the issuance of the Certificate of Completion, the Human Resource Division (HRD) requests that you **submit the following:**

1. **Scanned copy of your proof of payment** or **promissory note** of your intention to pay for the corresponding registration fee;
2. **Scanned copy of your government-issued or valid ID with picture** (Note: Your data shall be treated with the utmost confidentiality and be used only for the above-cited purposes.); and
3. **Office Order from the Head of Agency** that permits you to attend **or Approved Leave of Absence, if personal expense.**

Please upload your proof of payment using the button below, and send the other documents through email directly to the CSC Field Office nearest you or to the HRD.

<x-mail::button :url="$proofUrl">
Upload Proof of Payment
</x-mail::button>

This is a first-to-pay, first-served-basis training. @unless ($overdue)The deadline for registration is until {{ $deadline }} or until all available slots are filled.@endunless


Further, registered participants will be charged with an amount equivalent to **100% of the registration fee if they fail to attend the training or fail to cancel their registration before the conduct of training.**

For clarification, please call the CSC NCR - HRD at **8781-1156** or any of the CSC field offices. You may send your payment using the following information:

@include('mail.participant-payment-details')

**Note:** Please disregard this information if you have already submitted the required documents mentioned above. The concerned CSC Field Office will issue an official receipt of your payment and update the Human Resource Division (HRD) of the said payment.

Thank you.

Sincerely yours,

@include('mail.participant-signature')
</x-mail::message>
