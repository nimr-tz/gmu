@extends('layouts.app')

{{--
    Writing the concept note or the full proposal (rebuilt 22 Dec 2026). The band says what it is and
    until when. One bar stays in view: what is saved, the length, Save, and Check and submit. The list
    of sections beside the writing is the one place that shows what is done; on a small screen it opens
    from the bar. Done or not comes from the same list of gaps the check window shows
    (Workflow::completenessProblems), so the two never disagree. "Check and submit" saves first when
    there is unsaved text. Unsaved text is kept on this device until it is saved.
--}}

@php
    use App\Support\SeedGrant;
    $call      = $application->call;
    $isConcept = $stage === 'concept';
    $maxPages  = $isConcept ? SeedGrant::CONCEPT_MAX_PAGES : SeedGrant::PROPOSAL_MAX_PAGES;
    $pages     = $application->pageEstimate($stage);
    $lines     = $application->budgetLines($stage);
    $blankRows = max(3, 6 - $lines->count());
    $cell      = 'h-10 w-full rounded-md border-field bg-card px-2.5 text-[14px] shadow-none transition-colors hover:border-gray-500 focus:border-primary focus:ring-2 focus:ring-primary/20';
    $revising  = $application->isRevising();
    $noun      = $isConcept ? 'concept note' : 'full proposal';
    $next      = \App\Support\ApplicantView::next($application);

    // A section's letter or number, and its title without it.
    $badge = fn ($heading, $i) => preg_match('/^(\d+|[A-Z])\. /', $heading, $mm) ? $mm[1] : (string) ($i + 1);
    $title = fn ($heading) => preg_replace('/^(\d+|[A-Z])\. /', '', $heading);

    // Where each gap is put right, so the list, the count and the check window say the same.
    $place = fn (string $key) => match (true) {
        $key === 'response' => 'response',
        $key === 'title' => 's-title',
        $key === 'declarations' => 'declaration',
        str_starts_with($key, 'budget') => 'budget',
        str_starts_with($key, 'document') => 'documents',
        str_contains($key, '.') => 's-' . \Illuminate\Support\Str::after($key, '.'),
        default => 'project',
    };
    $gaps = collect($problems)->map(fn ($text, $key) => [$place((string) $key), $text])->groupBy(0);

    // The sections: [anchor, letter or number, name].
    $nav = collect($round ? [['response', '', 'Your response']] : []);
    if ($isConcept) {
        $nav->push(['project', 'A', 'Applicant and project'], ['s-title', 'B', 'Project title']);
    }
    foreach (array_keys($sections) as $i => $key) $nav->push(['s-' . $key, $badge($sections[$key][0], $i), $title($sections[$key][0])]);
    $nav->push(['budget', $isConcept ? 'D' : '', 'Budget']);
    if ($isConcept && $form->declarations()) $nav->push(['declaration', 'E', 'Declaration']);
    if (! $isConcept) $nav->push(['documents', '', 'Supporting documents']);
    $doneCount = $nav->reject(fn ($n) => $gaps->has($n[0]))->count();

    // The small word meter under each answer.
    $meterBar = fn ($w, $limit) => $w > $limit ? 'bg-danger' : ($limit && $w / $limit > 0.9 ? 'bg-warn' : 'bg-primary');
    $meter = function ($id, $w, $limit) use ($meterBar) {
        return '<div class="mt-2 flex items-center gap-3"><div class="h-1 flex-1 overflow-hidden rounded-full bg-gray-100"><div data-bar-for="' . e($id) . '" class="h-full rounded-full transition-[width] ' . $meterBar($w, $limit) . '" style="width: ' . min(100, $limit ? $w / $limit * 100 : 0) . '%"></div></div>'
            . '<span data-count-for="' . e($id) . '" class="text-[13px] tabular-nums ' . ($w > $limit ? 'text-danger-ink' : 'text-muted-foreground') . '">' . $w . ' / ' . $limit . ' words</span></div>';
    };
    $card = 'scroll-mt-40 lg:scroll-mt-36 overflow-hidden rounded-[18px] border border-border bg-card';
    $sectionHead = 'flex items-start gap-3.5 border-b border-border bg-muted px-6 py-4';
    $letter = 'grid size-8 shrink-0 place-items-center rounded-lg bg-primary text-[14px] font-semibold text-white';
    $h2 = 'text-[17px] font-semibold leading-snug tracking-[-0.015em]';
    $checkLabel = $revising ? 'Check and send' : 'Check and submit';
@endphp

@section('title', $isConcept ? 'Concept note' : 'Full proposal')
@section('context', 'My grants · ' . $application->reference . ' · ' . ($isConcept ? 'Concept note' : 'Full proposal'))
@section('topbar-colour', 'bg-primary')
{{-- What was just done is said in the bar, beside "Saved" --}}
@section('own-flash', '1')

