@extends('layouts.app')

{{--
    GMU's ranking, for both stages: one ladder on the left, best first, and the chosen application's marks
    and decision beside it, so GMU never leaves the ranking to act on it. On full proposals GMU ticks what
    goes up to the DRCP; the money bar and the line on the ladder move with the ticks. (The DRCP and the DG
    read theirs: seed.ranking-readonly.) Picking another one fetches its panel (seed/ranking/panel).
    Expects what RankingController::ladder gives.
--}}

@php
    use App\Http\Controllers\SeedGrant\RankingController as R;
    use App\Support\SeedGrant as S;
    $form = $call->form();
    $concept = $stage === 'concept';
    $scored = $form->scored($stage);
    $max  = max(1, $concept ? $form->conceptMax() : $form->maxTotal());
    $m    = fn ($n) => S::trimNumber(round($n / 1e6, 1)) . 'M';
    $gmu  = $concept ? $form->gmuCriterion() : null;
    $noun = $concept ? 'concept note' : 'full proposal';
    $n    = fn ($needs) => $counts[$needs] ?? 0;
    $many = fn ($count, $what) => $count . ' ' . str($what)->plural($count);
    // Scientific quality has its own column: the call breaks ties on it first, and a proposal needs half its marks.
    $criteria = $form->criteria($stage);
    $science = isset($criteria['science']) ? ['max' => $criteria['science'][2], 'min' => $concept ? null : ($form->minimums()['science'] ?? null)] : null;
    $ties = collect($form->tieBreak($stage))->map(fn ($key) => mb_strtolower($criteria[$key][0]));
    $ties = $ties->isEmpty() ? '' : ' Ties go to the higher score on ' . ($ties->count() > 1 ? $ties->slice(0, -1)->implode(', ') . ', then ' . $ties->last() : $ties->first()) . '.';
    $ticked = $sign->whereIn('id', $on)->sum('amount');
    $to   = ['drcp' => 'the DRCP', 'dg' => 'the Director General'][$nextAfterGmu] ?? null;
    $openId = $open ? $open['application']->id : null;

    // What the page is for right now, said first.
    $headline = match (true) {
        $rows->isEmpty() => 'Nothing to rank yet',
        $n('sign') > 0   => ($n('sign') === 1 ? 'One proposal is' : $n('sign') . ' proposals are') . ' ready to sign off',
        $concept && $list->ready() => 'Ready to release the results',
        $concept && $n('decide') > 0 && $list->in->isEmpty() => 'Pick the notes to shortlist',
        ! $concept && $n('decide') > 0 => ($n('decide') === 1 ? 'One ' . $noun . ' is' : $n('decide') . ' ' . str($noun)->plural() . ' are') . ' ready to decide',
        $n('assign') > 0 => $many($n('assign'), $noun) . ' ' . ($n('assign') === 1 ? 'needs' : 'need') . ($concept ? ' a reviewer' : ' reviewers'),
        $n('mark') > 0   => $many($n('mark'), $noun) . ' ' . ($n('mark') === 1 ? 'needs' : 'need') . ' your mentorship mark',
        $n('wait') > 0   => $rows->where('needs', 'wait')->every(fn ($row) => in_array($row['application']->status, [S::CONCEPT_REVISION, S::PROPOSAL_REVISION], true)) ? 'Waiting for ' . $many($n('wait'), 'revision') : 'Waiting for the reviewers',
        $n('decide') > 0 => $many($n('decide'), $noun) . ' reviewed and not picked',
        default          => $concept ? 'Every concept note is decided' : 'Every full proposal is decided',
    };
    $under = $concept
        ? 'Concept notes, best first: the reviewers’ mean' . ($gmu ? ' plus GMU’s mark for mentorship' : '') . '. Shortlist the ones that go forward; the rest need nothing.' . $ties
        : 'Full proposals by the reviewers’ mean score.' . $ties . ' ' . ($n('sign') ? 'Tick what goes up' . ($to ? ' to ' . $to : '') . '; the line shows how far the money reaches.' : 'Pick one to see its marks and where it stands.');

    // The ladder in parts: ranked, below the pass mark, and those not ranked yet.
    $part = fn ($row) => match (true) { ! $row['means'] => 'later', ! $concept && ! $row['passes'] => 'below', default => 'ranked' };
    $filters = collect(array_keys(R::NEEDS))->filter(fn ($key) => $n($key))
        ->mapWithKeys(fn ($key) => [$key => is_array(R::NEEDS[$key]) ? R::NEEDS[$key][$stage] : R::NEEDS[$key]]);
