@extends('layouts.app')

{{--
    The Staff dashboard: what is happening in the grants portal, the same for every staff member
    whether or not they have applied (the owner, 22 Dec 2026). To the standard of the reviewer pages:
      the band says what is open and lays every closing date on one line;
      the call that closes first beside the person's own application, as a ring;
      every open call, seed grant and donor together, by date;
      how far each running seed grant call has come, in totals only;
      what is new, and the projects awarded.
    Their own applications, proposals and awards are on My grants. Data: App\Support\StaffDesk.
--}}

@php
    $first = $calls->first();
    $n = $calls->count();
    $parts = $calls->countBy('part');
    $name = \Illuminate\Support\Str::of($user->name)->replaceMatches('/^(Dr\.?|Prof\.?|Mr\.?|Ms\.?|Mrs\.?)\s+/i', '')->before(' ');
    $hour = (int) now()->format('G');
    $hello = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
    $own = $mine['shown']->first();
    $lanes = ['h-[78px]', 'h-[78px]', 'h-[112px]', 'h-[146px]'];
    $up = ['bottom-[26px]', 'bottom-[60px]', 'bottom-[94px]'];
@endphp

@section('title', 'Dashboard')
@section('context', 'Home · Dashboard')
@section('topbar-colour', 'bg-primary')

@section('content')
<div class="-mx-4 -mt-5 bg-primary px-7 pb-[104px] pt-6 text-white lg:-mx-6 lg:-mt-6">
    <p class="text-[13px] text-blue-100">{{ $hello }}, {{ $name }} · {{ now()->format('l, j F Y') }}</p>
    <h1 class="mt-1.5 text-[34px] font-semibold leading-[1.1] tracking-[-0.03em] text-white">{{ $n ? $n . ' ' . str('call')->plural($n) . ($n === 1 ? ' is' : ' are') . ' open' : 'No call is open right now' }}</h1>
    <p class="mt-2 text-[15px] text-blue-100">
        @if($n && $first['closes'])The first closes on {{ $first['closes']->format('j M Y') }}.@elseif($n)No closing date has been set yet.@elseNew calls appear here as soon as GMU opens them.@endif
    </p>

    {{-- Every closing date on one line, from today --}}
    @if($timeline)
        <div class="mt-5 max-md:hidden">
            <div class="relative {{ $lanes[min($timeline['rows'], 3)] }}">
                <span class="absolute inset-x-0 bottom-[21px] h-px bg-white/35" aria-hidden="true"></span>
                <span class="absolute bottom-0 left-0 text-[12px] text-blue-100" aria-hidden="true">Today</span>
                @foreach($timeline['months'] as [$month, $at])
                    <span class="absolute bottom-[17px] h-2 w-px bg-white/60" style="left: {{ $at }}%" aria-hidden="true"></span>
                    @if($at > 6)<span class="absolute bottom-0 -translate-x-1/2 text-[12px] text-blue-100" style="left: {{ min($at, 97) }}%" aria-hidden="true">{{ $month }}</span>@endif
                @endforeach
                @foreach($timeline['marks'] as $mark)
                    <a href="{{ $mark['url'] }}" title="{{ $mark['title'] }}, closes {{ $mark['closes']->format('j M Y') }}" aria-label="{{ $mark['title'] }}, closes {{ $mark['closes']->format('j M Y') }}"
                       class="absolute grid size-[30px] -translate-x-1/2 place-items-center rounded-full text-[13px] font-semibold tabular-nums shadow-xs ring-2 ring-primary transition-transform hover:z-10 hover:scale-110 focus-visible:ring-white {{ $up[min($mark['row'], 2)] }} {{ $mark['part'] === 'seed' ? 'bg-white text-blue-700' : 'bg-violet-200 text-violet-900' }}"
                       style="left: {{ $mark['at'] }}%">{{ $mark['closes']->format('j') }}</a>
                @endforeach
            </div>
            @if($parts->count() > 1)
                <p class="mt-3 flex flex-wrap gap-x-6 gap-y-1 text-[13px] text-blue-50">
                    <span class="flex items-center gap-2"><span class="size-2.5 rounded-full bg-white" aria-hidden="true"></span>NIMR internal grant <b class="font-semibold tabular-nums">{{ $parts['seed'] }}</b></span>
                    <span class="flex items-center gap-2"><span class="size-2.5 rounded-full bg-violet-200" aria-hidden="true"></span>Donor funding <b class="font-semibold tabular-nums">{{ $parts['donor'] }}</b></span>
                </p>
            @endif
        </div>
    @endif
