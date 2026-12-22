@extends('layouts.app')

{{--
    Releasing a call's concept note results (the owner, 22 Dec 2026). GMU sees who is shortlisted and
    who is not, reads the exact letter each one gets, sets the day full proposals are due, and tells
    everyone at once. The DRCP and the Director General get a copy, for information. Until the results
    can go out it says what is missing. Expects what ShortlistController::release gives.
--}}

@php
    use App\Http\Controllers\SeedGrant\ShortlistController as C;
    use App\Support\SeedGrant as S;
    $blocked = $list->blocked();
    $told = $in->count() + $out->count();
    $many = fn ($n, $what) => $n . ' ' . str($what)->plural($n);
    $rank = route('seed.ranking', ['call' => $call->id, 'stage' => 'concept']);
    // A letter paragraph, with the deadline filled in as GMU picks it.
    $say = fn (string $text) => str_replace(e(C::DUE), '<b class="font-semibold" x-text="due ? words : \'the day you set\'"></b>', e($text));
    $groups = array_filter(['Shortlisted' => $in, 'Not shortlisted' => $out], fn ($rows) => $rows->isNotEmpty());
    $old = old('proposal_deadline', $due);
@endphp

@section('title', 'Release the results')
@section('context', 'Grants · Ranking · ' . $call->code . ' · Results')
@section('topbar-colour', 'bg-office')

