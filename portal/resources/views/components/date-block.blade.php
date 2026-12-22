{{-- A date as a solid block, the day over the month (and the year when it is not this one). --}}
@props(['date', 'tone' => 'blue'])
@php $fill = ['blue' => 'bg-primary text-white', 'warn' => 'bg-warn-soft text-warn-ink', 'danger' => 'bg-danger text-white', 'grey' => 'bg-gray-200 text-gray-700', 'violet' => 'bg-violet-700 text-white'][$tone]; @endphp
<time @if($date) datetime="{{ $date->toDateString() }}" @endif {{ $attributes->merge(['class' => 'flex w-[58px] shrink-0 flex-col items-center justify-center rounded-[10px] py-2 leading-none ' . $fill]) }}>
    @if($date)<b class="text-[22px] font-semibold tracking-[-0.03em] tabular-nums">{{ $date->format('j') }}</b><span class="mt-1 text-[11.5px] font-medium">{{ $date->format($date->isCurrentYear() ? 'M' : 'M y') }}</span>@else<x-icon name="calendar" class="size-6" />@endif
</time>