@section('content')
<div x-data="{ check: {{ request()->boolean('check') ? 'true' : 'false' }} }" @keydown.escape.window="check = false" @open-check.window="check = true">
<x-staff-band :title="$application->title ?: ($isConcept ? 'Untitled concept note' : 'Full proposal')">
    <x-slot:chips>
        <span class="rounded-md bg-white/15 px-2 py-0.5 font-mono text-[12.5px] font-medium text-white">{{ $application->reference }}</span>
        <span class="text-[13.5px] text-blue-50">{{ $call->title }}</span>
        @include('seed.partials.status')
    </x-slot:chips>
    <p class="mt-3 flex flex-wrap items-baseline gap-x-3 gap-y-1 text-[15px] text-white/90">
        @if($isConcept && ! $revising && $call->lateWindowOpen())
            <span>GMU has reopened concept notes until {{ $call->concept_reopened_until->format('H:i') }} today. Submit before then; after that it locks again.</span>
        @elseif($next['date'])
            <span>{{ $next['label'] }} <b class="font-semibold text-white">{{ $next['value'] }}</b>, at the end of the day.</span>
        @endif
        @if($next['until'])<x-countdown :to="$next['until']" class="font-medium text-white" />@endif
    </p>
</x-staff-band>

<div class="flex flex-col gap-5">
    {{-- The bar that stays in view --}}
    <div class="sticky top-12 z-20 flex flex-wrap items-center gap-x-2 gap-y-2 rounded-[16px] border border-border bg-card px-3 py-2.5 shadow-lift sm:gap-x-5 sm:px-5 sm:py-3">
        <p class="flex min-w-0 flex-1 items-center gap-2.5 text-[13.5px] text-gray-700"><span data-save-dot class="size-2 shrink-0 rounded-full bg-primary"></span><span data-save-state role="status">{{ session('success') && session('success') !== 'Saved.' ? session('success') : ($application->updated_at->gt(now()->subMinute()) ? 'Saved just now' : 'Saved ' . $application->updated_at->diffForHumans()) }}</span></p>
        <div class="relative lg:hidden" x-data="{ open: false }" @click.outside="open = false">
            <button type="button" @click="open = ! open" :aria-expanded="open" class="inline-flex h-10 items-center gap-1.5 rounded-xl border border-input bg-card px-3 text-[13.5px] font-medium hover:bg-muted">Sections <x-icon name="chevron-down" class="size-4" /></button>
            <div x-cloak x-show="open" @click="open = false" class="absolute right-0 top-12 z-30 max-h-[60vh] w-[280px] overflow-y-auto rounded-[14px] border border-border bg-card p-2 shadow-pop">@include('seed.partials.form-sections')</div>
        </div>
        <p class="text-[13.5px] text-gray-700 max-sm:hidden"><span class="tabular-nums font-medium {{ $pages > $maxPages ? 'text-danger-ink' : 'text-foreground' }}" data-pages>{{ $pages }} / {{ $maxPages }} pages</span></p>
        <div class="flex gap-2 max-sm:basis-full max-sm:justify-end">
            <button type="submit" form="app-form" data-save class="inline-flex h-10 items-center rounded-xl border border-input bg-card px-3.5 text-[14px] font-medium hover:bg-muted">Save</button>
            <button type="button" data-check class="inline-flex h-10 items-center gap-1.5 whitespace-nowrap rounded-xl bg-primary px-3.5 text-[14px] font-semibold text-white hover:bg-blue-700">{{ $checkLabel }}<x-icon name="arrow-right" class="size-4 max-sm:hidden" /></button>
        </div>
    </div>

    <x-alert tone="info" class="hidden" data-restored title="Unsaved text restored">
        Text you typed on this device since your last save has been put back. Press Save to keep it.
        <x-slot:actions><x-button size="sm" variant="ghost" data-discard>Discard it</x-button></x-slot:actions>
    </x-alert>

    <div class="grid items-start gap-5 lg:grid-cols-[232px_minmax(0,1fr)]">
        <nav aria-label="Sections" class="overflow-hidden rounded-[18px] border border-border bg-card max-lg:hidden lg:sticky lg:top-[136px]">
            <p class="border-b border-border bg-muted px-5 py-3 text-[14px] font-semibold">{{ $doneCount }} of {{ $nav->count() }} done</p>
            <div class="max-h-[calc(100vh-210px)] overflow-y-auto p-2">@include('seed.partials.form-sections')</div>
        </nav>

        <div class="flex min-w-0 flex-col gap-5">
        <form id="app-form" method="POST" action="{{ route('seed.applications.update', $application) }}" class="flex flex-col gap-5" data-draft-key="seed-draft-{{ $application->id }}-{{ $stage }}" data-saved-at="{{ $application->updated_at->timestamp }}">
            @csrf @method('PUT')
            <input type="hidden" name="check" value="" data-check-after>
            @if($isConcept && $application->isReturned())
                <x-alert tone="warn" icon="rotate-ccw" title="GMU returned your concept note for correction">
                    @if($returned = $application->screenings()->latest('id')->first()?->sectionLabels())
                        <p class="mb-1 font-medium">Correct {{ implode('; ', $returned) }}.</p>
                    @endif
                    <p class="whitespace-pre-line">{{ $application->screening_note }}</p>
                    <p class="mt-1 text-[13px]">Make the change, then submit again.</p>
                </x-alert>
            @endif

            @if($round)
                <section id="response" class="scroll-mt-40 lg:scroll-mt-36 overflow-hidden rounded-[18px] border border-warn-line bg-card">
                    <header class="border-b border-warn-line bg-warn-soft px-6 py-4">
                        <h2 class="{{ $h2 }}">Your response to the reviewers</h2><p class="mt-0.5 text-[14px] text-gray-700">Say what you changed for each comment, or why you did not.</p>
                    </header>
                    <div class="px-6 py-5"><textarea name="response" class="textarea text-[15px] leading-[1.65]" rows="6" aria-label="Your response to the reviewers" data-keep>{{ old('response', $round->response) }}</textarea></div>
                </section>
            @endif

            @if($application->rounds->whereNotNull('decision')->isNotEmpty())
                <details class="group" @if($round) open @endif>
                    <summary class="mb-3 flex cursor-pointer list-none items-center gap-2 text-[15px] font-semibold [&::-webkit-details-marker]:hidden">
                        <x-icon name="chevron-right" class="text-subtle transition-transform group-open:rotate-90" /> Reviewers’ comments
                    </summary>
                    @include('seed.partials.feedback', ['compact' => true])
                </details>
            @endif

            @if($isConcept)
                @php
                    $pi = $application->pi;
                    $service = $pi->serviceLength();
                    $prior = old('prior_grant', $application->priorLargeGrant());
                    $coInv = old('co_investigators', $application->conceptField('co_investigators'));
                    $expertise = old('mentor_suitability', $application->mentor_suitability);
                    $priorDetails = old('prior_grant_details', $application->conceptField('prior_grant_details'));
                @endphp
                {{-- A --}}
                <section id="project" class="{{ $card }}">
                    <header class="{{ $sectionHead }}">
                        <span class="{{ $letter }}">A</span>
                        <div><h2 class="{{ $h2 }}">Applicant and project information</h2><p class="text-[14px] text-gray-700">Your details come from your profile. If any is wrong, ask GMU to correct it.</p></div>
                    </header>
                    <div class="flex flex-col gap-6 px-6 py-5">
                        <dl class="grid grid-cols-[repeat(auto-fit,minmax(170px,1fr))] gap-x-6 gap-y-4 border-b border-border pb-6">
                            @foreach([
                                'Lead applicant (PI)'       => $pi->name,
                                'Current designation'       => $pi->designation,
                                'NIMR centre'               => $pi->research_center,
                                'Department or section'     => $pi->department,
                                'Email'                     => $pi->email,
                                'Telephone'                 => $pi->phone,
                                'Employment'                => \App\Models\User::EMPLOYMENT_TYPES[$pi->employment_type] ?? null,
                                'Date of first appointment' => $pi->first_appointment_date?->format('j M Y'),
                            ] as $k => $v)
                                <div class="min-w-0"><dt class="text-[13px] text-muted-foreground">{{ $k }}</dt><dd class="mt-0.5 break-words text-[14.5px] font-medium">{{ $v ?: '—' }}</dd>
                                    @if($k === 'Date of first appointment' && $service)<dd class="text-[13px] text-muted-foreground">{{ $service['years'] }} y {{ $service['months'] }} m{{ $form->serviceYears() && $pi->withinServiceLimit($form->serviceYears()) ? ', under ' . $form->serviceYears() . ' years' : '' }}</dd>@endif
                                </div>
                            @endforeach
                        </dl>

                        @if($priorRule = $form->priorGrant())
                            <fieldset class="flex flex-col gap-2.5">
                                <legend class="mb-2.5 text-[14.5px] font-medium">Have you previously received a research grant exceeding USD {{ number_format($priorRule['usd']) }} as Principal Investigator?</legend>
                                <div class="flex gap-2">
                                    @foreach(['no' => 'No', 'yes' => 'Yes'] as $value => $label)
                                        <label class="flex h-10 cursor-pointer items-center gap-2 rounded-xl border border-input px-4 text-[14px] has-[:checked]:border-primary has-[:checked]:bg-blue-50"><input type="radio" class="radio" name="prior_grant" value="{{ $value }}" @checked($prior === $value) data-reveal="prior-details" data-reveal-on="yes">{{ $label }}</label>
                                    @endforeach
                                </div>
                                <div id="prior-details" @if($prior !== 'yes') hidden @endif>
                                    <label for="prior_grant_details" class="label">Grant title, funding organisation and amount awarded</label>
                                    <textarea id="prior_grant_details" name="prior_grant_details" class="textarea mt-1.5" rows="2" data-words data-limit="{{ $priorRule['words'] }}">{{ $priorDetails }}</textarea>
                                    {!! $meter('prior_grant_details', SeedGrant::wordCount($priorDetails), $priorRule['words']) !!}
                                </div>
                            </fieldset>
                        @endif

                        <div class="grid gap-4 sm:grid-cols-2">
                            @if($form->mentorWords() !== null)
                                <x-field label="Proposed scientific mentor’s full name" name="mentor_name">
                                    <input id="mentor_name" name="mentor_name" class="input" value="{{ old('mentor_name', $application->mentor_name) }}" data-keep>
                                </x-field>
                                <x-field label="Mentor’s designation" name="mentor_designation">
                                    <input id="mentor_designation" name="mentor_designation" class="input" value="{{ old('mentor_designation', $application->mentor_designation) }}" data-keep>
                                </x-field>
                                <x-field class="sm:col-span-2" label="Mentor’s NIMR centre or section" name="mentor_centre">
                                    <input id="mentor_centre" name="mentor_centre" class="input" value="{{ old('mentor_centre', $application->mentor_centre) }}" data-keep>
                                </x-field>
                                <div class="sm:col-span-2">
                                    <label for="mentor_suitability" class="label">The mentor’s expertise relevant to the proposed study</label>
                                    <textarea id="mentor_suitability" name="mentor_suitability" class="textarea mt-1.5" rows="3" data-words data-limit="{{ $form->mentorWords() }}">{{ $expertise }}</textarea>
                                    {!! $meter('mentor_suitability', SeedGrant::wordCount($expertise), $form->mentorWords()) !!}
                                </div>
                            @endif
                            @if($form->coInvestigatorWords() !== null)
                                <div class="sm:col-span-2">
                                    <label for="co_investigators" class="label">Proposed co-investigators or collaborators <span class="font-normal text-muted-foreground">(if any)</span></label>
                                    <p class="text-xs text-muted-foreground">Names, designations and institutional affiliations.</p>
                                    <textarea id="co_investigators" name="co_investigators" class="textarea mt-1.5" rows="2" data-words data-limit="{{ $form->coInvestigatorWords() }}">{{ $coInv }}</textarea>
                                    {!! $meter('co_investigators', SeedGrant::wordCount($coInv), $form->coInvestigatorWords()) !!}
                                </div>
                            @endif
                        </div>
                        <p class="text-[13px] text-muted-foreground">Total funding requested is taken from your budget below: TZS {{ number_format($call->min_amount) }} to {{ number_format($call->max_amount) }}.</p>
                    </div>
                </section>

            @endif

            {{-- The questions, one continuous sheet --}}
            <div class="{{ $card }}">
                @if($isConcept)
                    <header class="{{ $sectionHead }} items-center">
                        <span class="{{ $letter }}">B</span>
                        <h2 class="{{ $h2 }}">Concept note technical questions</h2>
                    </header>
                    <div id="s-title" class="scroll-mt-40 lg:scroll-mt-36 border-b border-border px-6 py-6">
                        @php $titleText = old('title', $application->title); @endphp
                        <label for="title" class="text-[15.5px] font-semibold tracking-[-0.01em]">Proposed project title</label>
                        <input id="title" name="title" class="input mt-2 h-11 text-[16px] font-medium" maxlength="255" value="{{ $titleText }}" data-words data-limit="{{ $form->titleWords() }}">
                        {!! $meter('title', SeedGrant::wordCount($titleText), $form->titleWords()) !!}
                    </div>
                @endif

            @foreach(array_keys($sections) as $i => $key)
                @php
                    [$heading, $guidance, $limit] = $sections[$key];
                    $text = old("sections.$key", $application->sectionText($stage, $key));
                    $choice = $isConcept ? ($form->choices()[$key] ?? null) : null;
                    $answer = $choice ? old("choices.$key", $application->choice($key)) : null;
                    $showText = ! $choice || in_array($answer, $choice['describe'], true);
                @endphp
                <section id="s-{{ $key }}" class="scroll-mt-40 lg:scroll-mt-36 border-b border-border px-6 py-6">
                    <div class="flex flex-col gap-3">
                        <div class="flex items-start gap-3">
                            <span class="grid h-8 min-w-8 shrink-0 place-items-center rounded-lg px-1.5 text-[14px] font-semibold tabular-nums {{ ctype_alpha($badge($heading, $i)) ? 'bg-primary text-white' : 'bg-blue-50 text-blue-700' }}">{{ $badge($heading, $i) }}</span>
                            <div class="flex flex-col gap-0.5 pt-0.5">
                                <h3 class="text-[16px] font-semibold leading-snug tracking-[-0.01em]"><label for="sec-{{ $key }}">{{ $title($heading) }}</label></h3>
                                @if($choice)<p class="max-w-[80ch] text-pretty text-[14px] leading-normal text-gray-700">{{ $choice['question'] }}</p>
                                @elseif($guidance)<p class="max-w-[80ch] text-pretty text-[14px] leading-normal text-gray-700">{{ $guidance }}</p>@endif
                            </div>
                        </div>
                        @if($choice)
                            <fieldset class="flex flex-wrap gap-2 sm:pl-11">
                                <legend class="sr-only">{{ $title($heading) }}</legend>
                                @foreach($choice['options'] as $value => $label)
                                    <label class="flex h-10 cursor-pointer items-center gap-2 rounded-xl border border-input px-4 text-[14px] has-[:checked]:border-primary has-[:checked]:bg-blue-50"><input type="radio" class="radio" name="choices[{{ $key }}]" value="{{ $value }}" @checked($answer === $value)
                                           data-reveal="describe-{{ $key }}" data-reveal-on="{{ implode(',', $choice['describe']) }}">{{ $label }}</label>
                                @endforeach
                            </fieldset>
                        @endif
                        <div id="describe-{{ $key }}" class="flex flex-col gap-1.5 sm:pl-11" @unless($showText) hidden @endunless>
                            @if($choice)<span class="text-[14px] font-medium">{{ $guidance }}</span>@endif
                            <textarea id="sec-{{ $key }}" name="sections[{{ $key }}]" class="textarea text-[15px] leading-[1.7]" rows="{{ $limit <= 150 ? 4 : 7 }}" placeholder="Write here"
                                      data-words data-page data-limit="{{ $limit }}">{{ $text }}</textarea>
                            {!! $meter('sec-' . $key, SeedGrant::wordCount($text), $limit) !!}
                        </div>
                    </div>
                </section>
            @endforeach

            {{-- References: optional, outside the word and page limits --}}
            @php $refs = old('references', $application->references($stage)); @endphp
            <section id="references" class="scroll-mt-40 lg:scroll-mt-36 px-6 py-6">
                <div class="flex flex-col gap-3">
                    <div class="flex items-start gap-3">
                        <span class="grid size-8 shrink-0 place-items-center rounded-lg bg-blue-50 text-blue-700"><x-icon name="list" class="size-3.5" /></span>
                        <div class="flex flex-col gap-0.5 pt-0.5">
                            <h3 class="text-[16px] font-semibold leading-snug tracking-[-0.01em]"><label for="references-text">References <span class="font-normal text-muted-foreground">(optional)</span></label></h3>
                            <p class="max-w-[80ch] text-pretty text-[14px] leading-normal text-gray-700">The sources you cite, one per line. They do not count towards the word limits or the {{ $maxPages }}-page length.</p>
                        </div>
                    </div>
                    <div class="sm:pl-11">
                        <textarea id="references-text" name="references" class="textarea text-[13.5px] leading-[1.6]" rows="5" placeholder="Author, title, journal, year">{{ $refs }}</textarea>
                    </div>
                </div>
            </section>
            </div>

            {{-- D: the budget --}}
            <section id="budget" class="{{ $card }}">
                <header class="{{ $sectionHead }}">
                    <span class="{{ $letter }}">@if($isConcept){{ 'D' }}@else<x-icon name="wallet" class="size-3.5" />@endif</span>
                    <div><h2 class="{{ $h2 }}">{{ $isConcept ? 'Estimated budget' : 'Detailed budget' }}</h2><p class="text-[14px] text-gray-700">{{ $isConcept ? 'A detailed quarterly budget comes at stage 2.' : 'From the NIMR finance template: four categories by quarter.' }}</p></div>
                </header>
                <div class="overflow-x-auto bg-card">
                    <table class="w-full text-sm {{ $isConcept ? 'min-w-[460px]' : 'min-w-[860px]' }}" data-budget>
                        <thead class="text-[13px] text-muted-foreground">
                            <tr>
                                @unless($isConcept)<th class="w-40 border-b border-border px-3 py-2 pl-5 text-left font-medium">Category</th>@endunless
                                <th class="border-b border-border px-3 py-2 text-left font-medium {{ $isConcept ? 'pl-5' : '' }}">Item</th>
                                @if($isConcept)
                                    <th class="w-56 border-b border-border px-3 py-2 pr-5 text-right font-medium">Amount (TZS)</th>
                                @else
                                    @foreach(['q1', 'q2', 'q3', 'q4'] as $q)<th class="w-32 border-b border-border px-3 py-2 text-right font-medium last:pr-5">{{ strtoupper($q) }}</th>@endforeach
                                @endif
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach($lines->concat(array_fill(0, $blankRows, null)) as $i => $line)
                                <tr data-row>
                                    @unless($isConcept)
                                        <td class="py-1 pl-3 pr-1">
                                            <select name="budget[{{ $i }}][category]" class="select {{ $cell }} pr-7" aria-label="Category" data-category>
                                                <option value="">—</option>
                                                @foreach(SeedGrant::BUDGET_CATEGORIES as $value => $label)
                                                    <option value="{{ $value }}" @selected($line?->category === $value)>{{ $label }}</option>
                                                @endforeach
                                            </select>
                                        </td>
                                    @endunless
                                    <td class="py-1 {{ $isConcept ? 'pl-3' : '' }} pr-1"><input name="budget[{{ $i }}][item]" class="input {{ $cell }}" aria-label="Item" value="{{ $line?->item }}" maxlength="255" placeholder="Describe the item"></td>
                                    @if($isConcept)
                                        <td class="py-1 pr-3"><input name="budget[{{ $i }}][amount]" class="input {{ $cell }} text-right font-mono" aria-label="Amount" inputmode="numeric" value="{{ $line ? number_format($line->q1) : '' }}" data-amount placeholder="0"></td>
                                    @else
                                        @foreach(['q1', 'q2', 'q3', 'q4'] as $q)
                                            <td class="py-1 pr-1 last:pr-3"><input name="budget[{{ $i }}][{{ $q }}]" class="input {{ $cell }} text-right font-mono" aria-label="{{ strtoupper($q) }}" inputmode="numeric" value="{{ $line && $line->$q ? number_format($line->$q) : '' }}" data-amount placeholder="0"></td>
                                        @endforeach
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="flex flex-col gap-3.5 px-6 pb-6 pt-3">
                    <button type="button" data-add-row class="inline-flex h-10 items-center gap-1.5 self-start rounded-xl border border-input px-3.5 text-[13.5px] font-medium hover:bg-muted"><x-icon name="plus" class="size-3.5" />Add line</button>
                    @php $minPct = $call->max_amount ? $call->min_amount / $call->max_amount * 100 : 0; @endphp
                    <div class="flex flex-col gap-2.5 rounded-xl bg-muted px-[18px] py-4">
                        <div class="flex items-baseline justify-between"><span class="text-sm font-semibold">Total</span><span class="text-[24px] font-semibold tracking-[-0.02em] tabular-nums" data-total>{{ SeedGrant::tzs($application->budgetTotal($stage)) }}</span></div>
                        <div class="relative h-2.5 overflow-hidden rounded-full bg-card ring-1 ring-inset ring-border" data-range>
                            <div class="absolute inset-y-0 left-0 z-10 rounded-full bg-primary transition-[width]" style="width: 0%"></div>
                            <div class="absolute inset-y-0 right-0 bg-blue-50" style="left: {{ $minPct }}%" aria-hidden="true"></div>
                        </div>
                        <div class="relative h-4 text-[12.5px] tabular-nums text-muted-foreground">
                            <span class="absolute left-0">0</span>
                            <span class="absolute -translate-x-1/2 whitespace-nowrap" style="left: {{ $minPct }}%">{{ number_format($call->min_amount) }} min</span>
                            <span class="absolute right-0">{{ number_format($call->max_amount) }} max</span>
                        </div>
                        <p class="text-[13px] font-medium" data-range-note></p>
                        @unless($isConcept)<p class="text-[13px]" data-equipment-note></p>@endunless
                    </div>
                </div>
            </section>

            @if($isConcept && $form->declarations())
                @php $ticked = old('declarations', $application->declarations()); @endphp
                {{-- E: the declaration --}}
                <section id="declaration" class="{{ $card }}">
                    <header class="{{ $sectionHead }}">
                        <span class="{{ $letter }}">E</span>
                        <div><h2 class="{{ $h2 }}">Applicant declaration</h2><p class="text-[14px] text-gray-700">Tick every statement. Submitting from your account stands as your signature and date.</p></div>
                    </header>
                    <div class="flex flex-col gap-2.5 px-6 py-5">
                        @foreach($form->declarations() as $value => $statement)
                            <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-border px-4 py-3 text-[14.5px] leading-normal hover:bg-gray-50 has-[:checked]:border-primary has-[:checked]:bg-blue-50/60">
                                <input type="checkbox" class="checkbox mt-0.5" name="declarations[]" value="{{ $value }}" @checked(in_array($value, (array) $ticked, true))>
                                <span>{{ $statement }}</span>
                            </label>
                        @endforeach
                        <p class="mt-1 text-[13px] text-muted-foreground">Applicant: <strong class="font-semibold text-foreground">{{ $application->pi->name }}</strong></p>
                    </div>
                </section>
            @endif

        </form>