@section('content')
<div x-data="release(@js(['due' => $old, 'today' => today()->toDateString()]))" class="{{ $call->tintClass() }}">
    <div class="-mx-4 -mt-5 flex flex-wrap items-start justify-between gap-5 bg-office px-7 pb-[92px] pt-5 text-white lg:-mx-6 lg:-mt-6">
        <div class="flex min-w-0 flex-1 basis-[420px] flex-col gap-2">
            <h1 class="text-balance text-[30px] font-semibold leading-tight tracking-[-0.025em] text-white">{{ $blocked ? 'The shortlist so far' : 'Release the concept note results' }}</h1>
            <p class="max-w-[72ch] text-pretty text-[15px] text-office-bright">{{ $blocked ?? 'Nobody has been told yet. Check the two lists, set the day full proposals are due, then tell everyone at once.' }}</p>
        </div>
        <a href="{{ $rank }}" class="inline-flex h-9 items-center gap-2 rounded-lg border border-office-line bg-office-deep px-3 text-[13px] font-medium text-white hover:bg-office-line"><x-icon name="arrow-left" class="size-4" />Back to the ranking</a>
    </div>

    <div class="-mt-[68px] grid items-start gap-4 xl:grid-cols-[minmax(0,1fr)_380px]">
        <div class="flex min-w-0 flex-col gap-4">
            {{-- In screening or with reviewers --}}
            @if($list->open->isNotEmpty())
                <section class="overflow-clip rounded-2xl bg-card shadow-lift ring-1 ring-border">
                    <header class="flex flex-wrap items-center justify-between gap-2 border-b border-warn-line bg-warn-soft px-5 py-3.5"><h2 class="text-[15px] font-semibold text-warn-ink">Not fully reviewed <span class="tabular-nums">{{ $list->open->count() }}</span></h2><a href="{{ $rank }}" class="text-[13px] font-medium text-warn-ink hover:underline">See them on the ranking</a></header>
                    <ul class="divide-y divide-gray-100">
                        @foreach($list->open as $a)
                            <li class="flex flex-wrap items-center gap-x-4 gap-y-1 px-5 py-3"><a href="{{ $a->gmuUrl() }}" class="min-w-0 flex-1 basis-[260px] text-[14px] font-medium leading-snug hover:underline">{{ $a->title ?: 'Untitled' }}</a><span class="text-[12.5px] text-muted-foreground">{{ $a->pi->name }}</span>@include('seed.partials.status', ['application' => $a])</li>
                        @endforeach
                    </ul>
                </section>
            @endif

            @forelse($groups as $title => $rows)
                @php $yes = $title === 'Shortlisted'; @endphp
                <section class="overflow-clip rounded-2xl bg-card shadow-lift ring-1 ring-border" aria-label="{{ $title }}">
                    <header class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 border-b border-border bg-muted px-5 py-3.5">
                        <h2 class="flex items-center gap-2.5 text-[15px] font-semibold"><span class="size-2.5 rounded-full {{ $yes ? 'bg-ok' : 'bg-danger' }}" aria-hidden="true"></span>{{ $title }} <span class="tabular-nums text-muted-foreground">{{ $rows->count() }}</span></h2>
                        @if($yes)<p class="text-[13px] text-muted-foreground">They ask for {{ S::tzs($asked) }}{{ ($stand = \App\Support\CallMoney::standing($call, (int) $asked)) ? ': ' . $stand : '' }}</p>
                        @elseif($list->rest->isNotEmpty())<p class="text-[13px] text-muted-foreground">Includes the {{ $many($list->rest->count(), 'note') }} you did not pick</p>@endif
                    </header>
                    <ul class="divide-y divide-gray-100">
                        @foreach($rows as $row)
                            @php $a = $row['application']; [$headline, $letter] = $row['letter']; @endphp
                            <li x-data="{ open: false }" :class="open && 'bg-gray-50'">
                                <div class="flex flex-wrap items-center gap-x-4 gap-y-2 px-5 py-3.5">
                                    <span class="w-7 shrink-0 text-center text-[17px] font-semibold tabular-nums {{ $row['rank'] ? '' : 'text-subtle' }}" @if($row['rank']) title="Ranked {{ $row['rank'] }}" @endif>{{ $row['rank'] ?? '–' }}</span>
                                    <div class="min-w-0 flex-1 basis-[260px]">
                                        <p class="text-pretty text-[14px] font-medium leading-snug">{{ $a->title }}</p>
                                        <p class="mt-0.5 text-[12.5px] text-muted-foreground">{{ collect([$a->pi->name, $a->pi->research_center])->filter()->implode(' · ') }}</p>
                                        @if(! $row['picked'])
                                            @if(! $row['marked'])<p class="mt-0.5 text-[12.5px] font-medium text-warn-ink">Mentorship is not marked, so it has no rank</p>
                                            @elseif($row['rank'] && $lowest && $row['rank'] < $lowest)<p class="mt-0.5 text-[12.5px] font-medium">Not picked, but ranked above a shortlisted note</p>@endif
                                        @endif
                                    </div>
                                    <span class="w-10 shrink-0 text-right text-[14px] font-semibold tabular-nums">{{ $row['score'] === null ? '–' : S::trimNumber($row['score']) }}</span>
                                    <div class="flex shrink-0 gap-1.5">
                                        <x-button x-on:click="open = ! open" x-bind:aria-expanded="open" icon="mail"><span x-text="open ? 'Close email' : 'Read email'">Read email</span></x-button>
                                        <x-button variant="ghost" :href="$rank . '&open=' . $a->id">Change</x-button>
                                    </div>
                                </div>
                                <div x-show="open" x-cloak class="px-5 pb-5 sm:pl-16">
                                    <article class="max-w-[68ch] overflow-hidden rounded-xl bg-card ring-1 ring-border">
                                        <header class="bg-foreground px-5 py-4 text-white"><p class="text-[12.5px] text-white/70">To {{ $a->pi->email }}</p><h3 class="mt-1 text-[17px] font-semibold leading-snug text-white">{{ $headline }}</h3></header>
                                        <div class="flex flex-col gap-3 px-5 py-4 text-[14px] leading-relaxed text-gray-800">
                                            <p>Dear {{ $a->pi->name }},</p>
                                            @foreach($letter as $paragraph)<p class="whitespace-pre-line text-pretty">{!! $say($paragraph) !!}</p>@endforeach
                                            <p class="text-[13px] text-muted-foreground">The button opens their application{{ $row['comments'] ? ', where the reviewers’ comments are shown by letter, never by name' : '' }}.</p>
                                            <p class="whitespace-pre-line">{{ \App\Support\ResultLetter::CLOSING }}</p>
                                        </div>
                                    </article>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @empty
                <section class="rounded-2xl bg-card px-6 py-14 text-center shadow-lift ring-1 ring-border">
                    <span class="mx-auto grid size-12 place-items-center rounded-2xl bg-office-soft text-office"><x-icon name="list-ordered" class="size-5" /></span>
                    <p class="mt-4 text-[16px] font-semibold">Nothing to pick from yet</p>
                    <p class="mx-auto mt-1 max-w-[52ch] text-[13.5px] text-muted-foreground">Notes appear here once both reviews are in. You pick the shortlisted ones on the ranking.</p>
                </section>
            @endforelse
        </div>

        {{-- The release itself --}}
        <aside class="flex flex-col gap-4 xl:sticky xl:top-16">
            @if($blocked)
                <section class="rounded-2xl bg-card px-5 py-5 shadow-lift ring-1 ring-border">
                    <h2 class="flex items-center gap-2 text-[15px] font-semibold"><x-icon name="lock" class="size-4 text-muted-foreground" />Not ready to release</h2>
                    <p class="mt-1.5 text-pretty text-[13.5px] text-gray-700">Once every note is reviewed and the shortlist is picked, you set the day full proposals are due here and tell everyone at once. Until then you can change who is shortlisted.</p>
                </section>
            @else
                <form method="POST" action="{{ route('seed.shortlist.release', $call) }}" class="overflow-clip rounded-2xl bg-card shadow-lift ring-1 ring-border" x-on:submit="if (needs && ! ok) { $event.preventDefault(); asked = true; sure = false; $refs.due.focus() }" x-init="needs = {{ $in->isNotEmpty() ? 'true' : 'false' }}">
                    @csrf
                    @if($in->isNotEmpty())
                        <div class="border-b border-border px-5 py-5">
                            <label for="proposal_deadline" class="text-[15px] font-semibold">Full proposals are due</label>
                            <p class="mt-1 text-[13px] text-muted-foreground">{{ $due ? 'This is the date in the call. Keep it or change it.' : 'The call has no date that leaves time to write. Set one.' }}</p>
                            <input type="date" id="proposal_deadline" name="proposal_deadline" x-model="due" x-ref="due" x-on:change="sure = false" min="{{ today()->addDay()->toDateString() }}" value="{{ $old }}" required class="input mt-3 h-11 text-[15px]" :class="asked && ! ok && 'border-danger'">
                            <p class="mt-2 text-[13px]" :class="ok ? 'text-gray-700' : 'font-medium text-danger-ink'" x-text="ok ? days + (days === 1 ? ' day' : ' days') + ' to write. It closes at the end of that day.' : 'Choose a day after today.'"></p>
                        </div>
                    @endif
                    <div class="border-b border-border px-5 py-4">
                        <h2 class="text-[13.5px] font-semibold">Who is told</h2>
                        <ul class="mt-2.5 flex flex-col gap-2.5 text-[13.5px] leading-snug text-gray-800">
                            @if($in->isNotEmpty())<li class="flex gap-2.5"><x-icon name="mail" class="mt-0.5 size-4 shrink-0 text-ok" /><span><b class="font-semibold">{{ $many($in->count(), 'applicant') }}</b>: congratulations, the invitation and the due date</span></li>@endif
                            @if($out->isNotEmpty())<li class="flex gap-2.5"><x-icon name="mail" class="mt-0.5 size-4 shrink-0 text-danger" /><span><b class="font-semibold">{{ $many($out->count(), 'applicant') }}</b>: not shortlisted, with thanks and an invitation to apply again</span></li>@endif
                            <li class="flex gap-2.5"><x-icon name="eye" class="mt-0.5 size-4 shrink-0 text-indigo-700" /><span>@if($leaders->isEmpty())Nobody holds the DRCP or Director General role, so no copy is sent @else<b class="font-semibold">{{ $leaders->pluck('name')->join(', ', ' and ') }}</b>: a copy of the shortlist, for information only @endif</span></li>
                        </ul>
                        @if($list->correcting->isNotEmpty())
                            <p class="mt-3 text-[13px] text-warn-ink">{{ $many($list->correcting->count(), 'note') }} sent back for correction {{ $list->correcting->count() === 1 ? 'has' : 'have' }} not returned, so {{ $list->correcting->count() === 1 ? 'that applicant is' : 'those applicants are' }} not told anything now.</p>
                        @endif
                    </div>
                    <div class="px-5 py-5">
                        <button type="button" x-show="! sure" x-on:click="asked = true; if (! needs || ok) sure = true; else $refs.due.focus()" class="inline-flex h-11 w-full items-center justify-center gap-2 rounded-xl bg-office px-5 text-[14.5px] font-semibold text-white hover:bg-office-deep"><x-icon name="send" class="size-4" />Release the results</button>
                        <div x-show="sure" x-cloak class="flex flex-col gap-3">
                            <p class="text-pretty text-[13.5px] text-gray-800">{{ $many($told, 'applicant') }} will be emailed now{{ $in->isNotEmpty() ? ', with full proposals due' : '.' }} @if($in->isNotEmpty())<b class="font-semibold" x-text="words + '.'"></b> @endif The decisions can’t be changed afterwards.</p>
                            <div class="flex gap-2">
                                <x-button type="submit" variant="primary" size="lg" class="flex-1">Yes, tell everyone</x-button>
                                <x-button size="lg" x-on:click="sure = false">Not yet</x-button>
                            </div>
                        </div>
                    </div>
                </form>
            @endif
        </aside>
    </div>
</div>
@endsection
