@extends('layouts.app')

{{--
    My reviews: the one to open next (the least time left) beside how many are done; then every
    review to do, with how far each has come and the reviewer's choice of order; and how reviews are scored, for each call they work in. What they
    have submitted is on its own page, Reviewed (seed/reviews-done).
    The owner asked for a page reviewers are glad to open, as they have many to read (21 Dec 2026).
--}}

@php
    use App\Support\SeedGrant as S;
    use App\Support\SeedNav;
    use App\Http\Controllers\SeedGrant\ReviewsController;
    use App\Services\SeedGrant\Workflow as W;
    // A concept note counts down its own 48 hours; a full proposal has its round's due date (end of that day).
    $clockOf = fn ($a) => $a->stage === 'concept' ? $a->due_at : null;
    $dueOf = fn ($a) => ReviewsController::endsAt($a);
    $todo = $todo->sortBy(fn ($a) => $dueOf($a)?->timestamp ?? PHP_INT_MAX)->values();
    // A draft in the open round, and how far its marks have come: [marked, asked].
    $draftOf = fn ($a) => $a->application->openRound($a->stage)?->reviews->firstWhere('seed_reviewer_assignment_id', $a->id);
    $marksOf = function ($a) use ($draftOf) {
        $asked = $a->stage === 'concept' ? count($a->application->call->form()->conceptQuestions()) : 0;
        $marked = $asked ? count(array_filter($draftOf($a)?->question_scores ?? [], fn ($m) => $m !== null)) : 0;
        return $marked ? [$marked, $asked] : null;
    };
    $first = $todo->first();   // the least time left, however the list below is sorted
    $minutesOf = fn ($a) => $a->stage !== 'concept' ? null
        : max(1, (int) round(collect(array_keys($a->application->call->form()->sections('concept')))->sum(fn ($k) => S::wordCount($a->application->sectionText('concept', $k))) / 200));
    // The ways to order the list; equal ones fall back on the least time left.
    $orders = array_filter([
        'time'     => ['Least time left', 'The first to run out of time'],
        'finished' => ['Nearly finished', 'The most answers marked'],
        'short'    => ['Quickest to read', 'The shortest note'],
        'newest'   => ['Newest', 'The last one GMU sent you'],
        'title'    => ['Title, A to Z', 'To find one you remember'],
        'call'     => $todo->pluck('application.seed_call_id')->unique()->count() > 1 ? ['Call', 'Notes of the same call together'] : null,
    ]);
    $sorted = [
        'time'     => $todo,
        'finished' => $todo->sortByDesc(fn ($a) => ($m = $marksOf($a)) ? $m[0] / $m[1] : ($draftOf($a) ? 0.01 : 0)),
        'short'    => $todo->sortBy(fn ($a) => $minutesOf($a) ?? PHP_INT_MAX),
        'newest'   => $todo->sortByDesc(fn ($a) => ($a->sent_at ?? $a->application->openRound($a->stage)?->created_at ?? $a->created_at)?->timestamp),
        // A title still hidden from them sorts last, so its place says nothing about it.
        'title'    => $todo->sortBy(fn ($a) => $a->coi_status === 'pending' ? '~' : mb_strtolower($a->application->title)),
        'call'     => $todo->sortBy(fn ($a) => $a->application->call->code),
    ];
    $sort = isset($orders[request('sort')]) ? request('sort') : 'time';
    $list = $sorted[$sort]->values();
    $places = array_map(fn ($order) => $order->pluck('id')->flip(), array_intersect_key($sorted, $orders));
    // How far each has come, named as in the side panel.
    $progress = $todo->mapWithKeys(fn ($a) => [$a->id => SeedNav::progress($a)]);
    $counts = $progress->countBy();
    $views = array_filter(['all' => ['All', $todo->count()], 'marked' => ['Marked, not submitted', $counts['marked'] ?? 0],
        'started' => ['Started', $counts['started'] ?? 0], 'new' => ['Not started', $counts['new'] ?? 0]], fn ($v) => $v[1] > 0);
    $show = isset($views[request('show')]) ? request('show') : 'all';
    // Each criterion's colour, as on the marking page.
    $colours = ['relevance' => 'bg-blue-600', 'science' => 'bg-violet-600', 'feasibility' => 'bg-sky-600', 'impact' => 'bg-pink-600', 'development' => 'bg-emerald-600', 'innovation' => 'bg-indigo-600'];
