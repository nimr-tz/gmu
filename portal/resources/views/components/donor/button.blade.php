{{--
    The buttons of the donor funding pages: large, saying what they do.
      kind  primary | plain | white (on the deep card) | outline (on the deep card)
      hue   the primary's colour, by who reads the page: primary | office | reviewer | approve
--}}
@props(['kind' => 'primary', 'hue' => 'primary', 'href' => null, 'type' => 'submit', 'icon' => null, 'arrow' => false])
@php
    $hues = ['primary' => 'bg-primary hover:bg-blue-700', 'office' => 'bg-office hover:bg-office-deep', 'reviewer' => 'bg-emerald-700 hover:bg-emerald-800', 'approve' => 'bg-approve hover:bg-approve-deep'];
    $class = 'inline-flex min-h-[46px] items-center justify-center gap-2 rounded-xl px-5 text-[15px] font-semibold transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-offset-2 disabled:opacity-50 '
        . ['primary' => 'text-white focus-visible:ring-ring ' . $hues[$hue], 'plain' => 'border border-input bg-card text-[14px] text-foreground hover:bg-muted focus-visible:ring-ring',
           'white' => 'bg-white text-office-panel hover:bg-white/90 focus-visible:ring-white focus-visible:ring-offset-office-panel', 'outline' => 'border border-white/60 text-white hover:bg-white/10 focus-visible:ring-white focus-visible:ring-offset-office-panel'][$kind];
@endphp
@if($href)<a href="{{ $href }}" {{ $attributes->merge(['class' => $class]) }}>@if($icon)<x-icon :name="$icon" class="size-[17px]" />@endif{{ $slot }}@if($arrow)<x-icon name="arrow-right" class="size-4" />@endif</a>
@else<button type="{{ $type }}" {{ $attributes->merge(['class' => $class]) }}>@if($icon)<x-icon :name="$icon" class="size-[17px]" />@endif{{ $slot }}@if($arrow)<x-icon name="arrow-right" class="size-4" />@endif</button>@endif
