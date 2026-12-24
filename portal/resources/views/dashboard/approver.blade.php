@extends('layouts.app')
{{-- The DRCP's and the Director General's home: only what waits for their approval, internal grants and donor funding side by side. --}}
@php
    use App\Support\DonorLook;
    use App\Support\SeedGrant as S;
    $n = $internal->count() + $donor->count();
    $title = $n ? $n . ' ' . Str::plural('proposal', $n) . ($n === 1 ? ' is' : ' are') . ' waiting for you' : ($settle->isNotEmpty() ? 'GMU asks you to settle who leads' : 'Nothing is waiting for you');
    $first = $donor->pluck('due_on')->filter()->min();
    $parts = [
        ['Donor funding', 'NIMR’s proposals to donors', route('donor.approvals.index'), $donor->map(fn ($a) => [$a->name(), $a->lead->name . ', ' . $a->donor_name, DonorLook::money($a->amount, $a->currency), $a->due_on, $a->isLate()])
            ->concat($settle->map(fn ($call) => ['Who leads for NIMR?', $call->title, null, null, false]))],
        ['Internal grants', 'Paid by NIMR', route('seed.approvals.index'), $internal->map(fn ($a) => [$a->title, $a->pi?->name . ', ' . $a->call?->title, S::tzs($a->requestedAmount()), null, false])],
    ];
@endphp
@section('title', 'Dashboard')
@section('context', 'Home · Dashboard')
@section('topbar-colour', 'bg-approve')
@section('content')
<x-donor.band colour="bg-approve" :title="$title" :description="$first ? 'The first is due on ' . $first->format('j M Y') . '.' : ($n ? 'Sent to you by the GMU Coordinator.' : 'You hear by email when the next one comes.')" />
<div class="grid items-start gap-5 lg:grid-cols-2">
    @foreach($parts as [$name, $what, $url, $rows])
        <x-donor.card lift :title="$name" :description="$what">
            @forelse($rows->take(5) as [$heading, $by, $amount, $due, $late])
                <div class="flex flex-wrap items-start justify-between gap-x-5 gap-y-1 border-b border-gray-100 px-[22px] py-4">
                    <div class="min-w-0 flex-[1_1_240px]"><p class="text-balance text-[16px] font-semibold leading-snug">{{ $heading }}</p><p class="mt-0.5 text-[13.5px] text-muted-foreground">{{ $by }}</p></div>
                    <div class="text-[14px] sm:text-right">@if($amount)<p class="font-semibold">{{ $amount }}</p>@endif @if($due)<p class="{{ $late ? 'text-danger-ink' : 'text-muted-foreground' }}">{{ $late ? 'Was due' : 'By' }} {{ $due->format('j M Y') }}</p>@endif</div>
                </div>
            @empty
                <p class="px-[22px] py-8 text-[14.5px] text-muted-foreground">Nothing to approve.</p>
            @endforelse
            @if($rows->isNotEmpty())<div class="flex flex-wrap items-center gap-4 px-[22px] py-4"><x-donor.button hue="approve" :href="$url">Read and approve</x-donor.button>@if($rows->count() > 5)<span class="text-[14px] text-muted-foreground">{{ $rows->count() - 5 }} more</span>@endif</div>@endif
        </x-donor.card>
    @endforeach
</div>
@endsection
