{{--
    One open call as a coloured row, the date it closes first: the dashboard's Open calls and My grants.
      call   one of App\Support\StaffDesk::openCalls()
--}}
@props(['call'])
@php $soon = $call['closes'] && \App\Support\Days::until($call['closes']) <= 21; @endphp
<a href="{{ $call['url'] }}" class="{{ $call['hue'] }} group flex h-full items-stretch gap-4 rounded-[14px] border border-tint-line bg-tint p-3 transition-shadow hover:shadow-lift">
    <span class="flex w-[62px] shrink-0 flex-col items-center justify-center rounded-[10px] bg-tint-ink py-2.5 leading-none text-white">
        @if($call['closes'])<b class="text-[25px] font-semibold tracking-[-0.03em] tabular-nums">{{ $call['closes']->format('j') }}</b><span class="mt-1 text-[12px] font-medium text-white/85">{{ $call['closes']->format('M') }}</span>@else<x-icon name="calendar" class="size-6" />@endif
    </span>
    <span class="flex min-w-0 flex-1 flex-col justify-center gap-1 py-0.5">
        <span class="text-balance text-[14.5px] font-semibold leading-snug group-hover:text-tint-ink">{{ $call['title'] }}</span>
        <span class="flex flex-wrap gap-x-2.5 text-[12.5px] text-gray-600"><span>{{ $call['by'] }}</span>@if($call['money'])<span class="font-mono text-[12px]">{{ $call['money'] }}</span>@endif</span>
    </span>
    <span class="shrink-0 self-center whitespace-nowrap text-[12.5px] font-medium {{ $soon ? 'rounded-md bg-warn-soft px-2 py-1 text-warn-ink' : 'text-gray-600' }}">{{ $call['closes'] ? \App\Support\ApplicantView::when($call['closes']) : 'No date yet' }}</span>
</a>
