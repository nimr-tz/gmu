{{--
    A live countdown to a moment, as a timer: 03:10:59:58 (days:hours:minutes:seconds),
    10:59:58 inside the last day, stopping at 00:00:00. The server writes the first value,
    so it reads right before the script runs; Alpine ticks it each second.
      to     the moment it counts down to (a deadline means the end of that day: pass ->endOfDay())
      hours  count in hours only, 71:32:10 (a reviewer's 72 hours)
      done   classes added once it reaches 00:00:00 (the reviewer pages: text-danger)
--}}
@props(['to', 'hours' => false, 'done' => null])
@php
    $left = max(0, (int) now()->diffInSeconds($to, false));
    $two = fn ($n) => str_pad((string) $n, 2, '0', STR_PAD_LEFT);
    $text = (! $hours && $left >= 86400 ? $two(intdiv($left, 86400)) . ':' : '')
        . $two($hours ? intdiv($left, 3600) : intdiv($left % 86400, 3600)) . ':' . $two(intdiv($left % 3600, 60)) . ':' . $two($left % 60);
@endphp
<span x-data="countdown({{ $to->getTimestampMs() }}, {{ now()->getTimestampMs() }}, {{ $hours ? 'true' : 'false' }})" x-text="text"
      @if($done) :class="done && @js($done)" @endif
      {{ $attributes->merge(['class' => 'font-mono tabular-nums' . ($done && $left === 0 ? ' ' . $done : '')]) }}
      title="{{ $hours ? 'Time ends' : 'Closes' }} {{ $to->format('j M Y H:i') }} EAT">{{ $text }}</span>
