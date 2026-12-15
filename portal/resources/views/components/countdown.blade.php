{{--
    A live countdown to a moment: "3d 04h 12m 05s", then "Closed". The server writes the
    first value, so it reads right before the script runs; Alpine ticks it each second.
      to   the moment it counts down to (a deadline means the end of that day: pass ->endOfDay())
--}}
@props(['to'])
@php
    $left = max(0, (int) now()->diffInSeconds($to, false));
    $two = fn ($n) => str_pad((string) $n, 2, '0', STR_PAD_LEFT);
    $text = $left === 0 ? 'Closed'
        : ($left >= 86400 ? intdiv($left, 86400) . 'd ' : '') . $two(intdiv($left % 86400, 3600)) . 'h ' . $two(intdiv($left % 3600, 60)) . 'm ' . $two($left % 60) . 's';
@endphp
<span x-data="countdown({{ $to->getTimestampMs() }}, {{ now()->getTimestampMs() }})" x-text="text"
      {{ $attributes->merge(['class' => 'font-mono tabular-nums']) }}
      title="Closes {{ $to->format('j M Y H:i') }} EAT">{{ $text }}</span>
