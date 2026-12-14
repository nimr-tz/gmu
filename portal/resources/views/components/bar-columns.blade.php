{{--
    A column chart drawn in plain markup, as the owner's Analytics board draws it:
    one column per period, its figure above and its label below.
      columns   [label => value]; a null value has no data and draws no column
      bar       the full bar class (bg-primary, bg-sky-500): never built from pieces
      max       the value that fills the height (defaults to the largest)
      unit      appended to the figure for screen readers ("%")
      label     what the chart shows, for screen readers
--}}
@props(['columns' => [], 'bar' => 'bg-primary', 'max' => null, 'unit' => '', 'label' => 'Chart'])
@php
    $columns = collect($columns);
    $max = max(1, (float) ($max ?? $columns->filter()->max()));
@endphp
<div {{ $attributes }}>
    <div class="flex h-[184px] items-end gap-2 border-b border-gray-200" aria-hidden="true">
        @foreach($columns as $name => $value)
            <div class="flex flex-1 flex-col items-center justify-end gap-1.5">
                <span class="font-mono text-xs {{ $value === null ? 'text-subtle' : '' }}">{{ $value === null ? '—' : $value }}</span>
                @if($value)<div class="w-3/5 max-w-14 rounded-t-[3px] {{ $bar }}" style="height: {{ max(2, round($value / $max * 140)) }}px"></div>@endif
                <span class="pb-1 text-xs text-muted-foreground">{{ $name }}</span>
            </div>
        @endforeach
    </div>
    <table class="sr-only">
        <caption>{{ $label }}</caption>
        <tbody>
            @foreach($columns as $name => $value)
                <tr><th scope="row">{{ $name }}</th><td>{{ $value === null ? 'No data' : $value . $unit }}</td></tr>
            @endforeach
        </tbody>
    </table>
</div>
