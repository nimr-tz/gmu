@extends('layouts.app')

{{--
    One application as GMU sees it (the owner, 15 Dec 2026): the screening design's
    header and the eight steps on top, and below them what the step needs. It opens
    on the step the application is at; a step already done opens its record when
    clicked on the track, and History lists everything in order.
      0 Concept note   the note, section by section
      1 GMU screening  the screening design: note, checks, judgement, decision
      2 Concept review and 4 Scored review   rounds, reviewers, the decision
      3 Full proposal  the proposal as sent
      5 Approval       GMU, then the DRCP, then the DG
      6 Agreement and 7 Awarded   issue, accept, signed copy
--}}

@php
    use App\Support\SeedGrant as S;
    use App\Services\SeedGrant\Workflow as W;

    $call   = $application->call;
    $form   = $call->form();
    $s      = $application->status;
    $pi     = $application->pi;
    $isCurrent = $shown === $current;

    // What the step partials share (as the record page had them).
    $open   = $application->openRound();
    $means  = $application->meanScores();
    $maxTotal = $form->maxTotal() ?: 100;
    $meets  = $means ? $application->meetsThreshold() : null;
    $stageShort = $stage === 'concept' ? 'concept note' : 'full proposal';
    $active = $application->activeAssignments($stage)->count();
    $canAssign = in_array($s, [S::SCREENED, S::CONCEPT_REVIEW, S::CONCEPT_REVISION, S::PROPOSAL_SUBMITTED, S::PROPOSAL_REVIEW, S::PROPOSAL_REVISION], true);
    $nextLevel = $form->nextApprovalLevel('gmu');
    $later = collect($form->approvalLevels())->reject(fn ($l) => $l === 'gmu')->map(fn ($l) => ['drcp' => 'the DRCP', 'dg' => 'the Director General'][$l]);
    $sendLabel = ['drcp' => 'Send to the DRCP', 'dg' => 'Send to the Director General'][$nextLevel] ?? 'Approve';
    $roundNo = ($application->latestRound($stage)?->number ?? 0) + 1;
    $due = fn ($d) => $d?->format('j M Y') ?? '—';
    $avatar = ['A' => 'bg-violet-50 text-violet-700', 'B' => 'bg-sky-100 text-sky-700', 'C' => 'bg-pink-100 text-pink-700', 'D' => 'bg-warn-soft text-warn-ink'];
    $recBadge = ['accept' => 'bg-pass-soft text-pass-ink', 'revise' => 'bg-warn-soft text-warn-ink', 'reject' => 'bg-danger-soft text-danger-ink'];
    $action = 'overflow-hidden rounded-2xl border border-warn-line bg-card shadow-lift';
    $actionHead = 'border-b border-warn-line bg-warn-soft px-[18px] py-3.5';
    $ink = 'h-11 w-full rounded-[9px] bg-office text-sm font-medium text-white hover:bg-office-deep disabled:cursor-not-allowed disabled:bg-gray-200 disabled:text-gray-500';
    $shared = compact('call', 'form', 's', 'pi', 'isCurrent', 'open', 'means', 'maxTotal', 'meets', 'stageShort', 'active', 'canAssign',
        'nextLevel', 'later', 'sendLabel', 'roundNo', 'due', 'avatar', 'recBadge', 'action', 'actionHead', 'ink');

    // The header's line above the title says which page of the application this is.
    $eyebrow = match (true) {
        $shown === 'history' => 'History',
        $shown === 1 => $s === S::SUBMITTED ? 'Concept note screening' : 'Screening record',
        default => 'Step ' . ($shown + 1) . ' of 8 · ' . S::TRACK[$shown][0],
    };
    $stepLink = fn (int $i) => route('seed.submissions.show', [$application, 'step' => $i]);

    // The four figures. The last one follows the stage: length, reviews in, or the mean score.
    $firstSent = $application->firstConceptSubmittedAt();
    $corrected = $application->screenings->contains('result', 'return')
        && $firstSent?->format('Y-m-d H:i:s') !== $application->concept_submitted_at?->format('Y-m-d H:i:s');
    $sentAt = $application->proposal_submitted_at ?? $application->concept_submitted_at;
