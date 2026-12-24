@extends('layouts.app')
{{-- "I'm applying": one of four ways, each with only the questions it needs. A regular call open all year has two, and the person's own date. --}}
@php
    use App\Support\Days;
    $left = $closes ? Days::until($closes) : null;
    $start = old('how', $offered ? 'join' : 'need');
@endphp
@section('title', 'I’m applying')
@section('context', $call ? 'Donor calls · ' . $call->reference() . ' · I’m applying' : 'Regular calls · I’m applying')
@section('topbar-colour', 'tint-4 bg-tint-ink')
@section('content')
<x-donor.band class="tint-4" colour="bg-tint-ink" title="How are you applying?" :description="$title . '. ' . ($closes ? 'Closes ' . $closes->format('j M Y') . ', ' . $left . ' ' . Str::plural('day', $left) . ' left.' : 'Open all year; you set your own date.')" />
<form method="POST" action="{{ $action }}" class="grid items-start gap-5 lg:grid-cols-[minmax(0,1fr)_330px]" x-data="{ how: @js($start) }">
    @csrf
    <x-donor.card lift class="!overflow-visible p-[26px]">
        <fieldset><legend class="mb-4 text-[20px] font-semibold tracking-[-0.015em]">Choose the one that fits you</legend>
            <div class="grid gap-3 sm:grid-cols-2">
                <x-donor.choice value="team" title="I’m leading, and I have a team" text="You add their names." icon="users" />
                <x-donor.choice value="need" title="I’m leading, and I need a team" text="GMU asks staff. You choose who joins." icon="user-plus" />
                @if($call)
                    <x-donor.choice value="join" title="I want to join a team" text="You say what you can bring." icon="user" />
                    <x-donor.choice value="consortium" title="I’m in a consortium" text="Another institution leads. Only GMU sees it." icon="lock" />
                @endif
            </div>
            @error('how')<span class="error-text">{{ $message }}</span>@enderror
        </fieldset>
        <div class="mt-6 flex flex-col gap-5">
            @unless($call)<x-donor.input name="closes_on" type="date" label="When do you want to send it?" help="At least two weeks from now. GMU plans the reviews and approvals back from this date." />@endunless
            <fieldset x-show="how === 'team'" x-bind:disabled="how !== 'team'" @if($start !== 'team') x-cloak @endif><x-donor.people-picker many :people="$people" :chosen="array_map('intval', (array) old('people', []))" label="Who is on your team?" help="NIMR staff only. Each person is asked to agree." /></fieldset>
            <fieldset class="flex flex-col gap-5" x-show="how === 'need'" x-bind:disabled="how !== 'need'" @if($start !== 'need') x-cloak @endif>
                <x-donor.input name="needs" label="Who do you need?" placeholder="For example: 1 biostatistician, 1 field coordinator" />
                <div class="grid gap-4 sm:grid-cols-2"><x-donor.input name="time" label="How much of their time?" placeholder="About 2 days a week" /><x-donor.input name="reply_by" type="date" label="Reply by" :value="today()->addDays(max(2, min(7, (int) round(($left ?? 60) / 14))))->toDateString()" /></div>
            </fieldset>
            @if($call)
                <fieldset x-show="how === 'join'" x-bind:disabled="how !== 'join'" @if($start !== 'join') x-cloak @endif><x-donor.input name="brings" type="area" label="What can you bring?" placeholder="Your skill and experience, in a sentence or two" :value="$offered?->brings" /></fieldset>
                <fieldset class="flex flex-col gap-5" x-show="how === 'consortium'" x-bind:disabled="how !== 'consortium'" @if($start !== 'consortium') x-cloak @endif>
                    <x-donor.input name="consortium_lead" label="Who leads the consortium?" placeholder="Institution" />
                    <x-donor.input name="nimr_part" type="area" label="What will NIMR do?" placeholder="In a sentence or two" />
                    @include('donor.partials.need-private')
                </fieldset>
            @endif
            <div><x-donor.button><span x-text="{ team: 'Start my application', need: 'Start, and ask for people', join: 'Offer to join', consortium: 'Send to GMU only' }[how]">Start</span></x-donor.button></div>
        </div>
    </x-donor.card>
    <section class="rounded-[16px] border border-border bg-card px-6 py-5 shadow-lift">
        <h2 class="mb-3.5 text-[16px] font-semibold">What happens next</h2>
        @foreach(['team' => ['Each person agrees to join.', 'You write the proposal together.', 'GMU arranges the reviews and approvals.'], 'need' => ['Staff see who you need.', 'You choose from those who reply.', 'You write the proposal together.'],
            'join' => ['The lead sees what you can bring.', 'They tell you if they would like you to join.', 'You see the proposal once you are on the team.'], 'consortium' => ['GMU checks NIMR’s part.', 'If you need people, GMU helps you find them.', 'Your consortium sends the bid to the donor.']] as $key => $items)
            <div x-show="how === '{{ $key }}'" @if($key !== $start) x-cloak @endif><x-donor.then :items="$items" /></div>
        @endforeach
    </section>
</form>
@endsection
