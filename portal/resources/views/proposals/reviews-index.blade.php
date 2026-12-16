@extends('layouts.app')

{{--
    Reviews for you (donor proposals), from the journey the owner agreed on 16 Dec 2026:
    the proposals the GMU coordinator named you for, soonest first, each with its call, the
    round and a countdown to the end of its due day (red once late); then the reviews you
    have filed. It follows the seed grant reviewer pages (emerald) until the owner sends a
    design for it.
--}}

@php
    use App\Support\DonorLook;
    $soonest = $todo->first(fn ($r) => $r->due_on && ! $r->isLate());
    $lateCount = $todo->filter->isLate()->count();
@endphp

@section('title', 'Reviews for you')
@section('context', 'Donor funding · Reviews for you')
@section('topbar-colour', 'bg-emerald-700')
@section('own-flash', '1')

@section('content')
<div class="-mx-4 -mt-5 flex flex-col gap-2 bg-emerald-700 px-7 pb-[100px] pt-5 text-white lg:-mx-6 lg:-mt-6">
    <p class="text-[13px] text-emerald-200">{{ now()->format('l, j F Y') }}</p>
    <h1 class="text-[30px] font-semibold leading-tight tracking-[-0.025em] text-white">Reviews for you</h1>
    <p class="text-[15px] text-emerald-100">Donor proposals the GMU coordinator has asked you to review. The team reads your comments by review, never your name.</p>
</div>