@endphp

@section('title', 'Ranking')
@section('context', 'Grants · Ranking · ' . $call->code)
@section('topbar-colour', 'bg-office')
@section('own-flash', '1')

@section('content')
<div x-data="ranking(@js(['open' => $openId, 'show' => $show, 'stage' => $stage, 'panels' => route('seed.ranking'), 'sign' => $sign, 'on' => $on, 'money' => $money['left'] ?? null]))" class="{{ $call->tintClass() }}">
    <div class="-mx-4 -mt-5 flex flex-wrap items-start justify-between gap-5 bg-office px-7 pb-[92px] pt-5 text-white lg:-mx-6 lg:-mt-6">
        <div class="flex min-w-0 flex-1 basis-[420px] flex-col gap-2">
            <h1 class="text-balance text-[30px] font-semibold leading-tight tracking-[-0.025em] text-white">{{ $headline }}</h1>
            <p class="max-w-[72ch] text-pretty text-[15px] text-office-bright">{{ $under }}</p>
        </div>
        <div class="flex flex-wrap justify-end gap-2">
            @include('seed.partials.ranking-switch', ['shown' => $stage])
            @include('seed.partials.call-picker', ['dark' => true])
        </div>
    </div>

    <div class="-mt-[68px] flex flex-col gap-4">
        @if(session('success'))
            <div role="status" x-data="{ shown: true }" x-show="shown" class="flex items-center gap-3 rounded-xl bg-card px-4 py-3 shadow-lift ring-1 ring-border">
                <span class="grid size-[22px] shrink-0 place-items-center rounded-full bg-pass text-white"><x-icon name="check" class="size-3" /></span>
                <span class="flex-1 text-[13.5px] font-medium">{{ session('success') }}</span>
                <button type="button" x-on:click="shown = false" class="text-[13px] font-medium text-muted-foreground hover:text-foreground">Dismiss</button>
            </div>
        @endif

        {{-- The call's money: full proposals only. --}}
        @if($money && $rows->isNotEmpty())
            <section class="rounded-2xl bg-card px-6 py-5 shadow-lift ring-1 ring-border" aria-label="The call’s money">
                <div class="mb-3 flex flex-wrap items-end justify-between gap-x-6 gap-y-1">
                    <div class="min-w-0 text-[13.5px]">@include('seed.partials.call-tag')</div>
                    @if($money['envelope'])
                        @php $left = $money['left'] - $ticked; @endphp
                        <p class="text-[13.5px]"><span class="text-[26px] font-semibold leading-none tabular-nums tracking-[-0.03em]" x-text="short(Math.abs(left))">{{ $m(abs($left)) }}</span>
                            <span x-text="left < 0 ? 'more than the call has' : 'left of {{ $m($money['envelope']) }}'" :class="left < 0 ? 'font-medium text-danger-ink' : 'text-muted-foreground'">{{ $left < 0 ? 'more than the call has' : 'left of ' . $m($money['envelope']) }}</span></p>
                    @else
                        <a href="{{ route('seed.calls.edit', $call) }}" class="text-[13px] font-medium text-primary hover:underline">Set this call’s funds</a>
                    @endif
                </div>
                @include('seed.partials.money-bar', ['asked' => $sign->sum('amount')])
            </section>
        @endif

        {{-- Concept notes: what the shortlisted ones take of the call's money, following every choice; under it,
             how the shortlist stands and the way to release it. Decisions are held until then. --}}
        @if($concept && ($rows->isNotEmpty() || $list->held()->isNotEmpty() || $call->shortlist_released_at))
        <section class="rounded-2xl bg-card shadow-lift ring-1 ring-border" aria-label="The shortlist and the call’s money">
        @if($rows->isNotEmpty())
            @php $asked = (int) $chosen->sum('amount'); $has = (int) $call->envelope; $full = max(1, $has, $asked); $rest = $has - $asked; @endphp
            <div class="px-6 pb-4 pt-5">
                <div class="mb-3 flex flex-wrap items-end justify-between gap-x-6 gap-y-1">
                    <p class="text-[13.5px] text-muted-foreground"><span class="text-[26px] font-semibold leading-none tabular-nums tracking-[-0.03em] text-foreground">{{ $m($asked) }}</span>
                        {{ $chosen->isEmpty() ? 'used: nobody is shortlisted yet' : 'asked for by the ' . $chosen->count() . ' shortlisted' }}</p>
                    @if($has)
                        <p class="text-[13.5px]"><span class="text-[26px] font-semibold leading-none tabular-nums tracking-[-0.03em]">{{ $m(abs($rest)) }}</span>
                            <span class="{{ $rest < 0 ? 'font-medium text-danger-ink' : 'text-muted-foreground' }}">{{ $rest < 0 ? 'more than the call’s ' . $m($has) : 'left of ' . $m($has) }}</span></p>
                    @else
                        <a href="{{ route('seed.calls.edit', $call) }}" class="text-[13px] font-medium text-primary hover:underline">Set this call’s funds</a>
                    @endif
                </div>
                @if($has)
                    <div class="relative flex h-7 overflow-hidden rounded-lg bg-gray-100" aria-hidden="true">
                        @foreach($chosen as $row)<span class="border-r border-white bg-office" style="width: {{ $row['amount'] / $full * 100 }}%" title="{{ $row['application']->title }}: {{ S::tzs($row['amount']) }}"></span>@endforeach
                        @if($rest < 0)<span class="absolute inset-y-0 w-[3px] bg-danger" style="left: {{ $has / $full * 100 }}%"></span>@endif
                    </div>
                    @if($rest < 0)<p class="mt-2.5 flex items-center gap-1.5 text-[12.5px] text-gray-700"><span class="h-3 w-[3px] bg-danger"></span>All the call has, {{ $m($has) }}</p>@endif
                @endif
            </div>
        @endif
        @if($list->held()->isNotEmpty() || $call->shortlist_released_at)
            <div class="flex flex-wrap items-center gap-x-8 gap-y-3 px-6 py-4 {{ $rows->isNotEmpty() ? 'border-t border-gray-100' : '' }}">
                @if($list->hasOwnOf(auth()->user()))
                    <p class="text-[13.5px] text-gray-700">Decisions are held until they are released to everyone at once. Your own concept note is in this call, so someone else in GMU does that.</p>
                @elseif($list->held()->isNotEmpty())
                    <dl class="flex flex-wrap gap-x-8 gap-y-2">
                        @foreach([['Shortlisted', $list->in->count()], ['Not shortlisted', $list->declining()->count()], ['Not fully reviewed', $list->open->count()]] as [$what, $count])
                            <div><dt class="text-[13px] text-muted-foreground">{{ $what }}</dt><dd class="text-[26px] font-semibold leading-tight tabular-nums tracking-[-0.03em]">{{ $count }}</dd></div>
                        @endforeach
                    </dl>
                    <p class="min-w-0 flex-1 basis-[260px] text-pretty text-[13.5px] text-gray-700">{{ $list->blocked() ?? 'Every review is in and nobody has been told yet. The notes you did not pick go out as not shortlisted.' }}</p>
                    <x-button :href="route('seed.shortlist', $call)" :variant="$list->ready() ? 'primary' : 'secondary'" size="lg" icon="mail">{{ $list->ready() ? 'Release the results' : 'See the shortlist so far' }}</x-button>
                @else
                    <p class="min-w-0 flex-1 text-[13.5px] text-gray-700">The results went out on {{ $call->shortlist_released_at->format('j M Y') }}{{ $call->shortlistReleaser ? ', released by ' . $call->shortlistReleaser->name : '' }}. {{ $list->through->count() }} shortlisted, {{ $list->declined->count() }} not shortlisted.</p>
                    <x-button :href="route('seed.shortlist', $call)" size="lg" iconRight="arrow-right">See the shortlist</x-button>
                @endif
            </div>
        @endif
        </section>
        @endif

        @if($own)
            <p class="flex items-center gap-2.5 rounded-2xl bg-card px-5 py-3 text-[13.5px] text-gray-700 shadow-lift ring-1 ring-border"><x-icon name="info" class="size-4 shrink-0 text-office" />Your own application in this call is left out here. Someone else in GMU has to handle it.</p>
        @endif

        @if($rows->isEmpty())
            <section class="rounded-2xl bg-card px-6 py-16 text-center shadow-lift ring-1 ring-border">
                <span class="mx-auto grid size-12 place-items-center rounded-2xl bg-office-soft text-office"><x-icon name="list-ordered" class="size-5" /></span>
                <p class="mt-4 text-[16px] font-semibold">{{ $concept ? 'No concept notes to rank yet' : 'No full proposals yet' }}</p>
                <p class="mx-auto mt-1 max-w-[52ch] text-[13.5px] text-muted-foreground">{{ $concept
                    ? 'They appear here once you send them to reviewers, and are ranked when both reviews' . ($gmu ? ' and your mentorship mark' : '') . ' are in.'
                    : 'They appear here once shortlisted applicants send them' . ($call->proposal_deadline ? ', due ' . $call->proposal_deadline->format('j M Y') : '') . '.' }}{{ $toCome ? ' ' . $many($toCome, $concept ? 'note' : 'applicant') . ' ' . ($concept ? ($toCome === 1 ? 'is' : 'are') . ' not with reviewers yet.' : ($toCome === 1 ? 'is' : 'are') . ' writing now.') : '' }}</p>
            </section>
        @else
        <div class="grid items-start gap-4 xl:grid-cols-[minmax(0,13fr)_minmax(0,10fr)]">
            {{-- The ladder --}}
            <section class="min-w-0 overflow-clip rounded-2xl bg-card shadow-lift ring-1 ring-border" aria-label="The ranking">
                <header class="flex flex-wrap items-center gap-1.5 border-b border-border px-4 py-3" role="group" aria-label="Show">
                    <button type="button" x-on:click="only('all')" :aria-pressed="show === 'all'" class="inline-flex h-8 items-center gap-1.5 rounded-lg px-2.5 text-[13px] font-medium transition-colors" :class="show === 'all' ? 'bg-office text-white' : 'text-gray-700 hover:bg-office-soft'">All <span class="tabular-nums opacity-70">{{ $rows->count() }}</span></button>
                    @foreach($filters as $key => $label)
                        <button type="button" x-on:click="only('{{ $key }}', {{ $rows->firstWhere('needs', $key)['application']->id }})" :aria-pressed="show === '{{ $key }}'" class="inline-flex h-8 items-center gap-1.5 rounded-lg px-2.5 text-[13px] font-medium transition-colors" :class="show === '{{ $key }}' ? 'bg-office text-white' : 'text-gray-700 hover:bg-office-soft'">{{ $label }} <span class="tabular-nums opacity-70">{{ $n($key) }}</span></button>
                    @endforeach
                </header>
                @unless($scored)<p class="border-b border-border bg-muted px-5 py-2.5 text-[13px] text-gray-700">This call does not score its {{ str($noun)->plural() }}, so they are listed and not ranked.</p>@endunless
                <ol class="flex flex-col">
                    @if($scored && $rows->isNotEmpty())
                        <li aria-hidden="true" class="flex items-center gap-3 border-b border-border px-5 py-2 text-[12px] font-medium text-muted-foreground">
                            @if($sign->isNotEmpty())<span class="w-5 shrink-0"></span>@endif
                            <span class="w-7 shrink-0 text-center">#</span>
                            <span class="min-w-0 flex-1">{{ ucfirst($noun) }}</span>
                            <span class="w-[68px] shrink-0 max-sm:hidden">Score</span>
                            @if($science)<span class="w-[72px] shrink-0 whitespace-nowrap max-sm:hidden" title="{{ $criteria['science'][0] }}, out of {{ S::trimNumber($science['max']) }}">Science <span class="font-normal">/ {{ S::trimNumber($science['max']) }}</span></span>@endif
                            <span class="w-12 shrink-0 text-right">Asks</span>
                            <span class="w-[146px] shrink-0 text-right max-md:hidden">Where it is</span>
                        </li>
                    @endif
                    @foreach($rows as $i => $row)
                        @php $here = $part($row); $first = $i === 0 || $part($rows[$i - 1]) !== $here; @endphp
                        @if($first && $here === 'below')
                            <li x-show="show === 'all'" class="flex items-center gap-3 bg-gray-50 px-5 py-2.5 text-[12.5px] text-gray-700"><b class="shrink-0 font-semibold text-foreground">Below the pass mark</b><span class="h-px flex-1 bg-border"></span><span class="shrink-0">{{ S::trimNumber($form->passMark()) }} overall{{ $form->minimumsPhrase() }}</span></li>
                        @elseif($first && $here === 'later' && $scored)
                            <li x-show="show === 'all'" class="flex items-center gap-3 bg-gray-50 px-5 py-2.5 text-[12.5px] text-gray-700"><b class="shrink-0 font-semibold text-foreground">Not ranked yet</b><span class="h-px flex-1 bg-border"></span><span class="shrink-0">{{ $toMark ? $toMark . ' ' . ($toMark === 1 ? 'needs' : 'need') . ' your mentorship mark' : 'They may still change the order' }}</span></li>
                        @endif
                        @if($row['needs'] === 'sign' && $money['envelope'])
                            <li x-show="show === 'all' && line === {{ $row['application']->id }}" x-cloak class="flex items-center gap-3 px-5 py-2 text-[12.5px]"><b class="shrink-0 font-semibold text-danger-ink">The money ends here</b><span class="flex-1 border-t-2 border-dashed border-danger"></span></li>
                        @endif
                        @if($endsAt === $row['application']->id)
                            <li x-show="show === 'all' || show === '{{ $row['needs'] }}'" class="flex items-center gap-3 px-5 py-2 text-[12.5px]"><b class="shrink-0 font-semibold text-danger-ink">The call’s {{ $m($call->envelope) }} ends here</b><span class="flex-1 border-t-2 border-dashed border-danger"></span><span class="shrink-0 text-muted-foreground">at what they ask</span></li>
                        @endif
                        @include('seed.ranking.row')
                        {{-- The money reaches everyone shortlisted: the line stays, and says what is left. --}}
                        @if($concept && ! $endsAt && $call->envelope && $chosen->last() && $chosen->last()['application']->is($row['application']))
                            <li x-show="show === 'all' || show === 'through'" class="flex items-center gap-3 border-b border-gray-100 px-5 py-2 text-[12.5px]"><b class="shrink-0 font-semibold text-office">The call’s {{ $m($call->envelope) }} covers {{ $chosen->count() === 1 ? 'the one shortlisted' : 'all ' . $chosen->count() . ' shortlisted' }}</b><span class="flex-1 border-t-2 border-dashed border-office"></span><span class="shrink-0 font-medium tabular-nums text-gray-700">{{ $m($call->envelope - $chosen->sum('amount')) }} left</span></li>
                        @endif
                    @endforeach
                </ol>
                @if($toCome)
                    <p x-show="show === 'all'" class="border-t border-border px-5 py-3 text-[13px] text-muted-foreground">{{ $concept
                        ? $many($toCome, 'more note') . ' ' . ($toCome === 1 ? 'is' : 'are') . ' still to go to reviewers.'
                        : $many($toCome, 'more applicant') . ' ' . ($toCome === 1 ? 'is' : 'are') . ' writing a full proposal' . ($call->proposal_deadline ? ', due ' . $call->proposal_deadline->format('j M Y') : '') . '.' }}</p>
                @endif
                @if($sign->isNotEmpty())
                    <form id="sign-off" method="POST" action="{{ route('seed.ranking.send') }}" class="sticky bottom-0 flex flex-wrap items-center gap-x-4 gap-y-2 border-t border-border bg-card px-5 py-3.5">
                        @csrf
                        <button type="submit" :disabled="! on.length" class="inline-flex h-11 items-center gap-2 rounded-xl bg-office px-5 text-[14px] font-semibold text-white hover:bg-office-deep disabled:cursor-not-allowed disabled:bg-gray-200 disabled:text-gray-600"><x-icon name="send" class="size-4" /><span x-text="on.length ? 'Sign off ' + on.length + '{{ $to ? ' and send to ' . $to : '' }}' : 'Tick at least one'">{{ $to ? 'Sign off and send to ' . $to : 'Sign off' }}</span></button>
                        <span class="text-[13px] text-muted-foreground">Applicants are not told yet.</span>
                    </form>
                @endif
            </section>

            {{-- The chosen one --}}
            <div x-ref="panels" class="min-w-0 scroll-mt-16 xl:sticky xl:top-16" aria-live="polite">
                <div data-panel="{{ $openId }}" x-show="open === {{ $openId }}">@include('seed.ranking.panel', $panel)</div>
                <div x-show="loading" x-cloak class="grid h-64 place-items-center rounded-2xl bg-card text-[13.5px] text-muted-foreground shadow-lift ring-1 ring-border">Opening…</div>
            </div>
        </div>
        @endif
    </div>
</div>
@endsection
