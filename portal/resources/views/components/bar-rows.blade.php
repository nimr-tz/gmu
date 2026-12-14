{{--
    A horizontal bar chart drawn in plain markup, as the owner's Analytics board draws it:
    a label, a bar scaled to the largest value, and the figure.
      rows      [label => value] or [label => [value, shown]] where shown is the figure's text
      bar       the full bar class (bg-primary, bg-violet-500, bg-sky-500): never built from pieces
      label     what the chart shows, for screen readers
    Screen readers get a table of the same figures.
--}}
@props(['rows' => [], 'bar' => 'bg-primary', 'label' => 'Chart'])
@php
    $rows = collect($rows)->map(fn ($row) => is_array($row) ? $row : [$row, number_format($row)]);
    $max = max(1, (float) $rows->max(fn ($row) => $row[0]));
@endphp
<div {{ $attributes->merge(['class' => 'flex flex-col']) }}>
    <div aria-hidden="true">
        @foreach($rows as $name => [$value, $shown])
            <div class="grid grid-cols-[minmax(0,150px)_minmax(0,1fr)_auto] items-center gap-2.5 py-[5px]">
                <span class="truncate text-[13px] text-gray-700" title="{{ $name }}">{{ $name }}</span>
                <div class="h-3.5 rounded-[3px] bg-gray-100">
                    @if($value > 0)<div class="h-full rounded-[3px] {{ $bar }}" style="width: {{ round($value / $max * 100, 1) }}%"></div>@endif
                </div>
                <span class="min-w-[56px] whitespace-nowrap text-right font-mono text-[12.5px]">{{ $shown }}</span>
            </div>
        @endforeach
    </div>
    <table class="sr-only">
        <caption>{{ $label }}</caption>
        <tbody>
            @foreach($rows as $name => [$value, $shown])
                <tr><th scope="row">{{ $name }}</th><td>{{ $shown }}</td></tr>
            @endforeach
        </tbody>
    </table>
</div>