@endphp

@section('title', $application->reference)
@section('context', 'Grants · Submissions · ' . $application->reference)
{{-- No ink top bar here: the header below is ink, and the two would run together (the owner, 15 Dec 2026). --}}
@section('own-flash', '1')

@section('content')
<div class="flex flex-col gap-4">

    @if(session('success'))
        <div role="status" class="flex items-center gap-3 rounded-xl border border-pass-line bg-pass-soft px-4 py-3.5 text-pass-ink">
            <span class="grid size-[22px] shrink-0 place-items-center rounded-full bg-pass text-white"><x-icon name="check" class="size-3" /></span>
            <span class="flex-1 text-[13.5px] font-medium">{{ session('success') }}</span>
            <a href="{{ route('seed.submissions.index', ['call' => $application->seed_call_id]) }}" class="text-[13px] font-semibold hover:underline">Back to submissions</a>
        </div>
    @endif

    {{-- Where it is: one solid ink panel (the owner, 15 Dec 2026), at one with the top bar and the
         note's outline; the call keeps its hue on the call tag. Key-figure cards below stay pale. --}}
    <div class="flex flex-col gap-5 rounded-xl bg-office px-5 pb-4 pt-[18px] text-white">
        <header class="flex flex-wrap items-end justify-between gap-x-6 gap-y-3">
            <div class="flex min-w-0 flex-[1_1_520px] flex-col gap-1.5">
                <span class="flex flex-wrap items-center gap-2 text-[13px] text-office-bright">
                    @include('seed.partials.call-tag', ['call' => $call, 'short' => true])
                    {{ $eyebrow }}
                </span>
                <h1 class="text-balance text-[22px] font-semibold leading-[30px] tracking-[-0.02em] text-white">{{ $application->title ?: 'Untitled' }}</h1>
                <p class="flex flex-wrap items-center gap-x-2 gap-y-1 text-[13.5px] text-office-bright">
                    <span class="font-mono text-[12.5px] text-office-bright">{{ $application->reference }}</span>
                    <span aria-hidden="true">·</span><span class="font-medium text-white">{{ $pi->name }}</span>
                    @if($pi->designation || $pi->research_center)<span aria-hidden="true">·</span><span>{{ collect([$pi->designation, $pi->research_center])->filter()->implode(', ') }}</span>@endif
                    @include('seed.partials.status')
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                @if($s === S::SUBMITTED && $position)
                    <nav class="flex items-center gap-2" aria-label="Notes waiting in this call">
                        <span class="text-[13px] text-office-bright"><b class="font-semibold text-white">{{ $position }} of {{ $waiting->count() }}</b> waiting in this call</span>
                        <x-button variant="secondary" icon="chevron-left" :href="$previous ? route('seed.submissions.show', $previous) : null" :disabled="! $previous">Previous</x-button>
                        <x-button variant="secondary" iconRight="chevron-right" :href="$next ? route('seed.submissions.show', $next) : null" :disabled="! $next">Next</x-button>
                    </nav>
                @endif
                <x-button variant="secondary" icon="history" :href="route('seed.submissions.show', [$application, 'step' => 'history'])">History</x-button>
            </div>
        </header>
        @include('seed.partials.track', ['stepLink' => $stepLink, 'shown' => $shown, 'dark' => true])
    </div>

    <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        @if($application->proposal_submitted_at)
            <x-kpi tone="sky" title="Full proposal sent" :value="$application->proposal_submitted_at->format('j M Y')" :note="'at ' . $application->proposal_submitted_at->format('H:i') . ' EAT'" />
        @else
            <x-kpi tone="sky" :title="$corrected ? 'Corrected concept note' : 'Submitted'" :value="$sentAt?->format('j M Y') ?? 'Not yet'"
                   :note="$sentAt ? 'at ' . $sentAt->format('H:i') . ' EAT' : 'Still a draft'" />
        @endif
        @if($form->mentorWords() !== null)
            <x-kpi tone="violet" title="Mentor" :value="$application->mentor_name ?: 'Not named'"
                   :note="collect([$application->mentor_designation, $application->mentor_centre])->filter()->implode(', ') ?: null" />
        @else
            {{-- No mentor in this call: the applicant's time at NIMR fills the slot, the measure an early-career grant turns on. --}}
            @php
                $firstIn = $application->pi->first_appointment_date;
                $served  = $firstIn?->diff($application->concept_submitted_at ?? now());
                $limit   = $form->serviceYears();
            @endphp
            <x-kpi tone="violet" title="Years at NIMR" :value="$served ? $served->y . ' y ' . $served->m . ' m' : 'Not recorded'"
                   :note="$firstIn ? 'Since ' . $firstIn->format('j M Y') . ($limit !== null ? ' · the call allows ' . $limit : '') : 'No first appointment date in the profile'" />
        @endif
        <x-kpi tone="blue" title="Requested" :value="S::tzs($application->requestedAmount())" />
        @if($means)
            <x-kpi tone="pink" title="Mean score" :value="S::trimNumber($means['total']) . ' / ' . S::trimNumber($maxTotal)"
                   :note="$meets ? 'Above the funding line of ' . S::trimNumber($form->passMark()) : 'Below the funding line of ' . S::trimNumber($form->passMark())" />
        @elseif($standing ?? null)
            <x-kpi tone="pink" title="Score" :value="S::trimNumber($standing['means']['total']) . ' / ' . S::trimNumber($form->conceptMax())"
                   :note="'Ranked ' . $standing['rank'] . ' of ' . $standing['of'] . ' concept notes'" />
        @elseif(($score['count'] ?? 0) >= W::MIN_REVIEWERS && $score['total'] === null)
            <x-kpi tone="pink" title="Reviewers’ mean" :value="S::trimNumber($score['reviewers']) . ' / ' . S::trimNumber($form->maxTotal('concept'))" note="Mentorship is not marked yet" />
        @elseif($open && $stage === 'proposal')
            <x-kpi tone="pink" title="Reviews in" :value="$open->reviews->filter->isSubmitted()->count() . ' of ' . $application->activeAssignments()->count()" :note="'Due ' . $due($open->due_at)" />
        @else
            <x-kpi tone="pink" title="Length" :value="$application->pageEstimate('concept') . ' pages'" />
        @endif
    </div>

    @if($shown !== 'history' && ! $isCurrent)
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-border bg-muted px-4 py-3">
            <span class="text-[13.5px] text-gray-700">You are looking at a step already done. The application is now at <b class="font-semibold text-foreground">{{ S::TRACK[$current][0] }}</b>: {{ $application->statusLabel() }}.</span>
            <x-button variant="primary" iconRight="chevron-right" :href="route('seed.submissions.show', $application)">Go to the current step</x-button>
        </div>
    @endif

    @if($shown === 'history')
        @include('seed.submission.history')
    @elseif($shown === 1)
        @include('seed.submission.screening', $shared)
    @elseif($shown === 2)
        @include('seed.submission.concept-review', $shared)
    @elseif($shown === 4)
        @include('seed.submission.review', $shared + ['viewStage' => 'proposal'])
    @elseif($shown === 3)
        <div class="flex flex-col gap-4">
            @if($isCurrent)@include('seed.submission.status-box', $shared)@endif
            @if($application->proposal)
                <x-card title="The full proposal" :description="'As ' . $pi->name . ' sent it' . ($application->proposal_submitted_at ? ' on ' . $application->proposal_submitted_at->format('j M Y') : '')" icon="file-text" icon-tone="violet">
                    @include('seed.partials.content', ['stage' => 'proposal'])
                </x-card>
            @endif
        </div>
    @elseif($shown === 5)
        @include('seed.submission.approval', $shared)
    @elseif($shown >= 6)
        @include('seed.submission.agreement', $shared)
    @else
        <div class="flex flex-col gap-4">
            @if($isCurrent)@include('seed.submission.status-box', $shared)@endif
            @include('seed.submission.note')
        </div>
    @endif
</div>
@endsection
