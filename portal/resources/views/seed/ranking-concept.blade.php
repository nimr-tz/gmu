@extends('layouts.app')

{{--
    GMU's ranking of the concept notes, in the shape of the full proposals' ranking
    (seed/ranking): the reviewers' mean plus GMU's own mark for mentorship, best first, for GMU to
    shortlist from. There is no pass mark, so no line is drawn. A note is ranked once both
    reviewers and GMU have marked it, so none sits low for a mark still to come;
    GMU decides each one on its own page, with the reviews in view.
    Expects $call, $rows (RankingController::rankConcept) and the counts.
--}}

@php
    use App\Support\SeedGrant as S;
    $form     = $call->form();
    $criteria = $form->criteria('concept');
    $gmuMark  = $form->gmuCriterion();
    $maxTotal = max(1, $form->conceptMax());
    $cols = 5 + ($criteria ? 1 : 0) + ($gmuMark ? 1 : 0) + (isset($criteria['science']) ? 1 : 0);
    $tieBreak = collect($form->tieBreak('concept'))->map(fn ($k) => mb_strtolower($criteria[$k][0]));
    $tile = 'rounded-[14px] px-[18px] py-4 shadow-lift';
    $th   = 'h-10 border-b border-border px-3 text-[12.5px] font-medium text-muted-foreground';
    $td   = 'border-b border-gray-100 px-3 py-3.5';
    $lineDrawn = false;
@endphp

@section('title', 'Ranking')
@section('context', 'Grants · Ranking · ' . $call->code)
@section('topbar-colour', 'bg-foreground')

@section('content')
<div class="-mx-4 -mt-5 flex flex-wrap items-start justify-between gap-5 bg-foreground px-7 pb-[100px] pt-5 text-white lg:-mx-6 lg:-mt-6">
    <div class="flex min-w-0 max-w-[820px] flex-col gap-2">
        <h1 class="text-[30px] font-semibold leading-tight tracking-[-0.025em] text-white">Rank and shortlist</h1>
        <p class="text-[15px] text-gray-300">Concept notes ranked by {{ $gmuMark ? 'the reviewers’ mean score plus GMU’s mark for mentorship' : 'the reviewers’ mean score' }}. Open a note to shortlist it, send it for revision or close it.</p>
    </div>
    <div class="flex flex-wrap justify-end gap-2">
        @include('seed.partials.ranking-switch', ['shown' => 'concept'])
        @include('seed.partials.call-picker', ['dark' => true])
    </div>
</div>