@unless($isConcept)
        <section id="documents" class="{{ $card }}">
            <header class="{{ $sectionHead }}">
                <span class="{{ $letter }}"><x-icon name="paperclip" class="size-3.5" /></span>
                <div><h2 class="{{ $h2 }}">Supporting documents</h2><p class="text-[14px] text-gray-700">PDF or Word, up to 10 MB each.</p></div>
            </header>
            <div class="px-6 py-5">
                <ul class="divide-y divide-border overflow-hidden rounded-lg border border-border">
                    @forelse($application->documents as $doc)
                        <li class="flex items-center gap-3 px-4 py-3">
                            <span class="grid size-9 shrink-0 place-items-center rounded-lg bg-muted font-mono text-[10px] font-medium text-muted-foreground">{{ strtoupper(pathinfo($doc->file_name, PATHINFO_EXTENSION)) }}</span>
                            <span class="min-w-0 flex-1"><span class="block text-sm font-medium">{{ $doc->kindLabel() }}</span>
                                <a href="{{ route('seed.applications.documents.download', [$application, $doc]) }}" class="block truncate text-[13px] text-primary hover:underline">{{ $doc->file_name }}</a></span>
                            <form method="POST" action="{{ route('seed.applications.documents.destroy', [$application, $doc]) }}" onsubmit="return confirm('Remove this document?')">
                                @csrf @method('DELETE')
                                <x-button type="submit" size="sm" variant="danger" icon="trash">Remove</x-button>
                            </form>
                        </li>
                    @empty
                        <li class="px-4 py-6 text-center text-sm text-muted-foreground">Nothing uploaded yet.</li>
                    @endforelse
                </ul>
                <ul class="mt-3 flex flex-wrap gap-2 text-xs">
                    @foreach($form->documents() as $value => [$label, $required])
                        @php $has = $application->documents->contains('kind', $value); @endphp
                        <li><x-badge :tone="$has ? 'ok' : ($required ? 'warn' : 'neutral')" :icon="$has ? 'check' : null">{{ $label }}{{ $required ? '' : ' (optional)' }}</x-badge></li>
                    @endforeach
                </ul>
                <form method="POST" action="{{ route('seed.applications.documents.store', $application) }}" enctype="multipart/form-data" class="mt-5 grid items-end gap-3 border-t border-border pt-5 sm:grid-cols-[12rem_minmax(0,1fr)_auto]">
                    @csrf
                    <x-field label="Document" name="kind">
                        <select id="kind" name="kind" class="select">
                            @foreach($form->documents() as $value => [$label, $required])
                                <option value="{{ $value }}">{{ $label }}{{ $required ? '' : ' (optional)' }}</option>
                            @endforeach
                        </select>
                    </x-field>
                    <x-field label="File" name="file">
                        <input id="file" type="file" name="file" accept=".pdf,.doc,.docx" required
                               class="block w-full text-sm text-muted-foreground file:mr-3 file:h-9 file:rounded-md file:border file:border-solid file:border-border file:bg-card file:px-3 file:text-sm file:font-medium file:text-foreground hover:file:bg-muted">
                    </x-field>
                    <x-button type="submit" icon="upload">Upload</x-button>
                </form>
            </div>
        </section>
