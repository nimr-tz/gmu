{{--
    A live countdown to a moment, as a timer: 03:10:59:58 (days:hours:minutes:seconds),
    10:59:58 inside the last day, stopping at 00:00:00. The server writes the first value,
    so it reads right before the script runs; Alpine ticks it each second.
    When it reaches zero while the page is open it sends "countdown-done", so the page can catch up.
      to     the moment it counts down to (a deadline means the end of that day: pass ->endOfDay())
      hours  count in hours only, 47:32:10 (a reviewer's 48 hours)
      tones  its classes [with time to spare, in the last 12 hours, in the last 3 hours];
             it changes by itself while the page is open
--}}
@props(['to', 'hours' => false, 'tones' => null])
@php
    $left = max(0, (int) now()->diffInSeconds($to, false));
    $two = fn ($n) => str_pad((string) $n, 2, '0', STR_PAD_LEFT);
    $text = (! $hours && $left >= 86400 ? $two(intdiv($left, 86400)) . ':' : '')
        . $two($hours ? intdiv($left, 3600) : intdiv($left % 86400, 3600)) . ':' . $two(intdiv($left % 3600, 60)) . ':' . $two($left % 60);
    $level = $left <= 3 * 3600 ? 2 : ($left <= 12 * 3600 ? 1 : 0);   // as in resources/js/app.js
@endphp
<span x-data="countdown({{ $to->getTimestampMs() }}, {{ now()->getTimestampMs() }}, {{ $hours ? 'true' : 'false' }})" x-text="text"
      @if($tones) :class="{ @js($tones[0]): level === 0, @js($tones[1]): level === 1, @js($tones[2]): level === 2 }" @endif
      {{ $attributes->merge(['class' => 'font-mono tabular-nums' . ($tones ? ' ' . $tones[$level] : '')]) }}
      title="{{ $hours ? 'Time ends' : 'Closes' }} {{ $to->format('j M Y H:i') }} EAT">{{ $text }}</span>
