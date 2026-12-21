@extends('layouts.app')

{{--
    A concept note and its review on one page, for a reviewer who has many to read (the owner,
    21 Dec 2026). The note reads straight down, blind: no applicant, mentor, team or declaration,
    and no section menu. Each answer carries what the reviewer judges about it, a strip to mark it
    on, and room for a comment, so nobody scrolls between reading and scoring. The panel beside it
    adds the marks up by criterion; the last part (partials/review-finish) is their words for the
    applicant. No recommendation: the marks rank the note. Everything saves by itself.
    The behaviour is resources/js/concept-review.js; the questions are CallForm::conceptQuestions().
    Expects what ReviewsController::show() passes.
--}}

@php
    use App\Support\SeedGrant as S;

    $stage     = 'concept';
    $form      = $application->call->form();
    $questions = $form->conceptQuestions();
    $criteria  = $form->criteria('concept');
    $criteriaCount = count($criteria);
    $maxTotal  = $form->maxTotal('concept');
    $codes     = $form->sectionCodes('concept');
    $changed   = $changed ?? [];
    $submitted = (bool) $review?->isSubmitted();
    $editable  = $round?->isOpen() && ! $submitted && $assignment->canReview();
    // A review sent before notes were marked answer by answer has only its total and criteria.
    $marked    = $questions && (! $submitted || $review->question_scores);
    // Each criterion has a colour, the same on its marking blocks, its bar in the panel and its tile at the end.
    $looks = [
        'relevance'   => ['block' => 'bg-blue-100', 'ink' => 'text-blue-800', 'bar' => 'bg-blue-600', 'on' => 'bg-blue-600 text-white', 'under' => 'bg-blue-300/70 text-blue-800', 'over' => 'bg-blue-300 text-blue-800'],
        'science'     => ['block' => 'bg-violet-100', 'ink' => 'text-violet-800', 'bar' => 'bg-violet-600', 'on' => 'bg-violet-600 text-white', 'under' => 'bg-violet-300/70 text-violet-900', 'over' => 'bg-violet-300 text-violet-900'],
        'feasibility' => ['block' => 'bg-sky-100', 'ink' => 'text-sky-800', 'bar' => 'bg-sky-600', 'on' => 'bg-sky-700 text-white', 'under' => 'bg-sky-300/70 text-sky-900', 'over' => 'bg-sky-300 text-sky-900'],
        'impact'      => ['block' => 'bg-pink-100', 'ink' => 'text-pink-800', 'bar' => 'bg-pink-600', 'on' => 'bg-pink-600 text-white', 'under' => 'bg-pink-300/70 text-pink-900', 'over' => 'bg-pink-300 text-pink-900'],
        'innovation'  => ['block' => 'bg-indigo-100', 'ink' => 'text-indigo-800', 'bar' => 'bg-indigo-600', 'on' => 'bg-indigo-600 text-white', 'under' => 'bg-indigo-300/70 text-indigo-900', 'over' => 'bg-indigo-300 text-indigo-900'],
    ];

    $references = $application->references('concept');
    $parts = $codes + (filled($references) ? ['references' => ['R', 'References', null]] : []);
    $sections = $form->sections('concept');
    $words = collect(array_keys($sections))->sum(fn ($k) => S::wordCount($application->sectionText('concept', $k)));
    $priorRule = $form->priorGrant();
    $prior = $application->priorLargeGrant();

    $figures = array_filter([
        ['Requested', S::tzs($application->budgetTotal('concept'))],
        ['Length of study', $application->studyMonths() . ' months'],
        $priorRule ? ['Prior grant over USD ' . number_format($priorRule['usd']), ['no' => 'No', 'yes' => 'Yes'][$prior] ?? 'Not answered'] : null,
        ['To read', 'About ' . max(1, (int) round($words / 200)) . ' min'],
    ]);

    $config = [
        'questions'    => collect($questions)->map(fn ($q, $k) => ['key' => $k, 'section' => $q['section'], 'max' => $q['max'], 'criterion' => $q['criterion']])->values(),
        'sections'     => collect($codes)->map(fn ($c) => $c[2]),
        'codes'        => collect($codes)->map(fn ($c) => $c[0]),
        'marks'        => (object) collect(old('marks', $review?->question_scores ?? []))->map(fn ($m) => is_numeric($m) ? (float) $m : null)->all(),
        'looks'        => $looks,
        'comments'     => old('comments', $review?->comments ?? ''),
        'confidential' => old('confidential_note', $review?->confidential_note ?? ''),
        'editable'     => (bool) $editable,
        'savedAt'      => $review?->updated_at?->format('H:i'),
        'url'          => route('seed.reviews.save', $assignment),
        'token'        => csrf_token(),
        'keep'         => 'review-' . $assignment->id . '-' . ($round?->number ?? 0),
    ];
    $sheet = 'rounded-[18px] border border-border bg-card shadow-xs';