@endunless

            <div class="flex flex-wrap justify-end gap-2 pb-4">
                <button type="submit" form="app-form" class="inline-flex h-11 items-center rounded-xl border border-input bg-card px-5 text-[14.5px] font-medium hover:bg-muted">Save</button>
                <button type="button" data-check class="inline-flex h-11 items-center gap-1.5 rounded-xl bg-primary px-5 text-[14.5px] font-semibold text-white hover:bg-blue-700">{{ $checkLabel }}<x-icon name="arrow-right" class="size-4" /></button>
            </div>
        </div>
    </div>
</div>

{{-- The check window, before submitting --}}
<div x-cloak x-show="check" x-transition.opacity class="fixed inset-0 z-50 grid place-items-center bg-foreground/50 p-6" @click.self="check = false" role="dialog" aria-modal="true" aria-labelledby="check-title">
    <div class="flex max-h-[calc(100vh-48px)] w-full max-w-[620px] flex-col overflow-auto rounded-[18px] bg-card shadow-pop">
        <header class="flex flex-col gap-1 border-b border-border px-6 pb-4 pt-5">
            <p class="font-mono text-xs text-muted-foreground">{{ $application->reference }} · {{ $isConcept ? 'Concept note' : 'Full proposal' }}</p>
            <h2 id="check-title" class="text-xl font-semibold tracking-[-0.015em]">{{ $problems ? 'Almost there: ' . count($problems) . ' ' . (count($problems) === 1 ? 'thing' : 'things') . ' to finish' : ($revising ? 'Ready to send your response' : 'Ready to submit your ' . $noun) }}</h2>
        </header>
        <div class="flex flex-col gap-4 px-6 py-[18px]">
            @if($problems)
                <div>
                    <ul class="divide-y divide-gray-100">
                        @foreach($problems as $key => $p)
                            <li><a href="#{{ $place((string) $key) }}" @click="check = false" class="group flex items-start gap-3 py-2 text-[14.5px] leading-snug hover:text-primary"><span class="flex-1">{{ $p }}</span><span class="shrink-0 text-[13.5px] font-medium text-primary group-hover:underline">Go there</span></a></li>
                        @endforeach
                    </ul>
                </div>
            @else
                <dl class="grid grid-cols-2 gap-6">
                    <div><dt class="text-[13px] text-muted-foreground">Length</dt><dd class="mt-0.5 text-[18px] font-semibold tabular-nums">{{ $pages }} of {{ $maxPages }} pages</dd></div>
                    <div><dt class="text-[13px] text-muted-foreground">Requested</dt><dd class="mt-0.5 text-[18px] font-semibold tabular-nums">{{ SeedGrant::tzs($application->budgetTotal($stage)) }}</dd></div>
                </dl>
                <div class="text-pretty rounded-xl bg-muted px-4 py-3.5 text-[14.5px] leading-relaxed text-gray-700">
                    @if($revising)
                        <b class="font-semibold text-foreground">When you send it,</b> your revised version and your response go back to the reviewers. Submitting from your account stands as your signature and date.
                    @else
                        <b class="font-semibold text-foreground">When you submit,</b> the {{ $noun }} is locked and goes to GMU {{ $isConcept ? 'for screening' : 'for review' }}. You cannot change it afterwards unless GMU returns it for correction. Submitting from your account stands as your signature and date.
                    @endif
                </div>
            @endif
        </div>
        <footer class="flex justify-end gap-2 border-t border-border px-6 pb-5 pt-3.5">
            @if($problems)
                <button type="button" @click="check = false" class="h-11 rounded-xl bg-primary px-5 text-[14.5px] font-semibold text-white hover:bg-blue-700">Keep writing</button>
            @else
                <button type="button" @click="check = false" class="h-11 rounded-xl border border-input bg-card px-5 text-[14.5px] font-medium hover:bg-muted">Go back and edit</button>
                <button type="submit" form="app-form" formaction="{{ route('seed.applications.submit', $application) }}" class="inline-flex h-11 items-center gap-2 rounded-xl bg-primary px-5 text-[14.5px] font-semibold text-white hover:bg-blue-700">
                    <x-icon name="send" class="size-4" />{{ $revising ? 'Send response to reviewers' : ($isConcept ? 'Submit concept note' : 'Submit full proposal') }}
                </button>
            @endif
        </footer>
    </div>
