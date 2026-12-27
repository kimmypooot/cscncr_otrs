<x-mail::message>
Dear {{ $request->name }},

@if ($request->invited_by)
{{ $inviter }} reserved a slot for you in **{{ $request->training->name }}** ({{ $request->training->dateRange() }}).

We are holding it for you until **{{ $request->until() }}**. To confirm, register before then with this email address, and set a password if you have no account yet. After that, the slot is released.
@else
A slot has opened in **{{ $request->training->name }}** ({{ $request->training->dateRange() }}), and you are next on the waitlist.

We are holding it for you until **{{ $request->until() }}**. Register before then. After that, it goes to the next person.
@endif

<x-mail::button :url="route('registration.create', ['training' => $request->training_id, 'held' => 1])">
Register now
</x-mail::button>

@if ($request->invited_by)
We have only your name and email address, which they gave us for this. If you did not expect this email, you can ignore it. Nobody is registered unless you do it yourself.
@else
If you can no longer attend, give up the slot in My Trainings so that somebody else can take it.
@endif

Human Resource Division
</x-mail::message>
