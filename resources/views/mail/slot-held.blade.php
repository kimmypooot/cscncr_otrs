<x-mail::message>
Dear {{ $request->name }},

A slot has opened in **{{ $request->training->name }}** ({{ $request->training->dateRange() }}), and you are next on the waitlist.

We are holding it for you until **{{ $request->until() }}**. Register before then. After that, it goes to the next person.

<x-mail::button :url="route('registration.create', ['training' => $request->training_id, 'held' => 1])">
Register now
</x-mail::button>

If you can no longer attend, give up the slot in My Trainings so that somebody else can take it.

Human Resource Division
</x-mail::message>
