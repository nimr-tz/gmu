{{--
    Their own applications still running, in the Staff side panel. Each card is lit against the deep
    blue in the colour of where it stands (the owner, 22 Dec 2026): amber when it waits on them,
    violet while it is being reviewed, sky otherwise. It says the step and what comes next.
      applications  App\Support\StaffNav::applications()
--}}
@props(['applications'])
@php
    $open = request()->route('application');
    $open = $open instanceof \App\Models\Seed\SeedApplication ? $open->id : (int) $open;
    $steps = count(\App\Support\SeedGrant::TRACK);
    // [card, steps done, steps ahead, the line under the status]
    $looks = [
        'needs'  => ['bg-amber-200 text-amber-950 hover:bg-amber-100', 'bg-amber-700', 'bg-amber-700/20', 'text-amber-900'],
        'review' => ['bg-violet-200 text-violet-950 hover:bg-violet-100', 'bg-violet-700', 'bg-violet-700/20', 'text-violet-900'],
        'moving' => ['bg-sky-200 text-sky-950 hover:bg-sky-100', 'bg-sky-700', 'bg-sky-700/20', 'text-sky-900'],
    ];
@endphp
<section aria-label="{{ $applications['shown']->count() === 1 ? 'My application' : 'My applications' }}" class="flex flex-col gap-2">
    @foreach($applications['shown'] as $card)
        @php $a = $card['application']; $on = $open === $a->id; $step = $a->trackIndex();
            [$tile, $done, $ahead, $soft] = $looks[$card['needs'] ? 'needs' : ($a->statusTone() === 'review' ? 'review' : 'moving')]; @endphp
        <a href="{{ route('seed.applications.show', $a) }}" @if($on) aria-current="page" @endif
           class="block rounded-2xl px-3.5 pb-3.5 pt-3 transition-colors focus-visible:ring-white {{ $tile }} {{ $on ? 'ring-2 ring-white' : '' }}">
            <span class="flex items-baseline justify-between gap-2 text-[12px] {{ $soft }}"><span class="truncate font-mono text-[11.5px]">{{ $a->reference }}</span><span class="shrink-0 tabular-nums">Step {{ $step + 1 }} of {{ $steps }}</span></span>
            <span class="mt-1 line-clamp-2 text-[13px] font-medium leading-snug">{{ $a->title ?: 'Untitled concept note' }}</span>
            <span class="mt-2.5 flex gap-[3px]" aria-hidden="true">
                @for($i = 0; $i < $steps; $i++)<span class="h-1.5 min-w-0 flex-1 rounded-full {{ $i <= $step ? $done : $ahead }}"></span>@endfor
            </span>
            <span class="mt-2.5 block text-[14px] font-semibold tracking-[-0.01em]">{{ $a->statusLabel() }}</span>
            <span class="block text-[12.5px] leading-snug {{ $soft }} {{ $card['needs'] ? 'font-medium' : '' }}">
                {{ $card['next'] }}@if($card['date']) <span class="whitespace-nowrap tabular-nums">{{ $card['date']->format('j M Y') }}</span>@endif
            </span>
        </a>
    @endforeach
    @if($applications['more'])
        <a href="{{ route('my-grants') }}" class="px-2 text-[12.5px] font-medium text-white hover:underline">{{ $applications['more'] }} more on My grants</a>
    @endif
</section>
