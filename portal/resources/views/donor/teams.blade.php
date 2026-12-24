@extends('layouts.app')
{{-- Leads who need people, in their words. A consortium's donor and call are never named. --}}
@section('title', 'Teams looking for people')
@section('context', 'Donor grants · Teams looking for people')
@section('topbar-colour', 'bg-primary')
@section('content')
<x-donor.band title="Teams looking for people" description="Colleagues need your skills. Offer to join, and they choose." />
@if($requests->isEmpty())
    <x-staff-empty icon="users" title="Nobody is looking for people right now">When a colleague needs someone for their proposal, it appears here.<x-slot:action><x-donor.button :href="route('calls.index')">See the donor calls</x-donor.button></x-slot:action></x-staff-empty>
@else
    <ul class="grid gap-5 md:grid-cols-2 xl:grid-cols-3">
        @foreach($requests as $r)
            @php $mine = $r->application->people->firstWhere('user_id', $user->id); $bag = 'offer' . $r->id; @endphp
            <li class="flex flex-col gap-3.5 rounded-[16px] border border-border bg-card p-[22px] shadow-lift" x-data="{ open: @js($errors->{$bag}->any()) }">
                <div><p class="text-[13.5px] text-muted-foreground">They need</p><h2 class="mt-0.5 text-balance text-[21px] font-semibold leading-tight tracking-[-0.02em]">{{ $r->needs }}</h2></div>
                <p class="text-[14.5px]"><b class="font-semibold">{{ $r->topic }}</b><br>{{ $r->about() }}</p>
                <dl class="flex gap-7 text-[14px]">@if($r->time)<div><dt class="text-[13px] text-muted-foreground">Time</dt><dd class="font-medium">{{ $r->time }}</dd></div>@endif<div><dt class="text-[13px] text-muted-foreground">Reply by</dt><dd class="font-medium">{{ $r->reply_by->format('j M Y') }}</dd></div></dl>
                @if($mine)<p class="mt-auto rounded-xl bg-pass-soft px-4 py-3 text-[14.5px] font-medium text-pass-ink">{{ $mine->state === 'no' ? 'You answered this one.' : 'Offer sent. They will tell you either way.' }}</p>
                @else
                    <x-donor.button type="button" class="mt-auto" x-show="! open" x-on:click="open = true; $nextTick(() => $refs.text.querySelector('textarea').focus())">I’d like to join</x-donor.button>
                    <form x-show="open" x-cloak x-ref="text" method="POST" action="{{ route('donor.teams.offer', $r) }}" class="mt-auto flex flex-col gap-3">@csrf<x-donor.input name="brings" :id="'brings' . $r->id" :bag="$bag" type="area" label="What can you bring?" placeholder="Your skill and experience, in a sentence or two" /><x-donor.button>Send my offer</x-donor.button></form>
                @endif
            </li>
        @endforeach
    </ul>
@endif
@endsection