</div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    var min = {{ (int) $call->min_amount }}, max = {{ (int) $call->max_amount }};
    var cap = {{ (int) ($form->equipmentCap() ?? 100) }}, perPage = {{ SeedGrant::WORDS_PER_PAGE }}, maxPages = {{ $maxPages }};
    var form = document.getElementById('app-form');
    function words(t) { t = t.trim(); return t ? t.split(/\s+/).length : 0; }
    function num(v) { return parseInt(String(v).replace(/[^0-9]/g, ''), 10) || 0; }
    function tone(el, bad, good) { el.classList.remove('text-danger-ink', 'text-blue-700', 'text-muted-foreground'); el.classList.add(bad ? 'text-danger-ink' : good); }
    function bar(el, cls) { el.classList.remove('bg-primary', 'bg-warn', 'bg-danger'); el.classList.add(cls); }

    // Word counts, their meters, and the page estimate.
    var areas = form.querySelectorAll('[data-words]');
    function updateWords() {
        var all = 0;
        areas.forEach(function (a) {
            var w = words(a.value), limit = +a.dataset.limit;
            var out = document.querySelector('[data-count-for="' + a.id + '"]'), meter = document.querySelector('[data-bar-for="' + a.id + '"]');
            if (a.hasAttribute('data-page')) all += w;
            if (out) { out.textContent = w + ' / ' + limit + ' words'; tone(out, w > limit, 'text-muted-foreground'); }
            if (meter) { meter.style.width = Math.min(100, limit ? w / limit * 100 : 0) + '%'; bar(meter, w > limit ? 'bg-danger' : (limit && w / limit > 0.9 ? 'bg-warn' : 'bg-primary')); }
            a.setAttribute('aria-invalid', w > limit ? 'true' : 'false');
        });
        var pages = Math.round(all / perPage * 10) / 10, pt = document.querySelector('[data-pages]');
        pt.textContent = pages + ' / ' + maxPages + ' pages';
        pt.classList.toggle('text-danger-ink', pages > maxPages);
    }
    areas.forEach(function (a) { a.addEventListener('input', updateWords); });

    // Budget totals, the award range and the equipment limit.
    var table = form.querySelector('[data-budget]');
    function updateBudget() {
        var total = 0, equipment = 0;
        table.querySelectorAll('[data-row]').forEach(function (row) {
            var sum = 0;
            row.querySelectorAll('[data-amount]').forEach(function (i) { sum += num(i.value); });
            total += sum;
            var cat = row.querySelector('[data-category]');
            if (cat && cat.value === 'equipment') equipment += sum;
        });
        document.querySelector('[data-total]').textContent = 'TZS ' + total.toLocaleString('en-US');
        var fill = document.querySelector('[data-range]').firstElementChild, ok = total >= min && total <= max;
        fill.style.width = Math.min(100, total / max * 100) + '%';
        bar(fill, total > 0 && !ok ? 'bg-danger' : 'bg-primary');
        var note = document.querySelector('[data-range-note]');
        note.textContent = total === 0 ? 'Add lines to see your total against the award range.' : ok ? 'Within the allowed range.' : (total < min ? 'Below the minimum award.' : 'Above the maximum award.');
        tone(note, total > 0 && !ok, total === 0 ? 'text-muted-foreground' : 'text-blue-700');
        var eq = document.querySelector('[data-equipment-note]');
        if (eq && total > 0) {
            var pct = equipment / total * 100;
            eq.textContent = 'Equipment ' + pct.toFixed(1) + '% of the budget (limit ' + cap + '%).';
            tone(eq, pct > cap, 'text-muted-foreground');
        }
    }
    table.addEventListener('input', updateBudget);
    table.addEventListener('change', updateBudget);

    document.querySelector('[data-add-row]').addEventListener('click', function () {
        var rows = table.querySelectorAll('[data-row]'), last = rows[rows.length - 1], next = last.cloneNode(true), index = rows.length;
        next.querySelectorAll('input, select').forEach(function (el) {
            el.name = el.name.replace(/budget\[\d+\]/, 'budget[' + index + ']');
            el.value = '';
        });
        last.parentNode.appendChild(next);
        next.querySelector('input').focus();
    });

    // Questions that ask for a description only for some answers.
    form.querySelectorAll('[data-reveal]').forEach(function (radio) {
        radio.addEventListener('change', function () {
            var target = document.getElementById(radio.dataset.reveal);
            if (target && radio.checked) target.hidden = radio.dataset.revealOn.split(',').indexOf(radio.value) === -1;
        });
    });

    // Nothing typed is lost: unsaved text is kept on this device until it is saved,
    // and put back if the page is reopened after a dropped connection.
    var key = form.dataset.draftKey, savedAt = +form.dataset.savedAt, dirty = false;
    var state = document.querySelector('[data-save-state]'), dot = document.querySelector('[data-save-dot]');
    function markDirty() {
        dirty = true;
        state.textContent = 'Not saved yet, kept on this device';
        dot.classList.remove('bg-primary'); dot.classList.add('bg-warn');
    }
    var kept = form.querySelectorAll('textarea, [data-keep], input[name^="budget"], select[name^="budget"]');
    function store() {
        var data = {};
        kept.forEach(function (el) { if (el.name) data[el.name + '#' + Array.prototype.indexOf.call(kept, el)] = el.value; });
        try { localStorage.setItem(key, JSON.stringify({ savedAt: savedAt, data: data })); } catch (e) {}
    }
    try {
        var draft = JSON.parse(localStorage.getItem(key) || 'null');
        if (draft && draft.savedAt === savedAt) {
            var changed = false;
            kept.forEach(function (el, i) {
                var v = draft.data[el.name + '#' + i];
                if (typeof v === 'string' && v !== el.value) { el.value = v; changed = true; }
            });
            if (changed) { markDirty(); document.querySelector('[data-restored]').classList.remove('hidden'); }
        } else if (draft) { localStorage.removeItem(key); }
    } catch (e) {}
    form.addEventListener('input', function () { markDirty(); store(); });
    form.addEventListener('submit', function () { dirty = false; try { localStorage.removeItem(key); } catch (e) {} });
    window.addEventListener('beforeunload', function (e) { if (dirty) { e.preventDefault(); e.returnValue = ''; } });
    var discard = document.querySelector('[data-discard]');
    if (discard) discard.addEventListener('click', function () { try { localStorage.removeItem(key); } catch (e) {} dirty = false; location.reload(); });

    // The check reads what is saved, so unsaved text is saved first and the check opens on the way back.
    document.querySelectorAll('[data-check]').forEach(function (b) {
        b.addEventListener('click', function () {
            if (! dirty) return window.dispatchEvent(new CustomEvent('open-check'));
            form.querySelector('[data-check-after]').value = '1';
            form.requestSubmit(document.querySelector('[data-save]'));
        });
    });
    if (location.search.indexOf('check=1') > -1) history.replaceState(null, '', location.pathname);

    updateWords();
    updateBudget();
})();
</script>
@endpush
