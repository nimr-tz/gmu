@extends('layouts.app')

{{--
    One application, as its applicant sees it (rebuilt 22 Dec 2026): the band with the title and the
    eight steps; one card that says what is happening, who has it, until when and what to press; then
    what can come next, the reviewers' comments, and what was sent, read only, with its sections listed
    beside it. Each thing is said once. Colour of the card: deep blue while it runs, green once Awarded,
    grey once it is over.
--}}

@php
    use App\Support\SeedGrant as S;
    use App\Support\ApplicantView as V;
    $call   = $application->call;
    $s      = $application->status;
    $round  = $application->latestRound();
    $stage  = $application->stage();
    $shown  = $stage === 'proposal' && $application->proposal ? 'proposal' : 'concept';
    $form   = $call->form();
    $over   = $application->isOver();
    $awarded = $s === S::AWARDED;
    $names  = ['gmu' => 'GMU', 'drcp' => 'the DRCP', 'dg' => 'the Director General'];
    $levels = collect($form->approvalLevels())->map(fn ($l) => $names[$l])->implode(', then ');
    $noun   = $shown === 'proposal' ? 'full proposal' : 'concept note';
    $next   = V::next($application);
    $needs  = V::needsYou($application);
    $edit   = route('seed.applications.edit', $application);

    // What is happening: the headline and one or two sentences. The date is beside it, so not repeated here.
    [$headline, $line] = match ($s) {
        S::SUBMITTED => ['GMU is screening your concept note', 'GMU checks eligibility, completeness and the budget range. Nothing is due from you.'],
        S::SCREENED => ['Your concept note passed screening', 'GMU picks the two reviewers next. Nothing is due from you.'],
        S::CONCEPT_REVIEW => $application->conceptReviewsDue()
            ? ['Two reviewers are marking your concept note', 'GMU decides once both reviews are in, and tells you here and by email.']
            : ['GMU is deciding on your concept note', 'Both reviews are in. GMU tells every applicant the result at the same time, here and by email.'],
        S::CONCEPT_REVISION => ['GMU asked you to revise', 'Read the reviewers’ comments below, revise your concept note and send your response.'],
        S::PROPOSAL_REVISION => ['Reviewers asked you to revise', 'Read their comments below, revise your full proposal and send your response.'],
        S::SHORTLISTED => ['You are shortlisted', 'Write your full proposal and detailed budget, and upload the documents. Shortlisting does not guarantee an award.'],
        S::PROPOSAL_SUBMITTED => ['GMU has your full proposal', 'GMU picks the reviewers for the scored review next. Nothing is due from you.'],
        S::PROPOSAL_REVIEW => ['Reviewers are scoring your full proposal', 'GMU decides once the reviews are in, and tells you here and by email.'],
        S::RECOMMENDED, S::WITH_DRCP, S::WITH_DG => ['Your proposal is recommended for funding', 'It now needs approval from ' . $levels . '. Nothing is due from you.'],
        S::APPROVED => ['Your grant is approved', 'GMU will issue your grant agreement and tell you here and by email.'],
        S::AGREEMENT_ISSUED => ['Your grant agreement is ready', 'Read it, then accept it online.'],
        S::AGREEMENT_ACCEPTED => ['You accepted the agreement', 'You accepted it online' . ($application->agreement_accepted_at ? ' on ' . $application->agreement_accepted_at->format('j M Y') : '') . '. GMU is collecting the remaining signatures.'],
        S::AWARDED => ['Your grant is awarded', 'The signed agreement is on file.'],
        S::CONCEPT_DECLINED => ['Your concept note was not shortlisted', 'Thank you for applying. The selection was very tight, and we encourage you to apply again when a new call opens.' . (\App\Support\ResultLetter::hasComments($application) ? ' The reviewers’ comments are below.' : '')],
        S::NOT_RECOMMENDED => ['Your proposal was not recommended for funding', 'Thank you for applying. GMU’s decision and the reviewers’ comments are below.'],
        S::INELIGIBLE => ['Your concept note was not eligible', $application->screening_note ?: 'GMU checked it before review.'],
        default => ['Your concept note is not submitted yet', 'Finish it, then check and submit it. GMU sees it only once you submit.'],
    };
    // A draft GMU returned at screening: what GMU asked for, in its own words (as on the form).
    $asked = null;
    if ($application->isReturned()) {
        [$headline, $line] = ['GMU returned your concept note for correction', 'Make the change and submit it again.'];
        $asked = [$application->screenings()->latest('id')->first()?->sectionLabels() ?: [], $application->screening_note];
    }
    // Past the deadline: locked, said plainly (the status stays as it is).
    if ($application->submissionClosed()) {
        [$headline, $line, $asked] = [$application->closedHeadline(), $application->closedExplanation(), null];
    }

    // The one thing to press.
    $press = match (true) {
        $needs && $s === S::AGREEMENT_ISSUED => ['Read and accept it', route('seed.applications.agreement', $application)],
        $needs && $s === S::SHORTLISTED => [$application->proposal ? 'Continue your full proposal' : 'Write your full proposal', $edit],
        $needs && in_array($s, [S::CONCEPT_REVISION, S::PROPOSAL_REVISION], true) => ['Revise and respond', $edit],
        $needs => [$asked ? 'Correct it' : 'Continue writing', $edit],
        (bool) $application->agreement_issued_at => ['Open the grant agreement', route('seed.applications.agreement', $application)],
        default => null,
    };
    $face = match (true) { $awarded => 'bg-award-ink', $over => 'bg-gray-600', default => 'as-staff bg-office-panel' };

    // What can come of the step it is on.
    $outcomes = match (true) {
        $over => [],
        $s === S::SUBMITTED => [['Passes screening', 'Two reviewers mark it.'], ['Returned to you', 'GMU says what to correct, and you submit it again.'], ['Not eligible', 'GMU tells you why.']],
        in_array($s, [S::SCREENED, S::CONCEPT_REVIEW], true) => [['Shortlisted', 'You write the full proposal' . ($call->proposal_deadline ? ', due ' . $call->proposal_deadline->format('j M Y') : '') . '.'], ['Not shortlisted', 'You receive GMU’s decision and the reviewers’ comments.']],
        in_array($s, [S::PROPOSAL_SUBMITTED, S::PROPOSAL_REVIEW], true) => [['Recommended', 'It goes for approval: ' . $levels . '.'], ['Revision requested', 'You answer the reviewers and send it again.'], ['Not recommended', 'You receive GMU’s decision and the reviewers’ comments.']],
        default => [],
    };

    // What has happened, by date.
    $dates = collect();
    if ($application->concept_submitted_at) $dates->push(['Concept note submitted', $application->concept_submitted_at]);
    foreach ($application->rounds->whereNotNull('decided_at')->sortBy('decided_at') as $r) {
        $dates->push([match ($r->decision) {
            'advance' => $r->stage === 'proposal' ? 'Recommended' : 'Shortlisted',
            'decline' => $r->stage === 'proposal' ? 'Not recommended' : 'Not shortlisted',
            default => 'Revision requested',
        }, $r->decided_at]);
    }
    if ($application->proposal_submitted_at) $dates->push(['Full proposal submitted', $application->proposal_submitted_at]);
    if (in_array($s, S::APPROVED_STATUSES, true) && ($approved = $application->approvals->where('decision', '!=', 'returned')->sortBy('created_at')->last())) $dates->push(['Approved', $approved->created_at]);
    if ($application->agreement_accepted_at) $dates->push(['Agreement accepted', $application->agreement_accepted_at]);
    $dates = $dates->sortBy(fn ($d) => $d[1]->timestamp)->values();

    $avatar = ['A' => 'bg-violet-100 text-violet-800', 'B' => 'bg-sky-100 text-sky-800', 'C' => 'bg-indigo-100 text-indigo-800'];
    $rec = ['accept' => 'bg-blue-50 text-blue-700', 'revise' => 'bg-warn-soft text-warn-ink', 'reject' => 'bg-danger-soft text-danger-ink'];
    $decided = $application->rounds->filter(fn ($r) => $r->decision !== null)->sortByDesc(fn ($r) => [$r->stage === 'proposal', $r->number]);
    $sections = $form->sections($shown);
    $total = $application->budgetTotal($shown);
    $submittedAt = $shown === 'proposal' ? $application->proposal_submitted_at : $application->concept_submitted_at;
    $refs = $application->references($shown);
    $card_ = 'overflow-hidden rounded-[18px] border border-border bg-card';
    $head_ = 'border-b border-border bg-muted px-6 py-3.5';
    $h2 = 'text-[17px] font-semibold tracking-[-0.015em]';
