@extends('layouts.app')
{{-- GMU's donor applications: what waits on GMU first, each with the next thing to do, then what others have, then what was sent. --}}
@php
    use App\Http\Controllers\DonorFunding\OfficeController as Office;
    $words = ['gmu' => 'Waiting on GMU', 'others' => 'With others', 'sent' => 'Sent to donors'];
    $n = $groups['gmu']->count();
@endphp
@section('title', 'Proposals')
@section('context', 'Donor funding · Proposals')
@section('topbar-colour', 'bg-office')
@section('content')
<x-donor.band colour="bg-office" :title="$n ? $n . ' ' . Str::plural('proposal', $n) . ($n === 1 ? ' waits' : ' wait') . ' on GMU' : 'Nothing waits on GMU'" description="Every NIMR application to a donor, from the first “I’m applying” to the donor’s own site.">
    <nav class="mt-5 inline-flex max-w-full gap-0.5 overflow-x-auto rounded-[10px] bg-white/15 p-[3px]" aria-label="Show">
        @foreach($groups as $key => $rows2)<a href="{{ route('donor.proposals.index', ['show' => $key]) }}" @if($key === $show) aria-current="page" @endif class="inline-flex h-9 items-center gap-1.5 whitespace-nowrap rounded-[8px] px-3.5 text-[13.5px] font-medium focus-visible:ring-white {{ $key === $show ? 'bg-white text-office' : 'text-white hover:bg-white/10' }}">{{ $words[$key] }}<span class="tabular-nums">{{ $rows2->count() }}</span></a>@endforeach
    </nav>
</x-donor.band>
@if($rows->isEmpty())
    <x-donor.card lift class="px-6 py-12 text-center"><h2 class="text-[20px] font-semibold tracking-[-0.015em]">{{ ['gmu' => 'All caught up', 'others' => 'Nobody is applying at the moment', 'sent' => 'None sent yet'][$show] }}</h2><p class="mt-1 text-[14.5px] text-muted-foreground">{{ ['gmu' => 'A proposal appears here when GMU has something to do.', 'others' => 'When a colleague says “I’m applying”, it appears here.', 'sent' => 'Applications appear here once the lead has sent them to the donor.'][$show] }}</p></x-donor.card>
@else
    <ul class="flex flex-col gap-3">
        @foreach($rows as $a)
            @php $next = Office::next($a); $steps = $a->steps(); @endphp
            <li class="rounded-[16px] border border-border bg-card {{ $loop->first ? 'shadow-lift' : '' }}">
                <div class="flex flex-wrap items-center gap-x-6 gap-y-4 px-6 py-5">
                    <div class="min-w-0 flex-[1_1_320px]">
                        <h2 class="text-balance text-[17px] font-semibold leading-snug tracking-[-0.01em]"><a href="{{ route('donor.proposals.show', $a) }}" class="hover:text-office">{{ $a->name() }}</a></h2>
                        <p class="mt-0.5 flex flex-wrap items-center gap-x-2 text-[14px] text-muted-foreground">@if($a->isConsortium())<x-icon name="lock" class="size-3.5" />@endif{{ collect([$a->lead->name, $a->isConsortium() ? 'in a consortium' : $a->donor_name, 'closes ' . $a->closes()->format('j M Y')])->filter()->implode(' · ') }}</p>
                    </div>
                    <div class="flex w-[170px] flex-col gap-1.5" aria-label="{{ $steps[$a->step()] }}, step {{ $a->step() + 1 }} of {{ count($steps) }}"><span class="flex gap-1" aria-hidden="true">@foreach($steps as $i => $s)<span class="h-1.5 flex-1 rounded-full {{ $i <= $a->step() ? 'bg-office' : 'bg-gray-200' }}"></span>@endforeach</span><span class="text-[13px]">{{ $a->statusLabel() }}</span></div>
                    <div class="flex min-w-[210px] flex-col items-start gap-1 sm:items-end">
                        @if($next && $a->isRunning())<x-donor.button hue="office" :href="route('donor.proposals.show', $a)">{{ $next }}</x-donor.button>@else<a href="{{ route('donor.proposals.show', $a) }}" class="text-[14px] font-medium text-office hover:underline">Open it</a>@endif
                        @if($a->due_on && $a->isRunning())<span class="text-[13px] {{ $a->isLate() ? 'font-semibold text-danger-ink' : 'text-muted-foreground' }}">{{ $a->isLate() ? 'Late, was due' : 'By' }} {{ $a->due_on->format('j M Y') }}</span>@endif
                    </div>
                </div>
            </li>
        @endforeach
    </ul>
@endif
@endsection
