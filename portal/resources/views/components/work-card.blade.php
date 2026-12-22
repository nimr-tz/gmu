{{--
    One seed grant application or donor proposal of theirs, wherever staff see it whole (My grants,
    My proposals): what it is, how far it has come step by step, and who acts next.
      row     App\Support\StaffDesk::seedRow() or donorRow()
--}}
@props(['row'])
@php $n = count($row['steps']); $over = $row['over']; @endphp
<article class="{{ $row['hue'] }} overflow-hidden rounded-[18px] border border-border bg-card shadow-lift">
    <div class="px-6 pb-5 pt-5">
        <div class="flex flex-wrap items-center gap-x-3 gap-y-1.5 text-[12.5px]">
            <span class="rounded-md bg-tint-ink px-2 py-0.5 font-mono text-[12px] font-medium text-white">{{ $row['reference'] }}</span>
            <span class="font-medium text-tint-ink">{{ $row['under'] }}</span>
            <span class="ml-auto">@if($row['application'])@include('seed.partials.status', ['application' => $row['application']])@else<x-badge :tone="$row['tone']" dot>{{ $row['status'] }}</x-badge>@endif</span>
        </div>
        <h2 class="mt-2.5 max-w-[60ch] text-balance text-[21px] font-semibold leading-[1.25] tracking-[-0.02em]"><a href="{{ $row['url'] }}" class="hover:text-primary">{{ $row['title'] ?: 'Untitled concept note' }}</a></h2>
        @if($row['detail'])<p class="mt-1 text-[13px] text-muted-foreground">{{ $row['detail'] }}</p>@endif
        <ol class="mt-5 flex gap-1.5" aria-label="Step {{ $row['step'] + 1 }} of {{ $n }}: {{ $row['steps'][$row['step']] }}">
            @foreach($row['steps'] as $i => $step)
                @php $now = $i === $row['step'] && ! $row['done']; @endphp
                <li class="min-w-0 flex-1" @if($now) aria-current="step" @endif>
                    <span class="block h-2 rounded-full {{ $now ? ($over ? 'bg-gray-400' : 'bg-primary') : ($i <= $row['step'] ? 'bg-pass' : 'bg-gray-200') }}"></span>
                    <span class="mt-1.5 block truncate text-[12px] max-md:hidden {{ $now ? 'font-semibold text-foreground' : 'text-muted-foreground' }}">{{ $step }}</span>
                </li>
            @endforeach
        </ol>
    </div>
    <div class="flex flex-wrap items-center justify-between gap-x-6 gap-y-3 border-t px-6 py-3.5 {{ $row['needs'] ? 'border-warn-line bg-warn-soft' : 'border-border bg-muted' }}">
        <p class="min-w-0 flex-1 text-[13.5px] leading-snug"><b class="font-semibold {{ $row['needs'] ? 'text-warn-ink' : '' }}">{{ $row['next'][0] }}</b>@if($row['next'][1]) <span class="text-gray-700">{{ $row['next'][1] }}</span>@endif</p>
        @if($row['needs'])
            <a href="{{ $row['nextUrl'] }}" class="inline-flex h-10 items-center gap-2 rounded-xl bg-primary px-4 text-[13.5px] font-semibold text-white hover:bg-blue-700">{{ $row['button'] }}<x-icon name="arrow-right" class="size-4" /></a>
        @else
            <a href="{{ $row['url'] }}" class="inline-flex items-center gap-1 text-[13.5px] font-medium text-primary hover:underline">Open it<x-icon name="arrow-right" class="size-3.5" /></a>
        @endif
    </div>
</article>
