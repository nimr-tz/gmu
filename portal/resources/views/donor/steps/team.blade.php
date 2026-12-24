{{-- Step 1: who joins. Offers to choose from, asking someone by name, and telling staff who is needed. --}}
@php $offers = $leads ? $a->offers() : collect(); $on = $a->team()->count(); $asked = $a->people->where('state', 'asked')->count(); $n = $offers->count(); @endphp
@if(! $leads)
    <x-donor.next label="Nothing for you to do yet" title="The team is being chosen" :text="$a->lead->name . ' starts the draft as soon as the team is complete. You will see it here.'" />
@else
    <x-donor.next label="Your next step" :title="$n ? 'Choose who joins your team' : ($on ? 'Start the draft when your team is complete' : ($asked ? 'Waiting for your colleagues to answer' : 'Find your team'))"
        :text="$n ? $n . ' ' . ($n === 1 ? 'person' : 'people') . ' offered.' : ($on ? $on . ' ' . ($on === 1 ? 'person has' : 'people have') . ' joined you.' : ($asked ? $asked . ' asked to join. We tell you as soon as they answer.' : ($a->request ? 'Staff can see who you need. We tell you as soon as someone offers.' : 'Ask a colleague by name, or tell staff who you need.')))">
        <form method="POST" action="{{ route('donor.applications.draft', $a) }}" @if($asked || ! $on) onsubmit="return confirm('{{ $asked ? 'Some colleagues have not answered yet. Start the draft now?' : 'Nobody has joined yet. Start the draft alone?' }}')" @endif>@csrf<x-donor.button :kind="$on && ! $n ? 'white' : 'outline'" arrow>My team is complete, start the draft</x-donor.button></form>
    </x-donor.next>
    @if($n)
        <x-donor.card title="People who offered to join" :description="$a->request ? 'You asked for ' . $a->request->needs : null">
            @foreach($offers as $p)
                <div class="flex flex-wrap items-center gap-3.5 border-b border-gray-100 px-[22px] py-[18px] last:border-0">
                    <x-donor.face :user="$p->user" />
                    <div class="min-w-0 flex-[1_1_240px]"><b class="font-semibold">{{ $p->user->name }}</b>@if($p->user->research_center)<span class="text-[14px] text-muted-foreground">, {{ $p->user->research_center }}</span>@endif<p class="mt-0.5 text-[14px]">{{ $p->state === 'suggested' ? 'Suggested by GMU. ' : '' }}{{ $p->brings }}</p></div>
                    <form method="POST" action="{{ route('donor.applications.pick', [$a, $p]) }}">@csrf<x-donor.button kind="plain">{{ $p->state === 'suggested' ? 'Ask them to join' : 'Add to my team' }}</x-donor.button></form>
                </div>
            @endforeach
        </x-donor.card>
    @endif
    <div class="grid items-start gap-5 xl:grid-cols-2">
        <x-donor.card title="Ask someone by name" class="!overflow-visible">
            <form method="POST" action="{{ route('donor.applications.ask', $a) }}" class="flex flex-col gap-4 p-[22px]">@csrf
                <x-donor.people-picker :people="$colleagues" label="Colleague" /><x-donor.input name="part" label="Their part, if you know it" placeholder="For example: biostatistician" /><div><x-donor.button kind="plain">Ask them to join</x-donor.button></div>
            </form>
        </x-donor.card>
        <x-donor.card title="Tell staff who you need" :description="$a->request ? 'Shown on Teams looking for people until ' . $a->request->reply_by->format('j M Y') : null">
            <form method="POST" action="{{ route('donor.applications.need', $a) }}" class="flex flex-col gap-4 p-[22px]">@csrf
                <x-donor.input name="needs" label="Who do you need?" :value="$a->request?->needs" placeholder="1 biostatistician" /><div class="grid gap-4 sm:grid-cols-2"><x-donor.input name="time" label="Their time" :value="$a->request?->time" placeholder="2 days a week" /><x-donor.input name="reply_by" type="date" label="Reply by" :value="($a->request?->reply_by ?? $a->due_on)?->toDateString()" /></div>
                <div><x-donor.button kind="plain">{{ $a->request ? 'Update it' : 'Show it to staff' }}</x-donor.button></div>
            </form>
        </x-donor.card>
    </div>
@endif
