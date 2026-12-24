@extends('layouts.app')
{{-- Who is applying for one call. GMU never chooses between two leads: they agree, or the DRCP settles it. --}}
@php
    $n = $leads->count(); $max = $call->applications_allowed;
    $title = $tooMany ? $n . ' people want to lead, and the donor accepts ' . $max : ($n ? $n . ' ' . Str::plural('person', $n) . ($n === 1 ? ' is' : ' are') . ' leading an application' : 'Nobody is applying yet');
@endphp
@section('title', 'Who is applying')
@section('context', 'Funding calls · ' . $call->reference() . ' · Who is applying')
@section('topbar-colour', 'bg-office')
@section('content')
<x-donor.band colour="bg-office" :title="$title" :description="$call->title . '. Closes ' . $call->deadline->format('j M Y') . '.'" />
<div class="grid items-start gap-5 lg:grid-cols-[minmax(0,1fr)_330px]">
    <x-donor.card lift class="p-[26px]">
        @include('donor.office.jobs.leads')
    </x-donor.card>
    <div class="flex flex-col gap-4">
        <section class="rounded-[16px] border border-border bg-card px-6 py-5 shadow-lift"><h2 class="mb-1 text-[18px] font-semibold tracking-[-0.015em]">Want to join a team</h2>@forelse($joining as $p)<div class="py-2 text-[14.5px]"><b class="font-medium">{{ $p->user->name }}</b><p class="text-[13.5px] text-muted-foreground">{{ $p->brings }}</p></div>@empty<p class="text-[14.5px] text-muted-foreground">Nobody yet.</p>@endforelse</section>
        @if($consortia->isNotEmpty() && ! $own)<section class="rounded-[16px] border border-border bg-card px-6 py-5"><h2 class="mb-1 flex items-center gap-2 text-[18px] font-semibold tracking-[-0.015em]"><x-icon name="lock" class="size-4" />In a consortium</h2>@foreach($consortia as $a)<div class="py-1.5 text-[14.5px]"><b class="font-medium">{{ $a->lead->name }}</b><p class="text-[13.5px] text-muted-foreground">Only GMU sees this. <a href="{{ route('donor.proposals.show', $a) }}" class="font-medium text-office hover:underline">Open it</a></p></div>@endforeach</section>@endif
    </div>
</div>
@endsection