<div class="-mt-[72px] flex flex-col gap-5">
    <dl class="grid grid-cols-2 gap-3.5 lg:grid-cols-4">
        <div class="{{ $tile }} border border-border bg-card"><dt class="text-[12.5px] text-muted-foreground">Ranked</dt><dd class="mt-1 text-[26px] font-semibold tracking-[-0.02em]">{{ $rankedCount }}</dd><dd class="mt-0.5 text-[12.5px] text-muted-foreground">{{ $gmuMark ? 'Marked by both reviewers and GMU' : 'Scored by both reviewers' }}</dd></div>
        <div class="{{ $tile }} border border-border bg-card"><dt class="text-[12.5px] text-muted-foreground">Still to be ranked</dt><dd class="mt-1 text-[26px] font-semibold tracking-[-0.02em]">{{ $toCome }}</dd><dd class="mt-0.5 text-[12.5px] text-muted-foreground">{{ match (true) { $toMark > 0 => $toMark . ' need GMU’s mentorship mark', $toCome > 0 => 'They may change the order', default => 'Every note is in' } }}</dd></div>
        <div class="{{ $tile }} border border-border bg-card"><dt class="text-[12.5px] text-muted-foreground">Shortlisted</dt><dd class="mt-1 text-[26px] font-semibold tracking-[-0.02em] text-ok-ink">{{ $shortlisted }}</dd><dd class="mt-0.5 text-[12.5px] text-muted-foreground">Invited to write the full proposal</dd></div>
        <div class="{{ $tile }} border {{ $toDecide ? 'border-warn bg-warn text-amber-950' : 'border-border bg-card' }}"><dt class="text-[12.5px] font-medium">Waiting for GMU’s decision</dt><dd class="mt-1 text-[26px] font-semibold tracking-[-0.02em]">{{ $toDecide }}</dd><dd class="mt-0.5 text-[12.5px]">{{ $toDecide ? 'Both reviews are in' : 'Nothing to decide' }}</dd></div>
    </dl>

    <section class="{{ $call->tintClass() }} overflow-hidden rounded-[14px] border border-tint-line">
        <header class="flex flex-wrap items-center gap-2.5 border-b border-tint-line bg-tint px-[18px] py-3.5">
            <span class="rounded-md bg-tint-chip px-1.5 py-0.5 font-mono text-xs font-medium text-tint-ink">{{ $call->code }}</span>
            <div class="min-w-0 flex-1"><h2 class="text-sm font-semibold">{{ $call->title }}</h2><p class="text-[13px] text-muted-foreground">{{ $criteria ? 'Scored out of ' . S::trimNumber($maxTotal) . ' on ' . collect($criteria)->pluck(0)->when($gmuMark, fn ($c) => $c->push($gmuMark[0]))->map(fn ($c) => mb_strtolower($c))->join(', ', ' and ') : 'This call does not score its concept notes' }}</p></div>
        </header>
        @if($rows->isEmpty())
            <div class="bg-card px-5 py-12 text-center">
                <p class="text-[14.5px] font-semibold">No concept notes to rank yet</p>
                <p class="mt-1 text-[13px] text-muted-foreground">Concept notes appear here once GMU sends them to reviewers, and are ranked when both reviews are in.</p>
            </div>
        @else
            <div class="overflow-x-auto bg-card">
                <table class="w-full min-w-[980px] border-collapse text-left text-sm">
                    <thead><tr>
                        <th class="{{ $th }} w-16 pl-[18px]">Rank</th>
                        <th class="{{ $th }} w-[34%]">Concept note</th>
                        @if($criteria)<th class="{{ $th }}">Total /{{ S::trimNumber($maxTotal) }}</th>@endif
                        <th class="{{ $th }}">{{ $criteria ? 'Reviewers’ mean /' . S::trimNumber($form->maxTotal('concept')) : 'Reviewers' }}</th>
                        @if($gmuMark)<th class="{{ $th }} text-right">Mentorship /{{ S::trimNumber($gmuMark[2]) }}</th>@endif
                        @isset($criteria['science'])<th class="{{ $th }} text-right">Scientific quality /{{ S::trimNumber($criteria['science'][2]) }}</th>@endisset
                        <th class="{{ $th }} text-right">Budget, TZS</th>
                        <th class="{{ $th }} pr-[18px]">Status</th>
                    </tr></thead>
                    <tbody>
                        @foreach($rows as $i => $row)
                            @php
                                $a = $row['application']; $means = $row['means']; $score = $row['score'];
                                $in = $a->latestRound('concept')->reviews->filter->isSubmitted()->sortBy(fn ($r) => $r->assignment->label);
                            @endphp
                            @if($criteria && ! $lineDrawn && ! $means)
                                @php $lineDrawn = true; @endphp
                                <tr><td colspan="{{ $cols }}" class="bg-gray-100 px-[18px] py-2 text-[12.5px] font-semibold text-foreground">Not ranked yet</td></tr>
                            @endif
                            <tr class="bg-card">
                                <td class="{{ $td }} pl-[18px]">@if($means)<span class="grid size-7 place-items-center rounded-lg bg-blue-50 text-[13px] font-semibold text-ok-ink">{{ $i + 1 }}</span>@else<span class="text-subtle">—</span>@endif</td>
                                <td class="{{ $td }} max-w-[420px]">
                                    <a href="{{ route('seed.submissions.show', [$a, 'step' => 2]) }}" class="text-sm font-medium leading-snug hover:text-ok-ink">{{ $a->title }}</a>
                                    <p class="mt-0.5 text-[13px] text-muted-foreground"><span class="font-mono text-xs">{{ $a->reference }}</span> · {{ $a->pi->name }}{{ $a->pi->research_center ? ' · ' . $a->pi->research_center : '' }}</p>
                                </td>
                                @if($criteria)<td class="{{ $td }}">
                                    @if($means)
                                        <div class="flex items-center gap-3">
                                            <span class="w-10 text-[15px] font-semibold tabular-nums">{{ S::trimNumber($means['total']) }}</span>
                                            <span class="h-2 w-[90px] overflow-hidden rounded-full bg-gray-100" role="img" aria-label="Score {{ S::trimNumber($means['total']) }} of {{ S::trimNumber($maxTotal) }}"><span class="block h-full rounded-full bg-primary" style="width: {{ min(100, $means['total'] / $maxTotal * 100) }}%"></span></span>
                                        </div>
                                    @else
                                        <span class="text-[13px] text-muted-foreground">{{ match (true) {
                                            $a->status === S::CONCEPT_REVISION => 'Being revised; scored again after',
                                            $score['count'] >= 2 && $gmuMark && $score['development'] === null => 'Mark mentorship to rank it',
                                            $in->count() >= 2 => 'Reviewed without scores',
                                            default => $in->count() . ' of 2 reviews in',
                                        } }}</span>
                                    @endif
                                </td>@endif
                                <td class="{{ $td }}">
                                    <span class="flex items-center gap-1.5">
                                        @if($criteria && $score['count'] >= 2)<b class="mr-1 min-w-8 font-mono font-semibold">{{ S::trimNumber($score['reviewers']) }}</b>@endif
                                        @forelse($in as $review)<span class="inline-flex h-[22px] items-center gap-1.5 whitespace-nowrap rounded-md bg-gray-100 px-2 text-xs font-medium text-gray-700">{{ $review->assignment->label }}@if($criteria && $review->total !== null)<b class="font-mono font-semibold text-foreground">{{ S::trimNumber($review->total) }}</b>@else in @endif</span>@empty<span class="text-subtle">—</span>@endforelse
                                    </span>
                                </td>
                                @if($gmuMark)<td class="{{ $td }} text-right">
                                    @if($score['development'] !== null)<span class="font-mono">{{ S::trimNumber($score['development']) }}</span>
                                    @elseif($a->canMarkDevelopment())<a href="{{ route('seed.submissions.show', [$a, 'step' => 2]) }}" class="font-medium text-primary hover:underline" aria-label="Mark mentorship on {{ $a->reference }}">Mark</a>
                                    @else<span class="text-subtle">—</span>@endif
                                </td>@endif
                                @isset($criteria['science'])<td class="{{ $td }} text-right font-mono">{{ $means ? S::trimNumber($means['science']) : '—' }}</td>@endisset
                                <td class="{{ $td }} text-right font-mono">{{ number_format($a->budgetTotal('concept')) }}</td>
                                <td class="{{ $td }} pr-[18px]">@include('seed.partials.status', ['application' => $a])</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
        <footer class="border-t border-border bg-gray-50 px-[18px] py-3 text-[13px] text-muted-foreground">{{ $tieBreak->isNotEmpty() ? 'Ties go to the higher score for ' . $tieBreak->implode(', then ') . '. ' : '' }}Concept notes have no pass mark, and shortlisting does not guarantee an award.</footer>
    </section>
</div>
@endsection