</div>

<div class="-mt-[72px] flex flex-col gap-5">
    <div class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_320px]">
        {{-- The call that closes first, in the side panel’s deep blue so it is never overlooked (the owner, 22 Dec 2026: not in the call’s own colour) --}}
        @if($first)
            <a href="{{ $first['url'] }}" class="group flex flex-col justify-between gap-6 rounded-[18px] bg-office-panel px-6 py-6 text-white shadow-lift ring-1 ring-white/30 transition-shadow hover:shadow-pop">
                <span class="flex flex-col gap-2">
                    <span class="self-start rounded-md bg-white px-2 py-0.5 text-[12.5px] font-semibold text-office-panel">Closes first</span>
                    <span class="max-w-[52ch] text-balance text-[25px] font-semibold leading-[1.2] tracking-[-0.022em]">{{ $first['title'] }}</span>
                    <span class="flex flex-wrap items-center gap-x-3 gap-y-1 text-[13.5px] text-white/85"><span class="font-medium text-white">{{ $first['by'] }}</span>@if($first['money'])<span class="font-mono text-[13px]">{{ $first['money'] }}</span>@endif</span>
                    @if($first['about'])<span class="line-clamp-2 max-w-[72ch] text-[13.5px] leading-normal text-white/90">{{ $first['about'] }}</span>@endif
                </span>
                <span class="flex flex-wrap items-center justify-between gap-4">
                    @if($first['closes'])
                        <span class="flex flex-col gap-0.5"><x-countdown :to="$first['closes']" class="text-[28px] font-medium leading-none tracking-[-0.03em] text-white" /><span class="mt-1 text-[12.5px] text-white/85">{{ $first['what'] }} {{ $first['closes']->format('j M Y') }}</span></span>
                    @else<span></span>@endif
                    <span class="inline-flex h-11 items-center gap-2 rounded-xl bg-white px-5 text-[14.5px] font-semibold text-office-panel transition-colors group-hover:bg-white/90">Read the call<x-icon name="arrow-right" class="size-4 transition-transform group-hover:translate-x-0.5" /></span>
                </span>
            </a>
        @else
            <div class="flex flex-col justify-center gap-1.5 rounded-[18px] border border-border bg-card px-6 py-8 shadow-lift">
                <span class="mb-1 grid size-11 place-items-center rounded-xl bg-primary-soft text-primary"><x-icon name="megaphone" class="size-6" /></span>
                <p class="text-[20px] font-semibold tracking-[-0.02em]">Nothing to apply for yet</p>
                <p class="text-[13.5px] text-muted-foreground">GMU tells you here and by email when a call opens.</p>
            </div>
        @endif

        {{-- Their own, as a ring on the eight steps --}}
        @if($own)
            @php $step = $own['step'] + 1; $steps = $own['steps']; @endphp
            <a href="{{ $own['url'] }}" class="group flex items-center gap-5 rounded-[18px] border border-border bg-card px-6 py-6 shadow-lift transition-shadow hover:shadow-pop lg:flex-col lg:justify-center lg:gap-3.5 lg:text-center">
                <span class="relative block size-[108px] shrink-0">
                    <svg viewBox="0 0 36 36" class="size-full -rotate-90" aria-hidden="true">
                        @for($i = 0; $i < $steps; $i++)<circle cx="18" cy="18" r="15.5" fill="none" stroke-width="3.4" pathLength="100" stroke-dasharray="{{ 100 / $steps - 2.4 }} 100" stroke-dashoffset="-{{ $i * 100 / $steps }}" class="{{ $i + 1 < $step ? 'stroke-pass' : ($i + 1 === $step ? 'stroke-primary' : 'stroke-gray-200') }}" />@endfor
                    </svg>
                    <span class="absolute inset-0 flex flex-col items-center justify-center leading-none"><b class="text-[28px] font-semibold tracking-[-0.03em] tabular-nums">{{ $step }}</b><span class="mt-1 text-[11.5px] text-muted-foreground">of {{ $steps }}</span></span>
                </span>
                <span class="min-w-0 text-[13.5px] leading-snug text-muted-foreground">
                    <b class="block text-[15px] font-semibold text-foreground">Yours: {{ $own['status'] }}</b>
                    <span class="mt-0.5 line-clamp-2">{{ $own['title'] }}</span>
                    <span class="mt-2 inline-block rounded-md px-2 py-0.5 text-[12.5px] font-medium {{ $own['needs'] ? 'bg-warn-soft text-warn-ink' : 'bg-gray-100 text-gray-700' }}">{{ $own['next'] }}{{ $own['date'] ? ' ' . $own['date']->format('j M Y') : '' }}</span>
                    @if($mine['shown']->count() + $mine['more'] > 1)<span class="mt-1.5 block text-[12.5px]">and {{ $mine['shown']->count() + $mine['more'] - 1 }} more on My grants</span>@endif
                </span>
            </a>
        @elseif($donor)
            {{-- Donor calls start with what staff see and hear: a way to tell GMU --}}
            <a href="{{ route('donor.tell') }}" class="group flex flex-col items-start justify-center gap-1.5 rounded-[18px] border border-border bg-card px-6 py-6 shadow-lift transition-shadow hover:shadow-pop">
                <span class="mb-1 grid size-11 place-items-center rounded-xl bg-violet-100 text-violet-700"><x-icon name="globe" class="size-6" /></span>
                <b class="text-[18px] font-semibold tracking-[-0.015em]">Seen a call that isn’t here?</b>
                <span class="text-[14px] leading-snug text-muted-foreground">Send GMU the link, or tell us you are in a consortium.</span>
                <span class="mt-1.5 inline-flex items-center gap-1 text-[14px] font-semibold text-primary group-hover:underline">Tell GMU about it<x-icon name="arrow-right" class="size-3.5" /></span>
            </a>
        @else
            <a href="{{ route('seed.calls.index') }}" class="group flex flex-col items-start justify-center gap-1.5 rounded-[18px] border border-border bg-card px-6 py-6 shadow-lift transition-shadow hover:shadow-pop">
                <span class="mb-1 grid size-11 place-items-center rounded-xl bg-primary-soft text-primary"><x-icon name="file-text" class="size-6" /></span>
                <b class="text-[16px] font-semibold tracking-[-0.01em]">You have no application running</b>
                <span class="text-[13.5px] leading-snug text-muted-foreground">An internal grant starts with a short concept note.</span>
                <span class="mt-1.5 inline-flex items-center gap-1 text-[13.5px] font-medium text-primary group-hover:underline">See the internal grant calls<x-icon name="arrow-right" class="size-3.5" /></span>
            </a>
        @endif
    </div>

    @if($donor && $own)
        <a href="{{ route('donor.tell') }}" class="group flex flex-wrap items-center gap-x-4 gap-y-2 rounded-[16px] border border-border bg-card px-5 py-4 transition-colors hover:bg-muted">
            <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-violet-100 text-violet-700"><x-icon name="globe" class="size-5" /></span>
            <span class="min-w-0 flex-[1_1_260px]"><b class="block text-[15.5px] font-semibold tracking-[-0.01em]">Seen a call that isn’t here?</b><span class="text-[14px] text-muted-foreground">Send GMU the link, or tell us you are in a consortium.</span></span>
            <span class="inline-flex items-center gap-1 text-[14px] font-semibold text-primary group-hover:underline">Tell GMU about it<x-icon name="arrow-right" class="size-3.5" /></span>
        </a>
    @endif

    {{-- Every open call, by date --}}
    @if($n > 1)
        <section aria-labelledby="open-title" x-data="{ part: 'all', all: false }" class="rounded-[16px] border border-border">
            <header class="flex flex-wrap items-center justify-between gap-x-6 gap-y-3 rounded-t-[15px] border-b border-border bg-muted px-5 py-3.5">
                <div><h2 id="open-title" class="text-[17px] font-semibold tracking-[-0.015em]">Open calls</h2><p class="mt-0.5 text-[13px] text-muted-foreground">The first to close comes first</p></div>
                @if($parts->count() > 1)
                    <div class="flex gap-0.5 rounded-[10px] bg-gray-200/70 p-[3px]" role="group" aria-label="Show calls">
                        @foreach(['all' => ['All', $n], 'seed' => ['Internal grant', $parts['seed']], 'donor' => ['Donor', $parts['donor']]] as $key => [$label, $count])
                            <button type="button" x-on:click="part = '{{ $key }}'" :aria-pressed="part === '{{ $key }}'" :class="part === '{{ $key }}' ? 'bg-card text-foreground shadow-xs' : 'text-gray-600 hover:text-foreground'" class="inline-flex h-8 items-center gap-1.5 rounded-[8px] px-3 text-[13px] font-medium">{{ $label }}<span class="text-[12px] tabular-nums text-muted-foreground">{{ $count }}</span></button>
                        @endforeach
                    </div>
                @endif
            </header>
            <ul class="grid gap-3 rounded-b-[15px] bg-card p-4 md:grid-cols-2">
                @foreach($calls as $i => $call)
                    <li x-show="part === '{{ $call['part'] }}' || (part === 'all' && (all || {{ $i }} < 6))" @if($i >= 6) x-cloak @endif>
                        <x-call-row :call="$call" />
                    </li>
                @endforeach
            </ul>
            @if($n > 6)
                <div class="-mt-1 px-4 pb-4" x-show="part === 'all'"><button type="button" x-on:click="all = ! all" class="inline-flex h-9 w-full items-center justify-center rounded-[10px] border border-input text-[13.5px] font-medium hover:bg-muted" x-text="all ? 'Show fewer' : 'Show all {{ $n }} calls'">Show all {{ $n }} calls</button></div>
            @endif
        </section>
    @endif

    <div class="grid items-start gap-5 {{ $standing->isNotEmpty() && $news->isNotEmpty() ? 'lg:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)]' : '' }}">
        {{-- How far each running call has come: totals only --}}
        @if($standing->isNotEmpty())
            <section aria-labelledby="far-title" class="overflow-hidden rounded-[16px] border border-border">
                <header class="border-b border-border bg-muted px-5 py-3.5"><h2 id="far-title" class="text-[17px] font-semibold tracking-[-0.015em]">How far the internal grants have come</h2><p class="mt-0.5 text-[13px] text-muted-foreground">Concept notes in each open call</p></header>
                @foreach($standing as $row)
                    @php $cells = [['Being decided', $row['deciding'], 'bg-review', 'text-review-ink'], ['Shortlisted', $row['shortlisted'], 'bg-primary', 'text-blue-700'], ['Not taken forward', $row['out'], 'bg-gray-300', 'text-gray-600']]; @endphp
                    <div class="bg-card px-5 py-5 {{ $loop->last ? '' : 'border-b border-border' }}">
                        <div class="flex flex-wrap items-end justify-between gap-x-6 gap-y-2">
                            <a href="{{ route('seed.calls.show', $row['call']) }}" class="max-w-[34ch] text-balance text-[14.5px] font-semibold leading-snug hover:text-primary">{{ $row['call']->title }}</a>
                            <p class="flex items-baseline gap-1.5 leading-none"><b class="text-[30px] font-semibold tracking-[-0.035em] tabular-nums">{{ $row['received'] }}</b><span class="text-[13px] text-muted-foreground">received</span></p>
                        </div>
                        <div class="mt-3.5 flex h-4 gap-[3px]" aria-hidden="true">@foreach($cells as [, $count, $fill])@if($count)<span class="rounded-[5px] {{ $fill }}" style="width: {{ $count / $row['received'] * 100 }}%"></span>@endif @endforeach</div>
                        <dl class="mt-3 grid grid-cols-3 gap-3">
                            @foreach($cells as [$label, $count, $fill, $ink])<div class="flex flex-col-reverse justify-end"><dt class="flex items-center gap-1.5 text-[12.5px] text-muted-foreground"><span class="size-2 shrink-0 rounded-full {{ $fill }}" aria-hidden="true"></span>{{ $label }}</dt><dd class="text-[19px] font-semibold tracking-[-0.02em] tabular-nums {{ $ink }}">{{ $count }}</dd></div>@endforeach
                        </dl>
                    </div>
                @endforeach
            </section>
        @endif

        @if($news->isNotEmpty())
            <section aria-labelledby="news-title" class="overflow-hidden rounded-[16px] border border-border">
                <header class="border-b border-border bg-muted px-5 py-3.5"><h2 id="news-title" class="text-[17px] font-semibold tracking-[-0.015em]">What’s new</h2><p class="mt-0.5 text-[13px] text-muted-foreground">In the last two months</p></header>
                <ol class="bg-card px-5 py-2">
                    @foreach($news as [$icon, $words, $detail, $date, $url])
                        <li class="flex gap-3.5 py-3 {{ $loop->last ? '' : 'border-b border-gray-100' }}">
                            <span class="grid size-9 shrink-0 place-items-center rounded-[10px] {{ $icon === 'globe' ? 'bg-violet-100 text-violet-700' : ($icon === 'award' ? 'bg-award-soft text-award-ink' : 'bg-blue-100 text-blue-700') }}"><x-icon :name="$icon" class="size-[18px]" /></span>
                            <span class="min-w-0 flex-1 leading-snug">@if($url)<a href="{{ $url }}" class="text-[13.5px] font-semibold hover:text-primary">{{ $words }}</a>@else<span class="text-[13.5px] font-semibold">{{ $words }}</span>@endif<span class="mt-0.5 block text-[12.5px] text-muted-foreground">{{ $detail }}</span></span>
                            <span class="shrink-0 pt-0.5 text-[12px] text-muted-foreground">{{ $date->format('j M') }}</span>
                        </li>
                    @endforeach
                </ol>
            </section>
        @endif
    </div>

    @if($funded->isNotEmpty())
        <section aria-labelledby="funded-title">
            <h2 id="funded-title" class="text-[17px] font-semibold tracking-[-0.015em]">Projects awarded</h2>
            <p class="mt-0.5 text-[13px] text-muted-foreground">Internal grants and donor awards with a signed agreement, the latest first</p>
            <ul class="mt-3 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                @foreach($funded as $project)
                    <li class="{{ $project['hue'] }} flex flex-col justify-between gap-5 rounded-[16px] bg-tint-ink p-5 text-white">
                        <span class="flex flex-col gap-2"><span class="text-[12.5px] text-white/80">{{ $project['by'] }}</span><b class="text-balance text-[16px] font-semibold leading-snug tracking-[-0.01em]">{{ $project['title'] }}</b></span>
                        <span class="text-[13px] leading-snug"><span class="block font-medium">{{ $project['lead'] }}</span><span class="block text-white/80">{{ $project['centre'] }}</span></span>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
</div>
@endsection