<div class="-mt-[72px] flex flex-col gap-5">
    <div class="grid gap-4 md:grid-cols-3">
        <div class="flex flex-col gap-2.5 rounded-[14px] border p-5 shadow-lift {{ $todo->isNotEmpty() ? 'border-warn bg-warn text-amber-950' : 'border-border bg-card' }}">
            <span class="text-[13.5px] font-semibold">To do</span>
            <span class="text-[30px] font-semibold leading-tight tracking-[-0.02em] tabular-nums">{{ $todo->count() }}</span>
            <span class="text-[13px] {{ $todo->isNotEmpty() ? 'text-amber-900' : 'text-muted-foreground' }}">{{ $todo->isEmpty() ? 'Nothing is waiting on you' : str('Review')->plural($todo->count()) . ' waiting on you' }}</span>
        </div>
        @if($soonest || $lateCount)
            <div class="flex flex-col gap-2.5 rounded-[14px] border p-5 shadow-lift {{ $soonest ? 'border-border bg-card' : 'border-danger bg-danger text-white' }}">
                <span class="text-[13.5px] font-medium">{{ $soonest ? 'Soonest due' : 'Past the due date' }}</span>
                @if($soonest)
                    <x-countdown :to="$soonest->due_on->copy()->endOfDay()" done="!text-danger" class="text-[30px] font-semibold leading-tight tracking-[-0.02em] text-emerald-700" />
                    <span class="text-[13px] text-muted-foreground">{{ $soonest->proposal->reference() }} · due {{ DonorLook::date($soonest->due_on) }}, end of day EAT{{ $lateCount ? ' · ' . $lateCount . ' late' : '' }}</span>
                @else
                    <span class="font-mono text-[30px] font-semibold leading-tight tracking-[-0.02em] tabular-nums">00:00:00</span>
                    <span class="text-[13px] text-danger-soft">{{ $lateCount === 1 ? 'A review is' : $lateCount . ' reviews are' }} past the due date. File it, or say you can’t review it so GMU can name someone else.</span>
                @endif
            </div>
        @else
            <div class="flex flex-col gap-2.5 rounded-[14px] border border-border bg-card p-5 shadow-lift">
                <span class="text-[13.5px] font-medium">Soonest due</span>
                <span class="text-[30px] font-semibold leading-tight tracking-[-0.02em] text-muted-foreground">—</span>
                <span class="text-[13px] text-muted-foreground">Nothing is waiting on you</span>
            </div>
        @endif
        <div class="flex flex-col gap-2.5 rounded-[14px] border border-border bg-card p-5 shadow-lift">
            <span class="text-[13.5px] font-medium">Filed</span>
            <span class="text-[30px] font-semibold leading-tight tracking-[-0.02em] tabular-nums text-emerald-800">{{ $done->count() }}</span>
            <span class="text-[13px] text-muted-foreground">{{ str('Review')->plural($done->count()) }} you have filed, every round</span>
        </div>
    </div>

    @if(session('success'))
        <div role="status" x-data="{ shown: true }" x-show="shown" class="flex items-center gap-3 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3.5 text-emerald-800">
            <span class="grid size-[22px] shrink-0 place-items-center rounded-full bg-emerald-700 text-white"><x-icon name="check" class="size-3" /></span>
            <span class="flex-1 text-[13.5px] font-medium">{{ session('success') }}</span>
            <button type="button" @click="shown = false" class="text-[13px] font-medium hover:underline">Dismiss</button>
        </div>
    @endif

    <section class="overflow-hidden rounded-[14px] border border-border">
        <header class="border-b border-border bg-muted px-[18px] py-3"><h2 class="text-sm font-semibold">To do</h2><p class="text-[13px] text-muted-foreground">Soonest first</p></header>
        @if($todo->isEmpty())
            <div class="flex flex-col items-center gap-1.5 bg-card px-5 py-10 text-center">
                <span class="grid size-10 place-items-center rounded-xl bg-emerald-50 text-emerald-700"><x-icon name="check-circle" class="size-5" /></span>
                <p class="text-[14.5px] font-semibold">Nothing to review right now</p>
                <p class="text-[13px] text-muted-foreground">When the GMU coordinator names you for a proposal’s technical or budget review, it appears here with its due date, and you get an email.</p>
            </div>
        @else
            <ul class="bg-card">
                @foreach($todo as $r)
                    @php $p = $r->proposal; $late = $r->isLate(); $filed = $p->reviewEntries()->where(['round' => max(1, (int) $p->review_round), 'source' => $r->review_type, 'author_id' => auth()->id()])->exists(); @endphp
                    <li class="flex flex-wrap items-center gap-4 border-b border-gray-100 px-[18px] py-4 last:border-b-0">
                        <span x-data="{ late: @js($late) }" x-on:countdown-done="late = true"
                              class="w-[120px] shrink-0 rounded-[10px] px-2 py-2 text-center leading-none" :class="late ? 'bg-danger text-white' : 'bg-emerald-50 text-emerald-700'">
                            @if($r->due_on)
                                <x-countdown :to="$r->due_on->copy()->endOfDay()" class="block text-[15px] font-semibold" />
                            @else
                                <span class="block text-[15px] font-semibold">—</span>
                            @endif
                            <span class="mt-1 block text-[10.5px] font-medium uppercase tracking-[0.06em]" x-text="late ? 'Late' : 'Left'">{{ $late ? 'Late' : 'Left' }}</span>
                        </span>
                        <div class="flex min-w-0 flex-[1_1_300px] flex-col gap-[5px]">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="font-mono text-xs text-muted-foreground">{{ $p->reference() }}</span>
                                <span class="inline-flex h-[22px] items-center whitespace-nowrap rounded-md bg-gray-100 px-2 text-xs font-medium text-gray-700">{{ $r->trackName() }} · round {{ max(1, (int) $p->review_round) }}</span>
                                @if((int) $p->review_round > 1)<span class="inline-flex h-[22px] items-center whitespace-nowrap rounded-md bg-violet-50 px-2 text-xs font-medium text-violet-700">Revised</span>@endif
                            </div>
                            <p class="text-[14.5px] font-semibold leading-snug">{{ $p->title }}</p>
                            <p class="text-[13px] {{ $late ? 'text-danger-ink' : 'text-muted-foreground' }}">{{ collect([$p->fundingCall?->donor?->name, 'Lead PI ' . ($p->leadPi?->name ?? 'not set'), $r->due_on ? 'due ' . DonorLook::date($r->due_on) : null])->filter()->implode(' · ') }}</p>
                        </div>
                        <a href="{{ route('proposal-reviews.show', $p) }}" class="inline-flex h-9 shrink-0 items-center gap-1.5 rounded-[7px] bg-foreground px-3.5 text-[13px] font-medium text-white hover:bg-gray-800">{{ $filed ? 'Open your review' : 'Start review' }}</a>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    @if($done->isNotEmpty())
        <section class="overflow-hidden rounded-[14px] border border-border">
            <header class="border-b border-border bg-muted px-[18px] py-3"><h2 class="text-sm font-semibold">Filed</h2><p class="text-[13px] text-muted-foreground">Your reviews, latest first, and whether the coordinator has forwarded them to the team</p></header>
            <ul class="bg-card">
                @foreach($done as $entry)
                    @php [$said, $tone] = $entry->decisionLook(); @endphp
                    <li>
                        <a href="{{ route('proposal-reviews.show', $entry->proposal) }}" class="flex flex-wrap items-center gap-3 border-b border-gray-100 px-[18px] py-3 last:border-b-0 hover:bg-muted">
                            <span class="min-w-0 flex-1 leading-snug">
                                <span class="block truncate text-sm font-medium">{{ $entry->proposal?->title }}</span>
                                <span class="block text-[13px] text-muted-foreground"><span class="font-mono text-xs">{{ $entry->proposal?->reference() }}</span> · {{ $entry->sourceName() }} · round {{ $entry->round }}</span>
                            </span>
                            <x-badge :tone="$tone" dot>You said: {{ $said }}</x-badge>
                            <span class="text-[13px] text-muted-foreground">{{ $entry->proposal_forward_id ? 'Forwarded' : 'With the coordinator' }}</span>
                            <span class="w-[84px] text-right text-[13px] text-muted-foreground">{{ DonorLook::date($entry->created_at) }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
</div>
@endsection
