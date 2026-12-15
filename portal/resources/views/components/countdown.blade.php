{{--
    A live countdown to a moment, as a timer: 03:10:59:58 (days:hours:minutes:seconds),
    10:59:58 inside the last day, stopping at 00:00:00. The server writes the first value,
    so it reads right before the script runs; Alpine ticks it each second.
      to   the moment it counts down to (a deadline means the end of that day: pass ->endOfDay())
--}}
@props(['to'])
@php
    $left = max(0, (int) now()->diffInSeconds($to, false));
    $two = fn ($n) => str_pad((string) $n, 2, '0', STR_PAD_LEFT);
    $text = ($left >= 86400 ? $two(intdiv($left, 86400)) . ':' : '') . $two(intdiv($left % 86400, 3600)) . ':' . $two(intdiv($left % 3600, 60)) . ':' . $two($left % 60);
@endphp
<span x-data="countdown({{ $to->getTimestampMs() }}, {{ now()->getTimestampMs() }})" x-text="text"
      {{ $attributes->merge(['class' => 'font-mono tabular-nums']) }}
      title="Closes {{ $to->format('j M Y H:i') }} EAT">{{ $text }}</span>