@endphp

@section('title', $application->title)
@section('context', 'Review panel · ' . $application->reference)
@section('topbar-colour', 'bg-emerald-700')

@section('content')
<div x-data="conceptReview(@js($config))" x-on:keydown.escape.window="confirm = false; declining = false" x-on:countdown-done.window="timeUp()">

    {{-- What it is, in one band --}}
    <div class="-mx-4 -mt-5 bg-emerald-700 px-7 pb-6 pt-[18px] text-white lg:-mx-6 lg:-mt-6">
        <a href="{{ route($submitted ? 'seed.reviews.done' : 'seed.reviews.index') }}" class="inline-flex items-center gap-1.5 text-[13px] font-medium text-emerald-100 hover:text-white"><x-icon name="arrow-left" class="size-3.5" />{{ $submitted ? 'Reviewed' : 'My reviews' }}</a>
        <div class="mt-2.5 flex flex-wrap items-start justify-between gap-x-8 gap-y-4">
        <h1 id="note-title" class="min-w-0 max-w-[900px] flex-[1_1_420px] scroll-mt-20 text-pretty text-[28px] font-semibold leading-[1.18] tracking-[-0.025em] text-white">{{ $application->title }}</h1>
            @if($editable)
                <button type="button" x-on:click="declining = true; focus('decline-note')" class="inline-flex h-10 shrink-0 items-center gap-2 rounded-xl bg-danger px-4 text-[14px] font-semibold text-white shadow-lift transition-colors hover:bg-danger-ink focus-visible:ring-white"><x-icon name="ban" class="size-4" />I can’t review this</button>
            @endif
        </div>
        <div class="mt-3 flex flex-wrap items-center gap-2 text-[13px] text-emerald-100">
            <span class="inline-flex h-[22px] items-center whitespace-nowrap rounded-md bg-white px-2 text-xs font-semibold text-foreground">{{ $round && $round->number > 1 ? 'Revised concept note' : 'Concept note' }}{{ $round ? ' · round ' . $round->number : '' }}</span>
            <span class="inline-flex h-[22px] items-center whitespace-nowrap rounded-md bg-white/15 px-2 text-xs font-medium text-white">You are Reviewer {{ $assignment->label }}</span>
            <span class="inline-flex h-[22px] items-center gap-1 whitespace-nowrap rounded-md bg-white/15 px-2 text-xs font-medium text-white"><x-icon name="eye" class="size-3" />Blind: no applicant, mentor or team</span>
            <span class="font-mono text-[12.5px]">{{ $application->reference }}</span>
        </div>
        <dl class="mt-5 flex flex-wrap gap-x-10 gap-y-3 border-t border-white/15 pt-4">
            @foreach($figures as [$label, $value])
                <div><dt class="text-[12px] text-emerald-100">{{ $label }}</dt><dd class="mt-0.5 text-[15.5px] font-semibold tabular-nums">{{ $value }}</dd></div>
            @endforeach
        </dl>
        @if($prior === 'yes' && $application->conceptField('prior_grant_details'))<p class="mt-2.5 max-w-[78ch] text-[13px] text-emerald-100">Prior grant: {{ $application->conceptField('prior_grant_details') }}</p>@endif
    </div>

    <div class="flex flex-col gap-5 pt-6">
        @include('seed.partials.review-since')

        <div class="grid items-start gap-5 lg:grid-cols-[minmax(0,1fr)_304px] xl:grid-cols-[minmax(0,1fr)_340px] xl:gap-6">
            {{-- The note, each answer with its marks --}}
            <div class="flex min-w-0 flex-col gap-4">
                <div class="flex items-center justify-between gap-4 px-1">
                    <h2 class="text-[15px] font-semibold">The concept note</h2>
                    <div class="flex items-center gap-3">
                        @if($editable && $questions)<button type="button" x-show="! guide" x-cloak x-on:click="showGuide(true)" class="inline-flex h-8 items-center gap-1.5 rounded-lg px-2.5 text-[13px] font-medium text-gray-700 hover:bg-gray-100"><x-icon name="info" class="size-4" />How to mark</button>@endif
                        <div class="flex items-center gap-0.5 rounded-lg bg-gray-100 p-0.5" role="group" aria-label="Text size">
                            @foreach([['text-[12px]', 'Smaller text'], ['text-[14px]', 'Normal text'], ['text-[17px]', 'Larger text']] as $i => [$a, $say])
                                <button type="button" x-on:click="resize({{ $i }})" :aria-pressed="size === {{ $i }}" aria-label="{{ $say }}" title="{{ $say }}"
                                        class="grid h-7 w-9 place-items-center rounded-md font-medium leading-none transition-colors {{ $a }}" :class="size === {{ $i }} ? 'bg-card text-foreground shadow-xs' : 'text-muted-foreground hover:text-foreground'">A</button>
                            @endforeach
                        </div>
                    </div>
                </div>

                @if($editable && $questions)
                    <section x-show="guide" x-cloak class="rounded-[18px] bg-violet-700 px-5 pb-5 pt-4 text-white shadow-lift xl:px-6" aria-label="How to mark">
                        <div class="flex items-center justify-between gap-4">
                            <h3 class="text-[19px] font-semibold tracking-[-0.02em] text-white">How to mark</h3>
                            <button type="button" x-on:click="showGuide(false)" class="h-8 rounded-lg bg-white/15 px-3 text-[13px] font-medium text-white transition-colors hover:bg-white/25 focus-visible:ring-white">Got it, hide this</button>
                        </div>
                        <dl class="mt-3.5 grid gap-2.5 sm:grid-cols-3">
                            @foreach([['0', 'Zero', 'Missing, or off the question', 'bg-violet-100 text-violet-800'], ['½', 'Part of the marks', 'Only part is addressed, or it lacks detail', 'bg-violet-300 text-violet-900'], ['✓', 'Full marks', 'Clear and credible', 'bg-violet-600 text-white']] as [$sign, $much, $when, $fill])
                                <div class="flex items-start gap-3 rounded-xl bg-card p-3.5 text-foreground">
                                    <span class="grid size-11 shrink-0 place-items-center rounded-lg text-[20px] font-semibold {{ $fill }}" aria-hidden="true">{{ $sign }}</span>
                                    <div class="leading-snug"><dt class="text-[15px] font-semibold">{{ $much }}</dt><dd class="mt-0.5 text-[13px] text-gray-700">{{ $when }}</dd></div>
                                </div>
                            @endforeach
                        </dl>
                        <p class="mt-3.5 text-[13.5px] text-violet-50">Click a mark, or type it and press Enter for the next answer. The arrow keys move by half a mark.</p>
                    </section>
                @endif

                @foreach($parts as $section => [$code, $title, $insert])
                    @php
                        $isText = isset($sections[$section]);
                        [, $asked, $limit] = $isText ? $sections[$section] : [null, null, null];
                        $answer = $isText ? $application->sectionText('concept', $section) : '';
                        $count  = S::wordCount($answer);
                        $choice = $isText ? ($form->choices()[$section] ?? null) : null;
                        $chosen = $choice ? $application->choice($section) : null;
                        $mine   = $marked ? array_filter($questions, fn ($q) => $q['section'] === $section) : [];
                    @endphp
                    <section id="concept-{{ $section }}" class="{{ $sheet }} scroll-mt-20 overflow-hidden" aria-labelledby="title-{{ $section }}">
                        <div class="flex flex-col gap-4 px-6 pb-6 pt-6 xl:px-8">
                            <header class="flex items-start gap-3.5">
                                <span class="grid h-9 min-w-9 shrink-0 place-items-center rounded-[10px] px-1.5 font-mono text-[13px] font-semibold transition-colors duration-300" :class="marked('{{ $section }}') ? 'bg-emerald-700 text-white' : 'bg-gray-100 text-gray-700'">
                                    @if($code === 'R')<x-icon name="book" class="size-4" />@else{{ $code }}@endif
                                </span>
                                <div class="min-w-0 flex-1">
                                    <h3 id="title-{{ $section }}" class="text-[18px] font-semibold leading-snug tracking-[-0.015em]">{{ $title }}</h3>
                                    @if($isText || in_array($section, $changed, true))
                                        <p class="mt-0.5 flex flex-wrap items-center gap-x-2.5 gap-y-1 text-[12.5px] text-muted-foreground">
                                            @if($isText)<span class="tabular-nums {{ $count > $limit ? 'font-medium text-danger-ink' : '' }}">{{ $count }} of {{ $limit }} words</span>@endif
                                            @if(in_array($section, $changed, true))<span class="inline-flex h-5 items-center rounded-md bg-sky-100 px-1.5 text-[11.5px] font-semibold text-sky-700">Changed</span>@endif
                                        </p>
                                    @endif
                                </div>
                            </header>

                            @if($isText)
                                @if($choice)
                                    <p class="text-[14px] text-gray-700">{{ $choice['question'] }} <b class="font-semibold text-foreground">{{ $choice['options'][$chosen] ?? 'Not answered' }}</b></p>
                                @endif
                                @if($answer !== '')
                                    <p class="max-w-[74ch] whitespace-pre-line text-pretty leading-[1.75] text-gray-800" :class="['text-[14.5px]', 'text-[16px]', 'text-[18.5px]'][size]">{{ $answer }}</p>
                                @elseif($choice && $chosen && ! $form->sectionRequired($section, $chosen))
                                    <p class="text-[14px] text-muted-foreground">Nothing more was asked of them after this answer.{{ $mine && $editable ? ' It still needs your mark.' : '' }}</p>
                                @else
                                    <p class="text-[14px] italic text-muted-foreground">Not answered.</p>
                                @endif
                                @if($asked)
                                    <details class="group max-w-[74ch]">
                                        <summary class="inline-flex cursor-pointer list-none items-center gap-1 text-[12.5px] font-medium text-muted-foreground hover:text-foreground [&::-webkit-details-marker]:hidden"><x-icon name="chevron-right" class="size-3.5 transition-transform group-open:rotate-90" />What the applicant was asked</summary>
                                        <p class="mt-1.5 border-l-2 border-border pl-3 text-[13px] leading-relaxed text-gray-600">{{ $asked }}</p>
                                    </details>
                                @endif
                            @elseif($section === 'budget')
                                @include('seed.partials.note-budget')
                            @else
                                <p class="max-w-[74ch] whitespace-pre-line text-[13.5px] leading-relaxed text-gray-700">{{ $references }}</p>
                            @endif
                        </div>

                        {{-- Did the answer do its job? --}}
                        @if($insert && ($mine || $editable || $review))
                            <div class="flex flex-col gap-3 px-3 pb-3" @if(! $mine && ! $editable) x-show="notes.{{ $section }}" x-cloak @endif>
                                @foreach($mine as $key => $q)
                                    @include('seed.partials.mark', ['name' => $criteria[$q['criterion']][0], 'look' => $looks[$q['criterion']], 'last' => $previousReview?->mark($key)])
                                @endforeach
                                <div class="px-3 pb-2 pt-1 xl:px-5" @if(! $editable) x-show="notes.{{ $section }}" x-cloak @endif>
                                    @if($editable)
                                        <button type="button" x-show="! open.{{ $section }}" x-on:click="comment('{{ $section }}')" aria-label="Comment on {{ $insert }}"
                                                class="inline-flex h-9 items-center gap-1.5 rounded-lg border border-input bg-card px-3 text-[13.5px] font-medium text-foreground transition-colors hover:bg-gray-100"><x-icon name="message-square" class="size-4" />Add a comment</button>
                                    <div x-show="open.{{ $section }}" x-cloak class="flex flex-col gap-1.5">
                                        <label for="note-on-{{ $section }}" class="text-[13px] font-medium">Your comment on {{ $code }}</label>
                                        <textarea id="note-on-{{ $section }}" class="textarea text-[14.5px]" rows="2" x-model="notes.{{ $section }}" placeholder="What is strong here, or what should change?"
                                                  x-on:blur="if (! notes.{{ $section }}.trim()) open.{{ $section }} = false"></textarea>
                                    </div>
                                    @else
                                        <p class="text-[13px] font-semibold">Your comment on {{ $code }}</p>
                                        <p class="mt-1 whitespace-pre-line text-[14.5px] leading-relaxed text-gray-800" x-text="notes.{{ $section }}"></p>
                                    @endif
                                </div>
                            </div>
                        @endif
                    </section>
                @endforeach

                @include('seed.partials.review-finish')
            </div>

            @include('seed.partials.review-panel')
        </div>
    </div>

    @if($editable)
        {{-- On a small screen the panel is below the note, so the total and the next step stay in reach --}}
        @if($questions)
            <div class="sticky bottom-0 z-20 -mx-4 -mb-5 mt-4 flex items-center justify-between gap-3 border-t border-border bg-card px-4 py-2.5 lg:hidden">
                <p class="font-mono text-[18px] font-semibold"><span x-text="total">0</span><span class="text-[12.5px] font-normal text-muted-foreground"> / {{ S::trimNumber($maxTotal) }} · <span x-text="done">0</span> of {{ count($questions) }}</span></p>
                <div class="flex shrink-0 gap-2">
                <button type="button" x-on:click="saveDraft()" class="h-10 rounded-lg border border-input bg-card px-3 text-[13.5px] font-semibold text-foreground" x-text="draftLabel">Save draft</button>
                <button type="button" x-on:click="upNext ? next() : (missing.length ? go(missing[0].to) : finish())" class="h-10 rounded-lg bg-foreground px-4 text-[13.5px] font-semibold text-white" x-text="upNext ? 'Next answer' : (missing.length ? 'Finish' : 'Submit review')">Next answer</button>
                </div>
            </div>
        @endif

        {{-- What is sent --}}
        <form x-ref="form" method="POST" action="{{ route('seed.reviews.save', $assignment) }}" hidden>
            @csrf @method('PUT')
            <input type="hidden" name="action" value="submit">
            @foreach($questions as $key => $q)<input type="hidden" name="marks[{{ $key }}]" :value="marks.{{ $key }} ?? ''">@endforeach
            <textarea name="comments" :value="comments"></textarea>
            <textarea name="confidential_note" :value="confidential"></textarea>
        </form>

        <div x-cloak x-show="confirm" x-transition.opacity class="fixed inset-0 z-[60] grid place-items-center bg-foreground/50 p-6" x-on:click.self="confirm = false" role="dialog" aria-modal="true" aria-labelledby="confirm-title">
            <div class="flex max-h-full w-full max-w-[540px] flex-col overflow-hidden rounded-[20px] bg-card shadow-pop">
                <div class="flex min-h-0 flex-col gap-4 px-6 py-6">
                    <div><h2 id="confirm-title" class="text-[20px] font-semibold tracking-[-0.02em]">Submit your review?</h2><p class="mt-1 text-[14px] text-gray-700">You can’t change it afterwards.</p></div>
                    @if($questions)<dl class="rounded-xl bg-muted px-4 py-3"><dt class="text-xs text-muted-foreground">Your total, seen by GMU only</dt><dd class="mt-0.5 font-mono text-[17px] font-semibold"><span x-text="total"></span><span class="font-normal text-muted-foreground"> / {{ S::trimNumber($maxTotal) }}</span></dd></dl>@endif
                    <div class="flex min-h-0 flex-col rounded-xl border border-border">
                        <p class="border-b border-gray-100 px-4 py-2.5 text-xs text-muted-foreground">What the applicant will read from Reviewer {{ $assignment->label }}</p>
                        <p class="overflow-y-auto whitespace-pre-line px-4 py-3 text-[13.5px] leading-relaxed text-gray-800" x-text="comments"></p>
                    </div>
                </div>
                <footer class="flex justify-end gap-2 border-t border-border bg-muted px-6 py-4">
                    <button type="button" x-on:click="confirm = false" class="h-10 rounded-lg border border-input bg-card px-4 text-sm font-medium hover:bg-gray-50">Keep editing</button>
                    <button type="button" id="confirm-submit" x-on:click="send()" :disabled="leaving" class="h-10 rounded-lg bg-emerald-700 px-5 text-sm font-semibold text-white hover:bg-emerald-800 disabled:opacity-60" x-text="leaving ? 'Submitting…' : 'Submit review'">Submit review</button>
                </footer>
            </div>
        </div>

        {{-- They cannot review it: GMU is told at once. --}}
        <div x-cloak x-show="declining" x-transition.opacity class="fixed inset-0 z-[60] grid place-items-center bg-foreground/50 p-6" x-on:click.self="declining = false" role="dialog" aria-modal="true" aria-labelledby="decline-title">
            <form method="POST" action="{{ route('seed.reviews.decline', $assignment) }}" class="w-full max-w-[500px] overflow-hidden rounded-[20px] bg-card shadow-pop" x-on:submit="leaving = true">
                @csrf
                <div class="flex flex-col gap-4 px-6 py-6">
                    <div><h2 id="decline-title" class="text-[20px] font-semibold tracking-[-0.02em]">You can’t review this note?</h2><p class="mt-1 text-[14px] leading-normal text-gray-700">That is fine. GMU is told at once and asks someone else. The note leaves your list, and your marks are not sent.</p></div>
                    <label class="flex flex-col gap-1.5"><span class="text-[13.5px] font-medium">Tell GMU why <span class="font-normal text-muted-foreground">(optional)</span></span>
                        <textarea id="decline-note" name="decline_note" rows="3" maxlength="1000" class="textarea" placeholder="For example: I know who wrote it, or it is outside my field"></textarea></label>
                </div>
                <footer class="flex justify-end gap-2 border-t border-border bg-muted px-6 py-4">
                    <button type="button" x-on:click="declining = false" class="h-10 rounded-lg border border-input bg-card px-4 text-sm font-medium hover:bg-gray-50">Keep reviewing</button>
                    <button type="submit" class="h-10 rounded-lg bg-foreground px-4 text-sm font-semibold text-white hover:bg-gray-800">Tell GMU I can’t review it</button>
                </footer>
            </form>
        </div>
    @endif
</div>
@endsection
