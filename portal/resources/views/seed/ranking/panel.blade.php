{{--
    One application beside GMU's ladder: its total and rank, how the reviewers marked it, what they wrote,
    and last what GMU does with it now: sign it off, decide, mark mentorship, or see who holds it.
    Fetched on its own when picked, so it stands alone. Expects RankingController::panelData.
--}}
@php
    use App\Http\Controllers\SeedGrant\ApprovalsController as A;
    use App\Models\Seed\SeedApproval;
    use App\Models\Seed\SeedReview;
    use App\Services\SeedGrant\Workflow as W;
    use App\Support\CallMoney;
    use App\Support\SeedGrant as S;
    $a = $application; $concept = $stage === 'concept'; $needs = $row['needs']; $gmu = $concept ? $form->gmuCriterion() : null;
    $dots = ['A' => 'bg-violet-600', 'B' => 'bg-sky-600', 'C' => 'bg-pink-600', 'D' => 'bg-indigo-600'];
    $marked = $d['criteria']->contains(fn ($c) => $c['marks']->isNotEmpty());
    $wrote = $d['reviews']->filter(fn ($r) => $r['review']);
    $late = fn ($r) => $r['due'] && ($concept ? $r['due']->isPast() : $r['due']->copy()->endOfDay()->isPast());
    $rec = ['accept' => 'pass', 'revise' => 'warn', 'reject' => 'danger'];
    $record = route('seed.submissions.show', $concept ? [$a, 'step' => 2] : $a);
    $back = CallMoney::returned($a);
    $head = 'border-t border-border px-5 pt-4 text-[13.5px] font-semibold';
