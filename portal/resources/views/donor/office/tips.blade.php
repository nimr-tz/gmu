@extends('layouts.app')
{{-- Calls colleagues saw and told GMU about. Each gets an answer either way, within 2 working days. --}}
@php $n = $waiting->count(); @endphp
@section('title', 'Calls colleagues told us about')
@section('context', 'Donor funding · Calls colleagues told us about')
@section('topbar-colour', 'bg-office')
@section('content')
<x-donor.band colour="bg-office" :title="$n ? $n . ' ' . Str::plural('call', $n) . ' to check' : 'No call to check'" description="Read the donor’s page, then post the call for all staff or say why not. The person who told us hears either way." />
<div class="flex flex-col gap-4">
    @forelse($waiting as $tip)
        @include('donor.office.jobs.tip', ['lift' => $loop->first])
    @empty<x-donor.card lift class="px-6 py-12 text-center"><h2 class="text-[20px] font-semibold">Nothing to check</h2><p class="mt-1 text-[14.5px] text-muted-foreground">When a colleague tells GMU about a call, it appears here.</p></x-donor.card>@endforelse
    @if($answered->isNotEmpty())<x-donor.card title="Answered lately">@foreach($answered as $tip)<div class="flex flex-wrap justify-between gap-3 border-b border-gray-100 px-[22px] py-3 text-[14.5px] last:border-0"><span class="min-w-0 truncate">{{ $tip->call?->title ?? $tip->host() }}<span class="text-muted-foreground"> from {{ $tip->user->name }}</span></span><span class="text-muted-foreground">{{ $tip->status === 'posted' ? 'Posted' : 'Not posted' }}, {{ $tip->answered_at->format('j M Y') }}</span></div>@endforeach</x-donor.card>@endif
</div>
@endsection
