@extends('layouts.app')

{{--
    The shortlist, once GMU has released it. The DRCP and the Director General read it as a copy, for
    information: no scores, and nothing to decide. GMU reads the same list. Expects what
    ShortlistController::show gives.
--}}

@php
    use App\Support\SeedGrant as S;
    $n = $in->count();
    // Each reader's own colour: indigo for the approvers, plum for GMU.
    [$band, $soft, $line, $deep] = $manage ? ['bg-office', 'text-office-bright', 'border-office-line', 'bg-office-deep'] : ['bg-approve', 'text-approve-bright', 'border-white/25', 'bg-white/15'];
    $due = $call->proposal_deadline;
    $asked = $in->sum(fn ($a) => $a->budgetTotal('concept'));
@endphp

@section('title', 'Shortlist')
@section('context', 'Grants · Shortlist · ' . $call->code)
@section('topbar-colour', $band)
@section('own-flash', '1')

@section('content')
<div class="{{ $call->tintClass() }}">
    <div class="-mx-4 -mt-5 flex flex-wrap items-start justify-between gap-5 {{ $band }} px-7 pb-[92px] pt-5 text-white lg:-mx-6 lg:-mt-6">
        <div class="flex min-w-0 flex-1 basis-[420px] flex-col gap-2">
            <h1 class="text-balance text-[30px] font-semibold leading-tight tracking-[-0.025em] text-white">{{ $n === 0 ? 'No concept note was shortlisted' : ($n === 1 ? 'One concept note is' : $n . ' concept notes are') . ' shortlisted' }}</h1>
            <p class="max-w-[72ch] text-pretty text-[15px] {{ $soft }}">{{ $call->title }}. GMU released the results on {{ $call->shortlist_released_at->format('j M Y') }}.{{ $manage ? '' : ' This is a copy for your information: there is nothing to decide here.' }}</p>
        </div>
        @if($calls->count() > 1)
            <nav class="inline-flex gap-0.5 rounded-lg border p-[3px] {{ $line }} {{ $deep }}" aria-label="Which call">
                @foreach($calls as $other)
                    <a href="{{ route('seed.shortlist', $other) }}" @if($other->is($call)) aria-current="page" @endif title="{{ $other->title }}" class="inline-flex h-7 items-center rounded-md px-2.5 font-mono text-[12.5px] font-medium {{ $other->is($call) ? 'bg-white text-foreground' : 'text-white hover:bg-white/10' }}">{{ $other->code }}</a>
                @endforeach
            </nav>
        @endif
    </div>

    <div class="-mt-[68px] flex flex-col gap-4">
        @if(session('success'))
            <div role="status" x-data="{ shown: true }" x-show="shown" class="flex items-center gap-3 rounded-xl bg-card px-4 py-3 shadow-lift ring-1 ring-border">
                <span class="grid size-[22px] shrink-0 place-items-center rounded-full bg-pass text-white"><x-icon name="check" class="size-3" /></span>
                <span class="flex-1 text-[13.5px] font-medium">{{ session('success') }}</span>
                <button type="button" x-on:click="shown = false" class="text-[13px] font-medium text-muted-foreground hover:text-foreground">Dismiss</button>
            </div>
        @endif

        <dl class="grid gap-x-8 gap-y-4 rounded-2xl bg-card px-6 py-5 shadow-lift ring-1 ring-border sm:grid-cols-3">
            <div><dt class="text-[13px] text-muted-foreground">Full proposals due</dt><dd class="mt-0.5 text-[22px] font-semibold tabular-nums tracking-[-0.025em]">{{ $n && $due ? $due->format('j M Y') : 'None' }}</dd></div>
            <div><dt class="text-[13px] text-muted-foreground">They ask for</dt><dd class="mt-0.5 text-[22px] font-semibold tabular-nums tracking-[-0.025em]">{{ S::tzs($asked) }}</dd>@if($call->envelope)<dd class="text-[13px] text-muted-foreground">The call has {{ S::tzs($call->envelope) }}</dd>@endif</div>
            <div><dt class="text-[13px] text-muted-foreground">Not shortlisted</dt><dd class="mt-0.5 text-[22px] font-semibold tabular-nums tracking-[-0.025em]">{{ $out }}</dd></div>
        </dl>

        @if($n)
            <section class="overflow-clip rounded-2xl bg-card shadow-lift ring-1 ring-border" aria-label="Shortlisted concept notes">
                <ol class="divide-y divide-gray-100">
                    @foreach($in as $a)
                        <li class="flex flex-wrap items-center gap-x-5 gap-y-1 px-6 py-4">
                            <span class="w-6 shrink-0 text-[15px] font-semibold tabular-nums text-muted-foreground">{{ $loop->iteration }}</span>
                            <div class="min-w-0 flex-1 basis-[280px]">
                                <p class="text-pretty text-[15px] font-medium leading-snug">@if($manage && $a->pi_id !== auth()->id())<a href="{{ $a->gmuUrl() }}" class="hover:underline">{{ $a->title }}</a>@else{{ $a->title }}@endif</p>
                                <p class="mt-0.5 text-[13px] text-muted-foreground"><span class="font-mono text-xs">{{ $a->reference }}</span> · {{ collect([$a->pi->name, $a->pi->research_center])->filter()->implode(' · ') }}</p>
                            </div>
                            <span class="shrink-0 text-[14px] font-medium tabular-nums">{{ S::tzs($a->budgetTotal('concept')) }}</span>
                        </li>
                    @endforeach
                </ol>
            </section>
            <p class="px-1 text-[13.5px] text-muted-foreground">{{ $n === 1 ? 'This applicant has' : 'These applicants have' }} been invited to write a full proposal. Those recommended after review go to the DRCP, then the Director General, for approval.</p>
        @endif
    </div>
</div>
@endsection
