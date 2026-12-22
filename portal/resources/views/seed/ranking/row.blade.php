{{--
    One rung of GMU's ladder: rank, title, whose it is, its total, what it asks for and what it needs.
    The whole row opens it beside the ladder; only a recommended proposal has a tick.
    Expects $row, $sign, $on (those ticked to begin with), $max, $m, $concept, $form, $gmu, $call, $openId, $stage,
    and $science (its maximum and, on full proposals, the minimum), or null when the call does not score it.
--}}
@php
    use App\Models\Seed\SeedApproval;
    use App\Support\CallMoney;
    use App\Support\SeedGrant as S;
    $a = $row['application']; $needs = $row['needs']; $id = $a->id; $quiet = $needs === 'out';
    $pct = fn ($n) => min(100, max(0, $n / $max * 100));
    $in = $a->latestRound($stage)?->reviews->filter->isSubmitted()->count() ?? 0;
    // Why it has no rank yet, in a few words.
    $why = $row['means'] ? null : match (true) {
        in_array($a->status, [S::CONCEPT_REVISION, S::PROPOSAL_REVISION], true) => 'Being revised',
        $a->status === S::PROPOSAL_SUBMITTED => 'Not reviewed yet',
        $concept && $in >= 2 && $row['score']['count'] < 2 => 'No scores given',
        $row['unmarked'] && $in >= 2 => 'Needs your mark',
        $in >= 2 => 'No scores given',
        default => $in . ' of 2 reviews in',
    };
@endphp
<li x-show="show === 'all' || show === '{{ $needs }}'" class="relative flex items-center gap-3 border-b border-gray-100 px-5 py-3 transition-colors last:border-b-0"
    :class="open === {{ $id }} ? 'bg-office-soft' : 'hover:bg-gray-50'">
    <span class="absolute inset-y-0 left-0 w-[3px] bg-office" x-show="open === {{ $id }}" @if($id !== $openId) x-cloak @endif></span>
    @if($needs === 'sign')
        <input type="checkbox" form="sign-off" name="ids[]" value="{{ $id }}" x-model.number="on" @checked($on->contains($id)) class="checkbox relative z-10 size-5 accent-office" aria-label="Sign off {{ $a->reference }}">
    @elseif($sign->isNotEmpty())
        <span class="w-5 shrink-0"></span>
    @endif
    <span class="w-7 shrink-0 text-center text-[17px] font-semibold tabular-nums tracking-[-0.02em] {{ $row['rank'] && ! $quiet ? 'text-foreground' : 'text-subtle' }}">{{ $row['rank'] ?? '–' }}</span>
    <div class="min-w-0 flex-1">
        <a href="{{ route('seed.ranking', ['call' => $call->id, 'stage' => $stage, 'open' => $id]) }}" x-on:click.prevent="pick({{ $id }})" :aria-current="open === {{ $id }} ? 'true' : null"
           class="line-clamp-3 text-[14px] font-medium leading-snug outline-none after:absolute after:inset-0 focus-visible:after:ring-2 focus-visible:after:ring-inset focus-visible:after:ring-ring {{ $quiet ? 'text-muted-foreground' : '' }}">{{ $a->title }}</a>
        <p class="mt-0.5 truncate text-[12.5px] text-muted-foreground">{{ $a->pi?->name }}{{ $a->pi?->research_center ? ' · ' . $a->pi->research_center : '' }}</p>
        @if($needs === 'sign' && ($sent = CallMoney::returned($a)))<p class="mt-0.5 text-[12.5px] font-medium text-warn-ink">Returned by the {{ SeedApproval::LEVELS[$sent->level] }}</p>@endif
    </div>
    <div class="w-[68px] shrink-0 max-sm:hidden">
        @if($row['means'])
            <p class="text-[13.5px] font-semibold tabular-nums {{ $quiet ? 'text-muted-foreground' : '' }}">{{ S::trimNumber($row['means']['total']) }}</p>
            <div class="relative mt-1.5 flex h-1.5 rounded-full bg-gray-200" aria-hidden="true">
                @if($concept && $gmu && $row['score']['development'] !== null)
                    <span class="rounded-l-full bg-tint-solid" style="width: {{ $pct($row['score']['reviewers']) }}%"></span><span class="rounded-r-full bg-office" style="width: {{ $pct($row['score']['development']) }}%"></span>
                @else
                    <span class="rounded-full {{ $quiet || (! $concept && ! $row['passes']) ? 'bg-gray-400' : 'bg-tint-solid' }}" style="width: {{ $pct($row['means']['total']) }}%"></span>
                @endif
                @unless($concept)<span class="absolute -inset-y-1 w-0.5 bg-foreground" style="left: {{ $pct($form->passMark()) }}%" title="The pass mark, {{ S::trimNumber($form->passMark()) }}"></span>@endunless
            </div>
        @else
            <p class="text-[12.5px] leading-snug text-muted-foreground">{{ $why }}</p>
        @endif
    </div>
    @if($science)
        @php $sci = $row['means']['science'] ?? null; $low = $sci !== null && $science['min'] !== null && $sci < $science['min']; @endphp
        <p class="w-[72px] shrink-0 pl-1 text-[13.5px] tabular-nums max-sm:hidden"
           @if($sci !== null) title="Scientific quality and methods: {{ S::trimNumber($sci) }} of {{ S::trimNumber($science['max']) }}{{ $low ? ', under the ' . S::trimNumber($science['min']) . ' a proposal needs' : '' }}" @endif>
            @if($sci !== null)
                <span class="font-semibold {{ $low ? 'text-danger-ink' : ($quiet ? 'text-muted-foreground' : '') }}">{{ S::trimNumber($sci) }}</span>
            @else
                <span class="text-subtle">–</span>
            @endif
        </p>
    @endif
    <p class="w-12 shrink-0 text-right text-[13.5px] font-medium tabular-nums {{ $quiet ? 'text-muted-foreground' : '' }}">{{ $m($row['amount']) }}</p>
    <div class="flex w-[146px] shrink-0 justify-end max-md:hidden">
        @if($concept && $needs === 'decide')
            {{-- Shortlist it from here, without scrolling to the decision beside the ladder. It can be changed until release. --}}
            <form method="POST" action="{{ route('seed.submissions.decide', $a) }}" class="relative z-10">
                @csrf
                <input type="hidden" name="from" value="ranking"><input type="hidden" name="item" value="{{ $id }}"><input type="hidden" name="show" :value="show">
                <x-button type="submit" name="decision" value="advance" icon="check" aria-label="Shortlist {{ $a->title }}">Shortlist</x-button>
            </form>
        @elseif(in_array($needs, ['decide', 'assign', 'mark'], true))
            <span class="inline-flex h-[24px] items-center rounded-md bg-office px-2 text-xs font-semibold text-white">{{ ['decide' => 'Decide', 'assign' => $concept ? 'Pick a reviewer' : 'Pick reviewers', 'mark' => 'Mark it'][$needs] }}</span>
        @elseif($held = $a->heldResult())
            <span class="flex flex-col items-end gap-0.5"><x-badge :tone="$held === 'advance' ? 'ok' : 'danger'" dot>{{ S::STATUS_LABELS[$held === 'advance' ? S::SHORTLISTED : S::CONCEPT_DECLINED] }}</x-badge><span class="text-[12px] text-muted-foreground">Not told yet</span></span>
        @elseif($concept && $needs === 'through')
            <x-badge tone="ok" dot>{{ S::STATUS_LABELS[S::SHORTLISTED] }}</x-badge>
        @else
            @include('seed.partials.status', ['application' => $a])
        @endif
    </div>
</li>