@endphp
<article class="{{ $call->tintClass() }} overflow-clip rounded-2xl bg-card shadow-lift ring-1 ring-border" aria-label="{{ $a->reference }}">
<div class="xl:max-h-[calc(100vh-5rem)] xl:overflow-y-auto xl:[scrollbar-width:thin]">
    <header class="flex items-start justify-between gap-5 px-5 pb-4 pt-5">
        <div class="min-w-0">
            <p class="flex flex-wrap items-center gap-x-3 gap-y-1 text-[13px]"><span class="font-mono text-xs text-muted-foreground">{{ $a->reference }}</span><a href="{{ $record }}" class="inline-flex items-center gap-1 font-medium text-primary hover:underline">Open the whole {{ $concept ? 'note' : 'proposal' }}<x-icon name="arrow-right" class="size-3.5" /></a></p>
            <h2 class="mt-1.5 text-balance text-[18px] font-semibold leading-snug tracking-[-0.02em]">{{ $a->title }}</h2>
            <p class="mt-1 text-[13px] text-muted-foreground">{{ collect([$a->pi?->name, $a->pi?->research_center])->filter()->implode(' · ') }}</p>
        </div>
        <div class="shrink-0 text-right">
            @if($d['total'] !== null)
                <p class="leading-none"><span class="text-[42px] font-semibold tabular-nums tracking-[-0.05em] text-office">{{ S::trimNumber($d['total']) }}</span><span class="text-[14px] text-muted-foreground"> / {{ S::trimNumber($d['of']) }}</span></p>
                <p class="mt-1.5 text-[13px]">@if($row['rank'])Ranked <b class="font-semibold">{{ $row['rank'] }}</b> of {{ $of }}@else<span class="text-muted-foreground">{{ $wrote->count() < W::MIN_REVIEWERS ? 'From ' . $wrote->count() . ' review so far' : 'Not ranked now' }}</span>@endif</p>
            @elseif(($d['score']['reviewers'] ?? null) !== null)
                <p class="text-[26px] font-semibold leading-none tabular-nums tracking-[-0.03em]">{{ S::trimNumber($d['score']['reviewers']) }}<span class="text-[13px] font-normal tracking-normal text-muted-foreground"> / {{ S::trimNumber($form->maxTotal('concept')) }}</span></p>
                <p class="mt-1.5 text-[13px] text-muted-foreground">From reviewers so far</p>
            @endif
        </div>
    </header>

    <dl class="flex flex-wrap items-center gap-x-6 gap-y-1.5 px-5 pb-4 text-[13px]">
        <div class="flex gap-1.5"><dt class="text-muted-foreground">Asks for</dt><dd class="font-semibold tabular-nums">{{ S::tzs($row['amount']) }}</dd></div>
        @if($d['pass'] !== null && $row['rank'])<div class="font-medium {{ $d['meets'] ? 'text-pass-ink' : 'text-danger-ink' }}"><dt class="sr-only">Pass mark</dt><dd>{{ $d['meets'] ? 'Meets the pass mark of ' . S::trimNumber($d['pass']) : ($d['total'] < $d['pass'] ? 'Below the pass mark of ' . S::trimNumber($d['pass']) : 'Below the least it needs on one criterion') }}</dd></div>@endif
    </dl>

    @if($marked || ($gmu && $d['score']['development'] !== null))
        <div class="border-t border-border px-5 py-4">
            @include('seed.partials.marks')
            @if($d['widest'])<p class="mt-3 text-[13px] text-muted-foreground">They differ most on {{ lcfirst($d['widest']['name']) }}: {{ S::trimNumber($d['widest']['gap']) }} {{ $d['widest']['gap'] == 1 ? 'mark' : 'marks' }} apart.</p>@endif
        </div>
    @endif

    {{-- What the reviewers wrote; names are GMU's only. --}}
    @if($d['reviews']->isNotEmpty())
        <ul class="flex flex-col divide-y divide-gray-100 border-t border-border">
            @foreach($d['reviews'] as $r)
                <li class="flex gap-3 px-5 py-3.5">
                    <span class="mt-0.5 grid size-[22px] shrink-0 place-items-center rounded-full text-[11px] font-semibold text-white {{ $dots[$r['label']] ?? 'bg-gray-500' }}" aria-hidden="true">{{ $r['label'] }}</span>
                    <div class="min-w-0 flex-1">
                        <p class="flex flex-wrap items-center gap-x-2 text-[13px]"><b class="font-semibold">{{ $r['name'] }}</b>
                            @if($r['review'])
                                @if($r['review']->total !== null)<span class="tabular-nums text-muted-foreground">gave {{ S::trimNumber($r['review']->total) }}</span>@endif
                                @if(! $concept && isset($rec[$r['review']->recommendation]))<x-badge :tone="$rec[$r['review']->recommendation]">{{ SeedReview::RECOMMENDATIONS[$r['review']->recommendation] }}</x-badge>@endif
                            @else<span class="{{ $late($r) ? 'font-medium text-danger-ink' : 'text-muted-foreground' }}">{{ $late($r) ? 'late since ' : 'has until ' }}{{ $r['due']?->format($concept ? 'j M Y H:i' : 'j M Y') }}</span>@endif</p>
                        @if($r['review']?->comments)<p class="mt-1 whitespace-pre-line text-pretty text-[13.5px] leading-relaxed text-gray-800">{{ $r['review']->comments }}</p>@endif
                        @if($r['review']?->confidential_note)<p class="mt-2 flex gap-2 rounded-lg bg-gray-100 px-3 py-2 text-[13px] leading-normal text-gray-700"><x-icon name="lock" class="mt-0.5 size-3.5 shrink-0" /><span><b class="font-semibold text-foreground">Only for GMU.</b> {{ $r['review']->confidential_note }}</span></p>@endif
                    </div>
                </li>
            @endforeach
        </ul>
    @endif

    {{-- Now what: the one thing GMU does with it here, or who holds it. --}}
    @if($row['unmarked'])
        <h3 class="{{ $head }}">Your mark for mentorship</h3>
        <div class="px-5 pb-5 pt-3">@include('dashboard.work.mentorship', ['row' => ['model' => $a, 'call' => $call], 'save' => 'Save the mark', 'narrow' => true, 'from' => 'ranking'])</div>
    @endif
    @if($concept && ($needs === 'decide' || $a->heldResult()))
        <h3 class="{{ $head }}">Your decision</h3>
        @include('seed.partials.shortlist-choice', ['from' => 'ranking'])
    @elseif($needs === 'decide')
        <h3 class="{{ $head }}">Your decision</h3>
        @include('seed.partials.decision', ['meets' => $d['meets'], 'from' => 'ranking'])
    @elseif($needs === 'sign')
        <div class="flex flex-col gap-3 border-t border-border bg-office-soft px-5 py-4">
            @if($back)<x-alert tone="warn" :title="'The ' . SeedApproval::LEVELS[$back->level] . ' returned it on ' . $back->created_at->format('j M Y')">{{ $back->note }}</x-alert>@endif
            <p class="text-[13.5px] text-gray-800" x-text="on.includes({{ $a->id }}) ? 'Ticked. It goes up when you sign off below the ranking.' : 'Not ticked, so it stays here when you sign off the others.'"></p>
            <div class="flex flex-wrap items-center gap-2">
                <button type="button" x-on:click="tick({{ $a->id }})" class="inline-flex h-10 items-center gap-2 rounded-xl px-4 text-[13.5px] font-semibold transition-colors" :class="on.includes({{ $a->id }}) ? 'bg-card ring-1 ring-inset ring-gray-300 hover:bg-gray-50' : 'bg-office text-white hover:bg-office-deep'"><span x-text="on.includes({{ $a->id }}) ? 'Leave it out for now' : 'Tick it to go up'"></span></button>
                <a href="{{ route('seed.approvals.show', $a) }}" class="inline-flex h-10 items-center px-2 text-[13.5px] font-medium text-office hover:underline">Sign it off alone, with a note</a>
            </div>
        </div>
    @elseif(! $concept && in_array($needs, ['up', 'through'], true))
        <h3 class="{{ $head }}">Where it stands</h3>
        <ol class="flex flex-col px-5 pb-5 pt-2">
            @foreach($form->approvalLevels() as $level)
                @php $ap = $a->approvals->where('level', $level)->where('decision', '!=', 'returned')->sortByDesc('id')->first(); $now = $a->status === A::QUEUE_STATUS[$level]; if ($now) { $ap = null; } @endphp
                <li class="flex gap-3">
                    <span class="flex flex-col items-center"><span class="mt-1 grid size-6 shrink-0 place-items-center rounded-full text-[11px] font-semibold {{ $ap ? 'bg-pass text-white' : ($now ? 'bg-warn text-amber-950' : 'bg-gray-100 text-muted-foreground') }}">@if($ap)<x-icon name="check" class="size-3" />@else{{ $loop->iteration }}@endif</span>@unless($loop->last)<span class="w-0.5 flex-1 {{ $ap ? 'bg-pass' : 'bg-gray-200' }}"></span>@endunless</span>
                    <div class="min-w-0 flex-1 pb-3.5 pt-1 text-[13.5px]"><b class="font-semibold">{{ SeedApproval::LEVELS[$level] }}</b>
                        <span class="{{ $now ? 'font-medium text-warn-ink' : 'text-muted-foreground' }}">{{ $ap ? SeedApproval::DECISIONS[$ap->decision] . ' by ' . ($ap->decider?->name ?? 'a former user') . ', ' . $ap->created_at->format('j M Y') : ($now ? 'has it now' : 'comes after') }}</span>
                        @if($ap?->note)<p class="mt-1 text-pretty text-[13px] text-gray-700">{{ $ap->note }}</p>@endif</div>
                </li>
            @endforeach
        </ol>
    @elseif($needs !== 'mark')
        <div class="flex flex-wrap items-center gap-x-3 gap-y-1.5 border-t border-border bg-muted px-5 py-3.5 text-[13.5px] text-gray-700">
            @include('seed.partials.status')
            <span class="min-w-0 flex-1">{{ match ($a->status) {
                S::PROPOSAL_SUBMITTED => 'It needs reviewers before it can be ranked.',
                S::CONCEPT_REVIEW => $needs === 'assign' ? 'A reviewer’s place is empty. Pick someone else for it.' : 'You decide once every review is in.',
                S::PROPOSAL_REVISION  => $a->pi?->name . ' is revising it' . ($d['round']?->response_due_at ? ', due ' . $d['round']->response_due_at->format('j M Y') : '') . '. The same reviewers then score it again.',
                S::CONCEPT_REVISION   => $a->pi?->name . ' is revising it. It is scored again after that.',
                S::PROPOSAL_REVIEW => 'You decide once every review is in.',
                default => $d['round']?->decided_at ? 'Decided on ' . $d['round']->decided_at->format('j M Y') . '.' : '',
            } }}</span>
            @if($needs === 'assign')<x-button :href="$record" variant="primary">Choose reviewers</x-button>@endif
            @if($needs === 'out' && $d['round']?->decision_note)<p class="w-full text-pretty text-[13px]">{{ $d['round']->decision_note }}</p>@endif
        </div>
    @endif
</div>
</article>