@endphp

@section('title', 'My reviews')
@section('context', 'Review panel · My reviews')
@section('topbar-colour', 'bg-emerald-700')
@section('own-flash', '1')

@section('content')
<div class="-mx-4 -mt-5 flex flex-col gap-2 bg-emerald-700 px-7 pb-[100px] pt-5 text-white lg:-mx-6 lg:-mt-6">
    <p class="text-[13px] text-emerald-200">{{ now()->format('l, j F Y') }}</p>
    <h1 class="text-[30px] font-semibold leading-tight tracking-[-0.025em] text-white">My reviews</h1>
    <p class="text-[15px] text-emerald-100">You review anonymously. Applicants read your comments, never your name.</p>
    @if($agreedAt = auth()->user()->reviewer_agreed_at)<p class="flex items-center gap-1.5 text-[13px] text-emerald-200"><x-icon name="check" class="size-3.5" />Reviewer declaration agreed {{ $agreedAt->format('j M Y H:i') }}</p>@endif
</div>

<div class="-mt-[72px] flex flex-col gap-5" x-data x-on:countdown-done.window="setTimeout(() => window.location.reload(), 1200)">
    {{-- What to open next, and how far they have come --}}
    <div class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_300px]">
        @if($first)
            @php
                $app = $first->application;
                $firstDraft = $draftOf($first);
                $firstMarks = $marksOf($first);
                $isNote = $first->stage === 'concept';
                $hidden = $first->coi_status === 'pending';
                $read = $minutesOf($first);
            @endphp
            <a href="{{ route('seed.reviews.show', $first) }}" class="group flex flex-col justify-between gap-6 rounded-[18px] border border-border bg-card px-6 py-6 shadow-lift transition-shadow hover:shadow-pop">
                <span class="flex flex-col gap-2">
                    <span class="text-[13px] font-medium text-emerald-800">{{ $firstDraft ? 'Finish this one next' : 'Up next' }}</span>
                    <span class="max-w-[60ch] text-balance text-[23px] font-semibold leading-[1.22] tracking-[-0.02em]">{{ $hidden ? 'Title hidden until you declare your interests' : $app->title }}</span>
                    <span class="flex flex-wrap items-center gap-x-3 gap-y-1 text-[13px] text-muted-foreground">
                        <span class="font-mono text-xs">{{ $app->reference }}</span>
                        <span>{{ $isNote ? 'Concept note' : 'Full proposal' }}</span>
                        @if($read)<span>About {{ $read }} min to read</span>@endif
                    </span>
                </span>
                <span class="flex flex-wrap items-center justify-between gap-4">
                    @if($firstMarks)
                        <span class="flex min-w-[200px] max-w-[360px] flex-1 flex-col gap-1.5"><span class="text-[12.5px] text-muted-foreground"><b class="font-semibold text-foreground">{{ $firstMarks[0] }}</b> of {{ $firstMarks[1] }} answers marked</span><span class="h-1.5 overflow-hidden rounded-full bg-gray-100"><span class="block h-full rounded-full bg-emerald-600" style="width: {{ $firstMarks[0] / $firstMarks[1] * 100 }}%"></span></span></span>
                    @elseif($clockOf($first))
                        <span class="text-[13px] text-muted-foreground">{{ $first->timeIsUp() ? 'Time ended ' . $first->due_at->format('j M Y H:i') . ' EAT. You can still submit' : 'Until ' . $first->due_at->format('j M Y H:i') . ' EAT' }}</span>
                    @elseif($dueOf($first))
                        <span class="text-[13px] text-muted-foreground">Due {{ $dueOf($first)->format('j M Y') }}</span>
                    @else<span></span>@endif
                    <span class="inline-flex h-11 items-center gap-2 rounded-xl bg-emerald-700 px-5 text-[14.5px] font-semibold text-white transition-colors group-hover:bg-emerald-800">{{ $hidden ? 'Declare' : ($firstDraft ? 'Continue review' : 'Start review') }}<x-icon name="arrow-right" class="size-4 transition-transform group-hover:translate-x-0.5" /></span>
                </span>
            </a>
        @else
            <div class="flex flex-col justify-center gap-1.5 rounded-[18px] border border-border bg-card px-6 py-8 shadow-lift">
                <span class="mb-1 grid size-11 place-items-center rounded-xl bg-emerald-50 text-emerald-700"><x-icon name="check-circle" class="size-6" /></span>
                <p class="text-[20px] font-semibold tracking-[-0.02em]">{{ $done->isNotEmpty() ? 'You have reviewed everything' : 'Nothing to review right now' }}</p>
                <p class="text-[13.5px] text-muted-foreground">When GMU sends you something to review, it appears here.</p>
            </div>
        @endif

        {{-- Done so far, as a ring --}}
        @php $all = $todo->count() + $done->count(); @endphp
        <div class="flex items-center gap-5 rounded-[18px] border border-border bg-card px-6 py-6 shadow-lift lg:flex-col lg:justify-center lg:gap-3.5 lg:text-center">
            <div class="relative size-[112px] shrink-0">
                <svg viewBox="0 0 36 36" class="size-full -rotate-90" aria-hidden="true">
                    <circle cx="18" cy="18" r="15.5" fill="none" stroke-width="3.2" class="stroke-gray-100" />
                    @if($done->isNotEmpty())<circle cx="18" cy="18" r="15.5" fill="none" stroke-width="3.2" stroke-linecap="round" pathLength="100" stroke-dasharray="{{ round($done->count() / $all * 100, 1) }} 100" class="stroke-emerald-600" />@endif
                </svg>
                <span class="absolute inset-0 grid place-items-center text-[30px] font-semibold tracking-[-0.03em] tabular-nums">{{ $done->count() }}</span>
            </div>
            <p class="text-[13.5px] leading-snug text-muted-foreground"><b class="block text-[14.5px] font-semibold text-foreground">{{ $done->count() }} of {{ $all }} reviewed</b>{{ $todo->isEmpty() ? 'Nothing is waiting on you' : $todo->count() . ' still to do' }}@if($done->isNotEmpty())<a href="{{ route('seed.reviews.done') }}" class="mt-2 inline-flex items-center gap-1 font-medium text-emerald-700 hover:underline lg:flex lg:justify-center">See what you reviewed<x-icon name="arrow-right" class="size-3.5" /></a>@endif</p>
        </div>
    </div>

    @if(session('ended'))
        <x-alert tone="warn" title="Your time on that note ended">{{ session('ended') }}</x-alert>
    @endif
    @if(session('success'))
        <div role="status" x-data="{ shown: true }" x-show="shown" class="flex items-center gap-3 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3.5 text-emerald-800">
            <span class="grid size-[22px] shrink-0 place-items-center rounded-full bg-emerald-700 text-white"><x-icon name="check" class="size-3" /></span>
            <span class="flex-1 text-[13.5px] font-medium">{{ session('success') }}</span>
            <button type="button" @click="shown = false" class="text-[13px] font-medium hover:underline">Dismiss</button>
        </div>
    @endif

    <div class="flex flex-wrap items-start gap-5">
        <div class="flex min-w-0 flex-[1_1_600px] flex-col gap-5">
            {{-- To do --}}
            @if($todo->isNotEmpty())
            <section class="rounded-[14px] border border-border" x-data="reviewList('{{ $sort }}', '{{ $show }}')">
                {{-- What it is and its order, then how far each has come, as tabs on the list's edge --}}
                <header class="rounded-t-[13px] border-b border-border bg-muted px-[18px] pt-4 {{ count($views) > 2 ? '' : 'pb-4' }}">
                    <div class="flex flex-wrap items-center justify-between gap-x-6 gap-y-3">
                        <div class="min-w-0"><h2 class="text-[17px] font-semibold tracking-[-0.015em]">To do</h2>@if($todo->contains('stage', 'concept'))<p class="mt-0.5 text-[13px] text-muted-foreground">You have {{ W::REVIEW_HOURS }} hours for a concept note. After that you can still submit</p>@endif</div>
                        @if($todo->count() > 1)
                            <div class="relative" x-on:click.outside="open = false" x-on:keydown.escape="if (open) { open = false; $refs.sorter.focus() }">
                                <button type="button" x-ref="sorter" x-on:click="open = ! open" :aria-expanded="open" aria-haspopup="true" aria-controls="sort-menu"
                                        class="inline-flex h-10 items-center gap-2 rounded-[10px] border border-input bg-card pl-3 pr-2.5 text-[13.5px] shadow-xs transition-colors hover:bg-gray-50">
                                    <x-icon name="arrow-down-up" class="size-4 text-emerald-700" /><span class="text-muted-foreground">Sort by</span>
                                    <span class="font-semibold" x-text="@js(array_map(fn ($o) => $o[0], $orders))[sort]">{{ $orders[$sort][0] }}</span><x-icon name="chevron-down" class="size-4 text-gray-500 transition-transform" ::class="open && 'rotate-180'" /></button>
                                <ul id="sort-menu" x-cloak x-show="open" class="absolute left-0 z-30 mt-1.5 w-[290px] rounded-xl border border-border bg-card p-1.5 shadow-pop sm:left-auto sm:right-0" aria-label="Sort by">
                                    @foreach($orders as $key => [$name, $means])
                                        <li><button type="button" x-on:click="by('{{ $key }}')" :aria-pressed="sort === '{{ $key }}'" class="flex w-full items-center gap-3 rounded-lg px-3 py-2 text-left transition-colors" :class="sort === '{{ $key }}' ? 'bg-emerald-50' : 'hover:bg-gray-100'">
                                            <span class="min-w-0 flex-1 leading-snug"><span class="block text-[13.5px] font-medium">{{ $name }}</span><span class="block text-[12.5px] text-muted-foreground">{{ $means }}</span></span>
                                            <x-icon name="check" class="size-4 shrink-0 text-emerald-700" x-show="sort === '{{ $key }}'" /></button></li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif
                    </div>
                    @if(count($views) > 2)
                        <div class="-mb-px mt-3 flex gap-6 overflow-x-auto" role="group" aria-label="Show">
                            @foreach($views as $key => [$name, $count])
                                <button type="button" x-on:click="only('{{ $key }}')" :aria-pressed="show === '{{ $key }}'" class="inline-flex h-10 shrink-0 items-center gap-2 border-b-2 text-[13.5px] font-medium transition-colors"
                                        :class="show === '{{ $key }}' ? 'border-emerald-700 text-foreground' : 'border-transparent text-gray-600 hover:text-foreground'">{{ $name }}
                                    <span class="grid h-5 min-w-5 place-items-center rounded-full px-1.5 text-xs font-semibold tabular-nums" :class="show === '{{ $key }}' ? 'bg-emerald-700 text-white' : 'bg-gray-200 text-gray-700'">{{ $count }}</span></button>
                            @endforeach
                        </div>
                    @endif
                </header>
                    <ul x-ref="list" class="overflow-hidden rounded-b-[13px] bg-card">
                        @foreach($list as $a)
                            @php
                                $app = $a->application;
                                $round = $app->openRound($a->stage);
                                $clock = $clockOf($a);   // a concept note: when their 48 hours end
                                $due = $round?->due_at;
                                // A full proposal: late (rose) once the due day has ended; amber in the last three days before a due date.
                                $late = ! $clock && ($due && $due->copy()->endOfDay()->isPast());
                                $soon = ! $clock && ! $late && $due && now()->diffInDays($due->copy()->endOfDay(), false) < 3;
                                $draft = $round?->reviews->firstWhere('seed_reviewer_assignment_id', $a->id);
                                $pending = $a->coi_status === 'pending';
                                $flags = array_filter([
                                    $pending ? ['Declare interests first', 'bg-danger-soft text-danger-ink'] : null,
                                    $round && $round->number > 1 ? ['Revised · round ' . $round->number, 'bg-violet-50 text-violet-700'] : null,
                                    $draft ? [($m = $marksOf($a)) ? 'Draft · ' . $m[0] . ' of ' . $m[1] . ' marked' : 'Draft saved', 'bg-emerald-50 text-emerald-700'] : null,
                                    $clock && ! $draft && ! $a->opened_at ? ['Not opened yet', 'bg-gray-100 text-gray-700'] : null,
                                ]);
                            @endphp
                            <li data-places="{{ json_encode(array_map(fn ($place) => $place[$a->id], $places)) }}" x-show="show === 'all' || show === '{{ $progress[$a->id] }}'" @if(! in_array($show, ['all', $progress[$a->id]], true)) x-cloak @endif
                                class="flex flex-wrap items-center gap-4 border-b border-gray-100 px-[18px] py-4">
                                @if($clock)
                                    <x-countdown :to="$clock" hours :tones="['bg-emerald-50 text-emerald-700', 'bg-warn-soft text-warn-ink', 'bg-danger text-white']" class="w-[124px] shrink-0 rounded-[10px] px-2 py-3 text-center text-[19px] font-semibold leading-none" />
                                @else
                                <span class="w-14 shrink-0 rounded-[10px] py-2 text-center leading-none {{ $late ? 'bg-danger-soft text-danger-ink' : ($soon ? 'bg-warn-soft text-warn-ink' : 'bg-gray-100') }}">
                                    <span class="block text-xl font-semibold tabular-nums">{{ $due?->format('j') ?? '—' }}</span>
                                    <span class="mt-1 block text-[10.5px] font-medium uppercase tracking-[0.06em] {{ $late || $soon ? '' : 'text-muted-foreground' }}">{{ $due?->format('M') }}</span>
                                </span>
                                @endif
                                <div class="flex min-w-0 flex-[1_1_300px] flex-col gap-[5px]">
                                    <div class="flex flex-wrap items-center gap-2">
                                        @include('seed.partials.call-tag', ['call' => $app->call, 'short' => true])
                                        <span class="font-mono text-xs text-muted-foreground">{{ $app->reference }}</span>
                                        <span class="inline-flex h-[22px] items-center whitespace-nowrap rounded-md bg-gray-100 px-2 text-xs font-medium text-gray-700">{{ $a->stage === 'concept' ? 'Concept note' : 'Full proposal' }}{{ $round ? ' · round ' . $round->number : '' }}</span>
                                        @if($clock)<span class="inline-flex h-[22px] items-center whitespace-nowrap rounded-md bg-gray-100 px-2 text-xs font-medium text-gray-700">You are Reviewer {{ $a->label }}</span>@endif
                                        @foreach($flags as [$flag, $flagTone])<span class="inline-flex h-[22px] items-center whitespace-nowrap rounded-md px-2 text-xs font-medium {{ $flagTone }}">{{ $flag }}</span>@endforeach
                                    </div>
                                    <p class="text-[14.5px] font-semibold leading-snug {{ $pending ? 'text-muted-foreground' : 'text-foreground' }}">{{ $pending ? 'Title hidden until you declare' : $app->title }}</p>
                                    @if($clock)<p class="flex flex-wrap gap-x-3 text-[13px] text-muted-foreground"><span>{{ $a->timeIsUp() ? 'Time ended ' . $clock->format('j M Y H:i') . ' EAT. You can still submit' : 'Until ' . $clock->format('j M Y H:i') . ' EAT' }}</span><span>About {{ $minutesOf($a) }} min to read</span></p>
                                    @elseif($due)<p class="text-[13px] {{ $late ? 'text-danger-ink' : ($soon ? 'text-warn-ink' : 'text-muted-foreground') }}">Due {{ $due->format('j M Y') }} ({{ $due->copy()->endOfDay()->diffForHumans() }})</p>@endif
                                </div>
                                <a href="{{ route('seed.reviews.show', $a) }}" class="inline-flex h-9 shrink-0 items-center gap-1.5 rounded-[7px] px-3.5 text-[13px] font-medium {{ $pending ? 'border border-input bg-card text-foreground hover:bg-muted' : 'bg-foreground text-white hover:bg-gray-800' }}">{{ $pending ? 'Declare' : ($draft ? 'Continue review' : 'Start review') }}</a>
                            </li>
                        @endforeach
                    </ul>
            </section>
            @endif
        </div>

        {{-- How reviews are scored, for each call this reviewer works in --}}
        @if($guideCalls->isNotEmpty())
            <aside class="min-w-[280px] flex-[0_1_340px] xl:sticky xl:top-20">
                <section class="overflow-hidden rounded-[14px] border border-border" x-data="{ shown: {{ $guideCalls->first()->id }} }">
                    <header class="border-b border-border bg-muted px-4 py-3"><h3 class="text-sm font-semibold">How concept notes are scored</h3><p class="text-[13px] text-muted-foreground">How many marks each part is worth</p></header>
                    <div class="bg-card p-4">
                        @if($guideCalls->count() > 1)
                            <div class="mb-3.5 flex flex-wrap gap-1.5" role="tablist" aria-label="Call">
                                @foreach($guideCalls as $c)
                                    <button type="button" role="tab" class="{{ $c->tintClass() }} h-[26px] rounded-[7px] px-[9px] font-mono text-xs font-medium ring-1 ring-inset transition-colors"
                                            :class="shown === {{ $c->id }} ? 'bg-tint-chip text-tint-ink ring-transparent' : 'bg-card text-muted-foreground ring-border hover:text-foreground'"
                                            :aria-selected="shown === {{ $c->id }}" @click="shown = {{ $c->id }}" title="{{ $c->title }}">{{ $c->code }}</button>
                                @endforeach
                            </div>
                        @endif
                        @foreach($guideCalls as $c)
                            @php $form = $c->form(); @endphp
                            <div x-show="shown === {{ $c->id }}" @unless($loop->first) x-cloak @endunless>
                                <p class="text-[13px] font-medium">{{ $c->title }}</p>
                                @if($form->scored('concept'))
                                    {{-- Concept notes only (the owner, 21 Dec 2026: nothing on full proposals for now) --}}
                                    @php $criteria = $form->criteria('concept'); $outOf = $form->maxTotal('concept'); @endphp
                                    {{-- What the total is made of: one bar, always full, so it can't be read as a score --}}
                                    <div class="mt-3 flex gap-0.5 overflow-hidden rounded-full" aria-hidden="true">
                                        @foreach($criteria as $k => [, , $max])<span class="h-2.5 {{ $colours[$k] ?? 'bg-gray-400' }}" style="width: {{ $max / $outOf * 100 }}%"></span>@endforeach
                                    </div>
                                    <ul class="mt-3.5 flex flex-col gap-2.5 text-[13px]">
                                        @foreach($criteria as $k => [$criterion, , $max])
                                            <li class="flex items-start gap-2.5 leading-snug">
                                                <span class="mt-1 size-2.5 shrink-0 rounded-[3px] {{ $colours[$k] ?? 'bg-gray-400' }}" aria-hidden="true"></span>
                                                <span class="min-w-0 flex-1">{{ $criterion }}</span>
                                                <span class="shrink-0 tabular-nums"><b class="font-semibold">{{ S::trimNumber($max) }}</b><span class="sr-only"> marks</span></span>
                                            </li>
                                        @endforeach
                                        <li class="flex justify-between gap-3 border-t border-border pt-2.5 font-semibold"><span>Total marks</span><span class="tabular-nums">{{ S::trimNumber($outOf) }}</span></li>
                                    </ul>
                                    <p class="mt-3.5 text-[13px] leading-normal text-gray-700">You mark each answer and the portal adds them up. GMU ranks the notes from both reviewers’ marks. There is no pass mark.</p>
                                @else
                                    <p class="mt-1 text-[13px] text-muted-foreground">Concept notes in this call are not scored: you comment on each one.</p>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </section>
            </aside>
        @endif
    </div>
</div>
@endsection