@endphp

@section('title', $application->reference)
@section('context', 'My grants · ' . $application->reference)
@section('topbar-colour', 'bg-primary')

@section('content')
<x-staff-band :title="$application->title ?: 'Untitled concept note'">
    <x-slot:chips>
        <span class="rounded-md bg-white/15 px-2 py-0.5 font-mono text-[12.5px] font-medium text-white">{{ $application->reference }}</span>
        <span class="text-[13.5px] text-blue-50">{{ $call->title }}</span>
        @include('seed.partials.status')
    </x-slot:chips>
    <x-step-line :application="$application" class="mt-6" />
</x-staff-band>

<div class="flex flex-col gap-5">
    {{-- What is happening, who has it, until when, and what to press --}}
    <section aria-label="Where it stands" class="{{ $face }} grid overflow-hidden rounded-[18px] text-white shadow-lift ring-1 ring-white/30 md:grid-cols-[minmax(0,1fr)_minmax(240px,300px)]">
        <div class="flex flex-col items-start gap-2.5 px-6 py-6">
            @if($needs && $next['date'])<span class="rounded-md bg-warn-soft px-2 py-0.5 text-[12.5px] font-semibold text-warn-ink">Waiting for you</span>@endif
            <h2 class="max-w-[30ch] text-balance text-[25px] font-semibold leading-[1.2] tracking-[-0.022em] text-white">{{ $headline }}</h2>
            @if($asked)
                <div class="w-full max-w-[72ch] rounded-xl bg-white/10 px-4 py-3 text-[14px] leading-relaxed">
                    @if($asked[0])<p class="font-semibold">Correct {{ implode('; ', $asked[0]) }}.</p>@endif
                    <p class="whitespace-pre-line">{{ $asked[1] }}</p>
                </div>
            @endif
            <p class="max-w-[64ch] whitespace-pre-line text-pretty text-[14.5px] leading-relaxed text-white/90">{{ $line }}</p>
            @if($press)
                <a href="{{ $press[1] }}" class="mt-2 inline-flex h-11 items-center gap-2 rounded-xl bg-white px-5 text-[14.5px] font-semibold text-foreground hover:bg-white/90 focus-visible:ring-white">{{ $press[0] }}<x-icon name="arrow-right" class="size-4" /></a>
            @endif
        </div>
        <div class="flex flex-col justify-center gap-1 border-white/20 px-6 py-6 max-md:border-t md:border-l">
            @if($awarded || $application->approved_amount)
                <span class="text-[13.5px] text-white/85">Approved</span>
                <span class="text-[25px] font-semibold leading-tight tracking-[-0.022em] tabular-nums">{{ S::tzs($application->approved_amount ?: $application->requestedAmount()) }}</span>
                <span class="text-[13.5px] text-white/85">{{ $application->studyMonths() ? 'Over ' . $application->studyMonths() . ' months' : '' }}</span>
            @elseif(! $over || $application->submissionClosed())
                <span class="text-[13.5px] text-white/85">{{ $next['label'] }}</span>
                <span class="text-[25px] font-semibold leading-tight tracking-[-0.022em] tabular-nums">{{ $next['value'] }}</span>
                @if($next['until'])<x-countdown :to="$next['until']" class="text-[17px] font-medium text-white" />@endif
                @if($next['note'])<span class="text-[13.5px] leading-snug text-white/85">{{ $next['note'] }}</span>@endif
            @else
                <span class="text-[13.5px] text-white/85">Closed</span>
                <span class="text-[25px] font-semibold leading-tight tracking-[-0.022em] tabular-nums">{{ ($dates->last()[1] ?? $application->screened_at ?? $application->updated_at)->format('j M Y') }}</span>
                <span class="text-[13.5px] text-white/85">Nothing more is due from you</span>
            @endif
        </div>
    </section>

    @if($outcomes)
        <section aria-labelledby="outcomes" class="rounded-[18px] border border-border bg-card px-6 py-5">
            <h2 id="outcomes" class="{{ $h2 }}">What GMU can decide</h2>
            <dl class="mt-3 grid gap-x-8 gap-y-3 {{ count($outcomes) === 3 ? 'md:grid-cols-3' : 'md:grid-cols-2' }}">
                @foreach($outcomes as [$what, $means])
                    <div class="border-t-[3px] pt-2.5 {{ $loop->first ? 'border-primary' : 'border-gray-300' }}"><dt class="text-[14.5px] font-semibold">{{ $what }}</dt><dd class="mt-0.5 text-[13.5px] leading-normal text-gray-700">{{ $means }}</dd></div>
                @endforeach
            </dl>
        </section>
    @endif

    @if($s === S::SHORTLISTED && ! $over)
        <section aria-labelledby="needs" class="rounded-[18px] border border-border bg-card px-6 py-5">
            <h2 id="needs" class="{{ $h2 }}">What the full proposal needs</h2>
            <ul class="mt-3 grid gap-x-8 gap-y-2.5 text-[14px] sm:grid-cols-2">
                @foreach([...['Up to ' . S::PROPOSAL_MAX_PAGES . ' pages, written online', 'A detailed quarterly budget'], ...collect($form->documents())->filter(fn ($d) => $d[1])->map(fn ($d) => $d[0])->values()] as $item)
                    <li class="flex items-start gap-2.5"><x-icon name="arrow-right" class="mt-[3px] size-3.5 shrink-0 text-primary" />{{ $item }}</li>
                @endforeach
            </ul>
            @if($form->scored())<p class="mt-3.5 text-[13.5px] text-gray-700">Scored on {{ count($form->criteria()) === 6 ? 'six' : count($form->criteria()) }} criteria. Recommended at {{ S::trimNumber($form->passMark()) }} out of {{ S::trimNumber($form->maxTotal()) }} or above.</p>@endif
        </section>
    @endif

    @if($otherCall)
        <a href="{{ route('seed.calls.show', $otherCall) }}" class="{{ $otherCall->tintClass() }} group flex flex-wrap items-center gap-x-4 gap-y-2 rounded-[18px] border border-tint-line bg-tint px-6 py-4 hover:bg-tint-chip">
            <span class="min-w-0 flex-1"><span class="block text-[13px] text-gray-700">Another call is open</span><span class="block text-[16px] font-semibold tracking-[-0.015em]">{{ $otherCall->title }}</span></span>
            @if($otherCall->concept_deadline)<span class="text-[13.5px] text-gray-700">Concept notes close {{ $otherCall->concept_deadline->format('j M Y') }}</span>@endif
            <x-icon name="arrow-right" class="size-4 text-tint-ink transition-transform group-hover:translate-x-0.5" />
        </a>
    @endif

    {{-- Reviewer feedback, by decided round, newest first; nothing until there is some --}}
    @foreach($decided as $r)
        <section class="{{ $card_ }}" @if($loop->first) id="feedback" @endif aria-label="Reviewer feedback, {{ $r->stage === 'proposal' ? 'full proposal' : 'concept note' }}, round {{ $r->number }}">
            <header class="{{ $head_ }} flex flex-wrap items-center justify-between gap-3">
                <div><h2 class="{{ $h2 }}">Reviewers’ comments on your {{ $r->stage === 'proposal' ? 'full proposal' : 'concept note' }}</h2>
                    <p class="text-[13px] text-muted-foreground">{{ $r->number > 1 || $application->rounds->where('stage', $r->stage)->count() > 1 ? 'Round ' . $r->number . ', decided ' : 'Decided ' }}{{ $r->decided_at?->format('j M Y') }}. Reviewers are shown by letter, never by name.</p></div>
                <x-badge :tone="['revise' => 'warn', 'advance' => 'ok', 'decline' => 'danger'][$r->decision]" dot>{{ ['revise' => 'Revision requested', 'advance' => $r->stage === 'proposal' ? 'Recommended' : 'Shortlisted', 'decline' => $r->stage === 'proposal' ? 'Not recommended' : 'Not shortlisted'][$r->decision] }}</x-badge>
            </header>
            @if($r->decision_note)
                <div class="border-b border-blue-100 bg-blue-50 px-6 py-4"><p class="text-[13.5px] font-semibold text-blue-700">From GMU</p><p class="mt-1 max-w-[76ch] whitespace-pre-line text-pretty text-[14.5px] leading-relaxed text-gray-900">{{ $r->decision_note }}</p></div>
            @endif
            <div class="divide-y divide-gray-100 px-6">
                @foreach($r->reviews->filter->isSubmitted()->sortBy(fn ($rv) => $rv->assignment->label) as $review)
                    @php $letter = $review->assignment->label; @endphp
                    <div class="flex gap-4 py-5">
                        <span class="grid size-9 shrink-0 place-items-center rounded-full text-[14px] font-semibold {{ $avatar[$letter] ?? 'bg-gray-100 text-gray-700' }}" aria-hidden="true">{{ $letter }}</span>
                        <div class="min-w-0 flex-1">
                            <p class="flex min-h-9 flex-wrap items-center gap-2.5 text-[14.5px] font-semibold">Reviewer {{ $letter }}@if($review->recommendation && $r->stage === 'proposal')<span class="inline-flex h-[22px] items-center rounded-md px-2 text-xs font-medium {{ $rec[$review->recommendation] ?? 'bg-gray-100 text-gray-700' }}">{{ \App\Models\Seed\SeedReview::RECOMMENDATIONS[$review->recommendation] ?? '' }}</span>@endif</p>
                            <p class="max-w-[76ch] whitespace-pre-line text-pretty text-[14.5px] leading-relaxed text-gray-800">{{ $review->comments }}</p>
                        </div>
                    </div>
                @endforeach
                @if($r->responded_at && $r->response)
                    <div class="py-5"><p class="text-[14.5px] font-semibold">Your response <span class="font-normal text-muted-foreground">{{ $r->responded_at?->format('j M Y') }}</span></p><p class="mt-1.5 max-w-[76ch] whitespace-pre-line text-[14.5px] leading-relaxed text-gray-800">{{ $r->response }}</p></div>
                @endif
            </div>
        </section>
    @endforeach

    {{-- What was sent, read only, with its sections beside it --}}
    <div class="grid items-start gap-5 lg:grid-cols-[minmax(0,1fr)_264px]">
        <article class="{{ $card_ }} min-w-0" aria-labelledby="sent">
            <header class="{{ $head_ }} flex flex-wrap items-baseline justify-between gap-x-4">
                <h2 id="sent" class="{{ $h2 }}">Your {{ $noun }}</h2>
                <p class="text-[13px] text-muted-foreground">{{ $submittedAt ? ($needs ? 'Last submitted on ' : 'As submitted on ') . $submittedAt->format('j M Y') : 'Not submitted yet' }}</p>
            </header>

            <dl id="about" class="grid scroll-mt-20 gap-x-8 gap-y-4 border-b border-border px-6 py-5 sm:grid-cols-2">
                <div><dt class="text-[13px] text-muted-foreground">Requested</dt><dd class="mt-0.5 text-[16px] font-semibold tabular-nums tracking-[-0.01em]">{{ $total ? S::tzs($total) : 'No budget yet' }}</dd><dd class="text-[13px] text-muted-foreground">The call awards {{ number_format($call->min_amount) }} to {{ number_format($call->max_amount) }}</dd></div>
                @if($form->mentorWords() !== null)
                    <div><dt class="text-[13px] text-muted-foreground">Mentor</dt><dd class="mt-0.5 text-[16px] font-semibold tracking-[-0.01em]">{{ $application->mentor_name ?: 'Not named yet' }}</dd><dd class="text-[13px] text-muted-foreground">{{ collect([$application->mentor_designation, $application->mentor_centre])->filter()->implode(', ') }}</dd></div>
                @endif
                @if($shown === 'concept')
                    @if($application->mentor_suitability)<div class="sm:col-span-2"><dt class="text-[13px] text-muted-foreground">The mentor’s expertise</dt><dd class="mt-0.5 max-w-[76ch] whitespace-pre-line text-[14.5px] leading-relaxed">{{ $application->mentor_suitability }}</dd></div>@endif
                    @if($form->coInvestigatorWords() !== null && filled($application->conceptField('co_investigators')))<div class="sm:col-span-2"><dt class="text-[13px] text-muted-foreground">Co-investigators or collaborators</dt><dd class="mt-0.5 max-w-[76ch] whitespace-pre-line text-[14.5px] leading-relaxed">{{ $application->conceptField('co_investigators') }}</dd></div>@endif
                    @if($priorRule = $form->priorGrant())
                        <div class="sm:col-span-2"><dt class="text-[13px] text-muted-foreground">An earlier grant above USD {{ number_format($priorRule['usd']) }} as Principal Investigator</dt><dd class="mt-0.5 text-[14.5px]">{{ ['no' => 'No', 'yes' => 'Yes'][$application->priorLargeGrant()] ?? 'Not answered' }}@if($application->priorLargeGrant() === 'yes' && filled($application->conceptField('prior_grant_details'))). {{ $application->conceptField('prior_grant_details') }}@endif</dd></div>
                    @endif
                @endif
            </dl>

            <div class="px-6">
                @foreach($sections as $key => [$heading])
                    @php
                        $text = $application->sectionText($shown, $key);
                        $choice = $shown === 'concept' ? ($form->choices()[$key] ?? null) : null;
                    @endphp
                    <section id="read-{{ $key }}" class="scroll-mt-20 border-b border-gray-100 py-6">
                        <h3 class="text-[16px] font-semibold tracking-[-0.01em]">{{ $heading }}</h3>
                        @if($choice)<p class="mt-2 text-[14.5px] leading-relaxed text-gray-800">{{ $choice['question'] }} <b class="font-semibold">{{ $choice['options'][$application->choice($key)] ?? 'Not answered' }}</b></p>@endif
                        @if($text !== '')<p class="mt-2 max-w-[76ch] whitespace-pre-line text-pretty text-[15px] leading-[1.7] text-gray-800">{{ $text }}</p>
                        @elseif(! $choice)<p class="mt-2 text-[14.5px] text-muted-foreground">Not written yet</p>@endif
                    </section>
                @endforeach
                @if(filled($refs))
                    <section id="read-references" class="scroll-mt-20 border-b border-gray-100 py-6"><h3 class="text-[16px] font-semibold tracking-[-0.01em]">References</h3><p class="mt-2 max-w-[76ch] whitespace-pre-line text-[14px] leading-relaxed text-gray-800">{{ $refs }}</p></section>
                @endif
                <section id="read-budget" class="scroll-mt-20 py-6">
                    <h3 class="text-[16px] font-semibold tracking-[-0.01em]">{{ $shown === 'concept' ? 'Estimated budget' : 'Detailed budget' }}</h3>
                    @if($total)
                        <table class="mt-2 w-full text-[14.5px]">
                            <thead class="sr-only"><tr><th>Item</th><th>Amount in TZS</th></tr></thead>
                            <tbody>
                                @foreach($application->budgetLines($shown) as $budgetLine)
                                    <tr><td class="border-b border-gray-100 py-2.5 pr-4">{{ $budgetLine->item }}@if($shown === 'proposal')<span class="block text-[13px] text-muted-foreground">{{ S::BUDGET_CATEGORIES[$budgetLine->category] ?? '' }}</span>@endif</td><td class="whitespace-nowrap border-b border-gray-100 py-2.5 text-right font-mono text-[14px] tabular-nums">{{ number_format($budgetLine->total()) }}</td></tr>
                                @endforeach
                            </tbody>
                            <tfoot><tr><td class="py-3 pr-4 font-semibold">Total</td><td class="whitespace-nowrap py-3 text-right font-mono text-[15px] font-semibold tabular-nums">{{ S::tzs($total) }}</td></tr></tfoot>
                        </table>
                    @else<p class="mt-2 text-[14.5px] text-muted-foreground">No budget yet</p>@endif
                </section>
                @if($shown === 'proposal' && $application->documents->isNotEmpty())
                    <section id="read-documents" class="scroll-mt-20 border-t border-gray-100 py-6">
                        <h3 class="text-[16px] font-semibold tracking-[-0.01em]">Supporting documents</h3>
                        <ul class="mt-2 divide-y divide-gray-100">
                            @foreach($application->documents as $doc)
                                <li><a class="flex items-center gap-3 py-3 hover:text-primary" href="{{ route('seed.applications.documents.download', [$application, $doc]) }}"><span class="grid size-9 shrink-0 place-items-center rounded-lg bg-muted font-mono text-[11px] font-medium text-muted-foreground">{{ strtoupper(pathinfo($doc->file_name, PATHINFO_EXTENSION)) }}</span><span class="min-w-0 flex-1"><span class="block text-[14.5px] font-medium">{{ $doc->kindLabel() }}</span><span class="block truncate text-[13px] text-muted-foreground">{{ $doc->file_name }}</span></span><x-icon name="download" class="text-subtle" /></a></li>
                            @endforeach
                        </ul>
                    </section>
                @endif
            </div>
        </article>

        <aside class="flex flex-col gap-5 max-lg:order-first lg:sticky lg:top-[68px]">
            <nav aria-label="Sections" class="{{ $card_ }} max-lg:hidden">
                <h2 class="border-b border-border bg-muted px-5 py-3 text-[14.5px] font-semibold">In this {{ $noun }}</h2>
                <ul class="max-h-[62vh] overflow-y-auto p-2 text-[13.5px]">
                    @foreach(collect($sections)->map(fn ($x) => $x[0])->mapWithKeys(fn ($h, $k) => ['read-' . $k => $h])->when(filled($refs), fn ($c) => $c->put('read-references', 'References'))->put('read-budget', 'Budget')->when($shown === 'proposal' && $application->documents->isNotEmpty(), fn ($c) => $c->put('read-documents', 'Documents')) as $anchor => $name)
                        <li><a href="#{{ $anchor }}" class="block rounded-lg px-3 py-1.5 leading-snug text-gray-700 hover:bg-gray-100 hover:text-foreground">{{ $name }}</a></li>
                    @endforeach
                </ul>
            </nav>
            @if($dates->count() > 1)
                <section class="{{ $card_ }}">
                    <h2 class="border-b border-border bg-muted px-5 py-3 text-[14.5px] font-semibold">So far</h2>
                    <ul class="px-5 py-1.5 text-[13.5px]">
                        @foreach($dates as [$what, $when])<li class="flex items-baseline justify-between gap-3 border-b border-gray-100 py-2.5 last:border-0"><span class="leading-snug">{{ $what }}</span><span class="whitespace-nowrap tabular-nums text-muted-foreground">{{ $when->format('j M Y') }}</span></li>@endforeach
                    </ul>
                </section>
            @endif
        </aside>
    </div>
</div>
@endsection
