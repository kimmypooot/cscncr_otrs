<x-mail::message>
# Password reset

Good day {{ $name }},

We received a request to reset the password for your CSC NCR Online Training
Registration System account. Use the button below to choose a new password.

<x-mail::button :url="$resetUrl">
Choose a new password
</x-mail::button>

This link expires in **{{ $ttlMinutes }} minutes** and can only be used once.
Your password will **not** change unless you open this link and submit a new one.

If you did not request this, you can safely ignore this email — your password
will remain unchanged.

Thank you.

CSC RO VIII - Information Technology Group

<small>This message may contain confidential information. If it reached you in error,
please let us know and delete it.</small>
</x-mail::message>
