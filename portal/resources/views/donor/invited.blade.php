@extends('layouts.app')
{{-- Someone asked to join a team, or to take over as lead: yes or no. --}}
@php $lead = $asked === null; $private = $a->isConsortium(); @endphp
@section('title', $lead ? 'Take over as lead' : 'Join a team')
@section('context', 'My grants · ' . ($lead ? 'Take over as lead' : 'Join a team'))
@section('topbar-colour', 'tint-4 bg-tint-ink')
@section('content')
<x-donor.band class="tint-4" colour="bg-tint-ink" :title="$lead ? $a->lead->name . ' asks you to take over as lead' : $a->lead->name . ' would like you on their team'" :description="$private ? 'For a proposal to a donor' : $a->name() . '. ' . $a->donor_name . '.'" />
<div class="grid items-start gap-5 lg:grid-cols-[minmax(0,1fr)_330px]">
    <x-donor.card lift class="p-[26px]">
        <h2 class="text-[21px] font-semibold tracking-[-0.015em]">{{ $lead ? 'Would you like to lead it?' : 'Would you like to join?' }}</h2>
        <p class="mb-5 mt-1.5 max-w-[620px] text-[15px] leading-relaxed">{{ $lead ? 'You lead as soon as you agree. GMU then checks that you meet the donor’s rules for a lead. ' . $a->lead->name . ' stays on the team.' : ($asked->part ? 'Your part: ' . $asked->part . '. ' : '') . 'If you join, you read and upload the documents with the team.' }}</p>
        <form method="POST" action="{{ route($lead ? 'donor.applications.hand-over.answer' : 'donor.applications.ask.answer', $a) }}" class="flex flex-wrap gap-2.5">@csrf
            <x-donor.button name="yes" value="1">{{ $lead ? 'Yes, I will lead' : 'Yes, I will join' }}</x-donor.button><x-donor.button kind="plain" name="yes" value="0">No, I can’t</x-donor.button>
        </form>
    </x-donor.card>
    <x-donor.facts lift title="Dates" :items="array_filter([$a->due_on ? 'Please answer by' : null => $a->due_on?->format('j M Y'), 'Donor closes' => $a->closes()->format('j M Y')])" />
</div>
@endsection
