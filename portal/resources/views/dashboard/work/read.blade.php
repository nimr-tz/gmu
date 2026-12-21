{{--
    Screening: one concept note at a time. What the study is about in the applicant's own words,
    and the figures against the call's limits, so GMU knows the note before opening it to decide.
    Expects $pile, $days. data: DeskWork::note().
--}}
@php use App\Support\SeedGrant as S; @endphp
<div x-data="{ at: 0 }" class="flex flex-1 flex-col">
    @include('dashboard.work.rail', ['rows' => $pile['rows']])
    @foreach($pile['rows'] as $i => $row)
        @php
            $a = $row['model']; $fact = $pile['data'][$i]; $call = $row['call'];
            $where = max(0, min(100, ($fact['asked'] - $call->min_amount) / max(1, $call->max_amount - $call->min_amount) * 100));
        @endphp
        <article x-show="at === {{ $i }}" @if($i) x-cloak @endif class="flex flex-1 flex-col gap-6 px-6 py-5 xl:flex-row">
            <div class="flex min-w-0 flex-1 flex-col">
                @include('dashboard.work.heading')
                <p class="mt-5 text-[13px] font-medium text-office">The problem, in {{ $row['person'] ?? 'the applicant' }}’s words</p>
                <p class="mt-1.5 max-w-[62ch] text-pretty font-serif text-[16px] leading-[1.65] text-gray-800">{{ Str::words($fact['problem'], 70) ?: 'No answer was written.' }}</p>
                <div class="mt-auto flex flex-wrap items-center gap-x-4 gap-y-2 pt-6">
                    <a href="{{ $row['url'] }}" class="inline-flex h-11 items-center gap-2 rounded-xl bg-office px-5 text-[14px] font-semibold text-white hover:bg-office-deep">Read it and decide<x-icon name="arrow-right" class="size-4" /></a>
                    <span class="text-[13px] text-muted-foreground">Sent {{ $a->concept_submitted_at?->format('j M Y') }}{{ $fact['returned'] ? ', after GMU asked for corrections' : '' }}</span>
                </div>
            </div>
            <dl class="flex shrink-0 flex-col gap-6 xl:w-[236px] xl:border-l xl:border-border xl:pl-6">
                @foreach($fact['unmet'] as $bad)
                    <div class="rounded-xl bg-danger-soft px-3.5 py-3 text-danger-ink"><dt class="text-[13px] font-semibold">{{ $bad['label'] }}: {{ $bad['value'] }}</dt><dd class="mt-0.5 text-[12.5px] leading-snug">{{ $bad['evidence'] }}</dd></div>
                @endforeach
                <div>
                    <dt class="text-[13px] text-muted-foreground">Budget asked for</dt>
                    <dd class="mt-0.5 text-[19px] font-semibold tabular-nums tracking-[-0.02em]">{{ S::tzs($fact['asked']) }}</dd>
                    <dd class="relative mt-3 h-1.5 rounded-full bg-gray-200" aria-hidden="true"><span class="absolute top-1/2 size-3.5 -translate-x-1/2 -translate-y-1/2 rounded-full bg-office ring-[3px] ring-white" style="left: {{ $where }}%"></span></dd>
                    <dd class="mt-2.5 flex justify-between text-[12px] tabular-nums text-muted-foreground"><span>{{ S::trimNumber($call->min_amount / 1e6) }}M</span><span>{{ S::trimNumber($call->max_amount / 1e6) }}M allowed</span></dd>
                </div>
                @if($fact['service'])
                    <div>
                        <dt class="text-[13px] text-muted-foreground">Time at NIMR</dt>
                        <dd class="mt-0.5 text-[19px] font-semibold tracking-[-0.02em]">{{ $fact['service']['text'] }}</dd>
                        <dd class="mt-2.5 h-1.5 overflow-hidden rounded-full bg-gray-200" aria-hidden="true"><span class="block h-full rounded-full bg-office" style="width: {{ $fact['service']['share'] * 100 }}%"></span></dd>
                        <dd class="mt-2 text-[12px] text-muted-foreground">The call allows {{ $fact['service']['limit'] }} years</dd>
                    </div>
                @endif
                @if($a->mentor_name)<div><dt class="text-[13px] text-muted-foreground">Mentor</dt><dd class="mt-0.5 text-[14px] font-medium leading-snug">{{ $a->mentor_name }}</dd><dd class="text-[12.5px] text-muted-foreground">{{ $a->mentor_centre }}</dd></div>@endif
            </dl>
        </article>
    @endforeach
</div>
