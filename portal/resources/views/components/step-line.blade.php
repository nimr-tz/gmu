{{--
    The eight steps across a staff band: done steps ticked in green, the current one lit, a stop in
    rose. On a phone the names give way to one line. Expects an application.
--}}
@props(['application'])
@php
    use App\Support\SeedGrant as S;
    $current = $application->trackIndex();
    $awarded = $application->status === S::AWARDED;
    $stopped = $application->isOver();
    $n = count(S::TRACK);
@endphp
<div {{ $attributes }}>
    <ol class="flex" aria-label="{{ $awarded ? 'All ' . $n . ' steps done' : ($stopped ? 'Closed at' : 'On') . ' step ' . ($current + 1) . ' of ' . $n . ', ' . S::TRACK[$current][0] }}">
        @foreach(S::TRACK as $i => [$title])
            @php $done = $awarded || $i < $current; $now = ! $awarded && $i === $current; @endphp
            <li class="min-w-0 {{ $loop->last ? 'flex-none' : 'flex-1' }}" @if($now) aria-current="step" @endif>
                <span class="flex items-center">
                    @if($done)<span class="grid size-7 shrink-0 place-items-center rounded-full bg-pass text-white ring-2 ring-white"><x-icon name="check" class="size-3.5" /></span>
                    @elseif($now && $stopped)<span class="grid size-7 shrink-0 place-items-center rounded-full bg-danger text-white ring-2 ring-white"><x-icon name="x" class="size-3.5" /></span>
                    @elseif($now)<span class="grid size-7 shrink-0 place-items-center rounded-full bg-white text-[13px] font-semibold tabular-nums text-blue-700 ring-4 ring-white/30">{{ $i + 1 }}</span>
                    @else<span class="grid size-7 shrink-0 place-items-center rounded-full bg-white/15 text-[13px] tabular-nums text-white">{{ $i + 1 }}</span>@endif
                    @unless($loop->last)<span class="h-0.5 flex-1 {{ $done ? 'bg-white' : 'bg-white/25' }}"></span>@endunless
                </span>
                <span class="mt-2 block whitespace-nowrap pr-2 text-[13px] max-lg:hidden {{ $now ? 'font-semibold text-white' : 'text-blue-50' }}">{{ $title }}</span>
            </li>
        @endforeach
    </ol>
    <p class="mt-2.5 text-[13px] text-white lg:hidden">{{ $awarded ? 'All ' . $n . ' steps done' : ($stopped ? 'Closed at step ' : 'Step ') . ($current + 1) . ' of ' . $n . ': ' . S::TRACK[$current][0] }}</p>
</div>
