{{--
    The reviewers' marks on one line for each criterion, so agreement and disagreement show at once.
    A dark tick is the least a proposal needs on that criterion. On a concept note GMU's own mark comes
    last. Expects $d (DeskWork::marks), $gmu (the call's gmuCriterion, or null) and $dots, each reviewer's colour.
--}}
@php
    use App\Support\SeedGrant as S;
    $line = 'grid items-center gap-x-4 gap-y-1 grid-cols-[minmax(0,1fr)_64px] xl:grid-cols-[minmax(0,4fr)_minmax(0,5fr)_64px]';
    $rule = 'absolute inset-x-0 top-1/2 h-1 -translate-y-1/2 rounded-full bg-gray-200';
@endphp
<dl class="flex flex-col gap-3.5">
    @foreach($d['criteria'] as $c)
        @php $spot = fn ($mark) => $c['max'] > 0 ? min(100, $mark / $c['max'] * 100) : 0; $mean = $c['marks']->isEmpty() ? null : round($c['marks']->avg('mark'), 1); $low = $mean !== null && $c['min'] !== null && $mean < $c['min']; @endphp
        <div class="{{ $line }}">
            <dt class="text-[13.5px] leading-snug">{{ $c['name'] }}@if($low)<span class="block text-[12.5px] font-medium text-danger-ink">Needs at least {{ S::trimNumber($c['min']) }}</span>@endif</dt>
            <dd class="relative mx-3 h-6 max-xl:order-last max-xl:col-span-2">
                <span class="{{ $rule }}"></span>
                @if($c['min'] !== null)<span class="absolute inset-y-0.5 w-0.5 -translate-x-1/2 bg-foreground" style="left: {{ $spot($c['min']) }}%" title="At least {{ S::trimNumber($c['min']) }} is needed"></span>@endif
                @if($c['gap'] > 0)<span class="absolute top-1/2 h-1 -translate-y-1/2 bg-gray-500" style="left: {{ $spot($c['marks']->min('mark')) }}%; width: {{ $c['gap'] / $c['max'] * 100 }}%"></span>@endif
                @foreach($c['marks']->groupBy(fn ($m) => (string) $m['mark']) as $same)
                    <span class="absolute top-1/2 flex -translate-x-1/2 -translate-y-1/2 -space-x-1.5" style="left: {{ $spot($same->first()['mark']) }}%">
                        @foreach($same as $m)<span class="grid size-[22px] place-items-center rounded-full text-[11px] font-semibold text-white ring-2 ring-white {{ $dots[$m['label']] ?? 'bg-gray-500' }}" title="Reviewer {{ $m['label'] }}: {{ S::trimNumber($m['mark']) }}"><span aria-hidden="true">{{ $m['label'] }}</span><span class="sr-only">Reviewer {{ $m['label'] }}: {{ S::trimNumber($m['mark']) }}</span></span>@endforeach
                    </span>
                @endforeach
            </dd>
            <dd class="text-right text-[13.5px] tabular-nums"><b class="font-semibold {{ $low ? 'text-danger-ink' : '' }}">{{ $mean === null ? '–' : S::trimNumber($mean) }}</b><span class="text-muted-foreground"> / {{ S::trimNumber($c['max']) }}</span></dd>
        </div>
    @endforeach
    @if($d['stage'] === 'concept' && $gmu)
        <div class="{{ $line }}">
            <dt class="text-[13.5px] leading-snug">Mentorship, marked by GMU</dt>
            <dd class="relative mx-3 h-6 max-xl:order-last max-xl:col-span-2"><span class="{{ $rule }}"></span>@if($d['score']['development'] !== null)<span class="absolute top-1/2 size-[18px] -translate-x-1/2 -translate-y-1/2 rounded-full bg-office ring-2 ring-white" style="left: {{ min(100, $d['score']['development'] / $gmu[2] * 100) }}%"></span>@endif</dd>
            <dd class="text-right text-[13.5px] tabular-nums"><b class="font-semibold">{{ $d['score']['development'] === null ? '–' : S::trimNumber($d['score']['development']) }}</b><span class="text-muted-foreground"> / {{ S::trimNumber($gmu[2]) }}</span></dd>
        </div>
    @endif
</dl>
