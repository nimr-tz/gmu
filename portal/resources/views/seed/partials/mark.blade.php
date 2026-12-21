{{--
    One mark for one answer in a concept note: what the reviewer judges, the criterion it counts
    towards, and a strip to choose the mark on. The block takes its criterion's colour, the same
    as that criterion's bar in the panel, so it stands out from the answer above it. One click, or
    the keyboard: type the number, arrows move by half a mark, Enter goes to the next answer.
    Inside x-data="conceptReview()". Expects $key, $q (CallForm::conceptQuestions()), $name (the
    criterion), $look (its classes), $last (this reviewer's mark in the previous round, or null)
    and $editable.
--}}
@php use App\Support\SeedGrant as S; @endphp
<div class="flex flex-col gap-3.5 rounded-2xl p-5 {{ $look['block'] }}">
    <div class="flex items-start justify-between gap-5">
        <div class="min-w-0">
            <p class="flex flex-wrap items-center gap-x-1.5 text-[12.5px] font-semibold {{ $look['ink'] }}">{{ $name }}@if($last !== null)<span class="font-medium">· you gave {{ S::trimNumber($last) }} last round</span>@endif</p>
            <p id="ask-{{ $key }}" class="mt-1 text-pretty text-[16px] font-semibold leading-snug tracking-[-0.005em]">{{ $q['question'] }}</p>
        </div>
        <div class="shrink-0 text-right leading-none">
            <p class="inline-flex items-baseline gap-1 font-mono">
                <span class="inline-block text-[30px] font-semibold tracking-[-0.03em]" :class="[has('{{ $key }}') ? '{{ $look['ink'] }}' : 'text-gray-400', settled === '{{ $key }}' ? 'motion-safe:animate-settle' : '']" x-text="marks.{{ $key }} ?? '–'">–</span>
                <span class="text-[13px] text-gray-600">/ {{ S::trimNumber($q['max']) }}</span>
            </p>
            <p class="mt-1.5 h-4 whitespace-nowrap text-[12px] font-medium {{ $look['ink'] }}" x-text="says('{{ $key }}')"></p>
        </div>
    </div>
    <div class="flex items-start gap-2">
        <div id="mark-{{ $key }}" role="slider" @if($editable) tabindex="0" @else aria-disabled="true" @endif
             aria-labelledby="ask-{{ $key }}" aria-valuemin="0" aria-valuemax="{{ $q['max'] }}"
             :aria-valuenow="marks.{{ $key }} ?? 0" :aria-valuetext="has('{{ $key }}') ? marks.{{ $key }} + ' of {{ S::trimNumber($q['max']) }}' : 'Not marked yet'"
             x-on:keydown="key($event, '{{ $key }}')" x-on:mouseleave="hover.{{ $key }} = null"
             class="grid min-w-0 flex-1 grid-cols-6 gap-1 rounded-lg focus-visible:ring-foreground sm:flex sm:flex-initial">
            @for($n = 0; $n <= floor($q['max']); $n++)
                <span class="grid h-11 min-w-0 select-none place-items-center rounded-lg font-mono text-[14px] font-semibold tabular-nums transition-colors duration-100 sm:w-12 sm:shrink {{ $editable ? 'cursor-pointer' : '' }}"
                      :class="step('{{ $key }}', {{ $n }})" @if($editable) x-on:mouseenter="hover.{{ $key }} = {{ $n }}" x-on:click="set('{{ $key }}', {{ $n }}); hover.{{ $key }} = null" @endif>{{ $n }}</span>
            @endfor
        </div>
        @if($editable)
            <button type="button" tabindex="-1" aria-label="Add half a mark" title="Add half a mark" x-on:click="half('{{ $key }}')" :aria-pressed="has('{{ $key }}') && marks.{{ $key }} % 1 !== 0"
                    class="h-11 w-11 shrink-0 rounded-lg text-[15px] font-medium transition-colors" :class="has('{{ $key }}') && marks.{{ $key }} % 1 ? '{{ $look['on'] }}' : 'text-gray-700 ring-1 ring-inset ring-gray-400/50 hover:bg-card'">+½</button>
        @endif
    </div>
</div>
