{{--
    A card: a light grey head carries the title, description and actions;
    a white body holds the content; an optional footer strip sits below.
      title, description   the head (omit both for a bare card)
      icon                 a small outlined icon before the title
      iconTone             blue | violet | sky | pink | indigo | ink: fills the icon's tile in that hue
      actions slot         controls on the right of the head
      footer slot          a quiet strip under the body
      flush                no padding in the body, for tables and lists that run edge to edge
      tone                 danger | warn | ok to edge the card in that status colour
      collapsible          the head opens and closes the body (a card with its own x-data can't be collapsible)
      open                 with collapsible, whether it starts open (default closed)
--}}
@props(['title' => null, 'description' => null, 'flush' => false, 'tone' => null, 'icon' => null, 'iconTone' => null, 'collapsible' => false, 'open' => false])
@php
    $edge = ['danger' => 'border-danger-line bg-danger-soft', 'warn' => 'border-warn-line bg-warn-soft', 'ok' => 'border-ok-line bg-ok-soft'][$tone] ?? 'border-border bg-muted';
    $line = ['danger' => 'border-danger-line', 'warn' => 'border-warn-line', 'ok' => 'border-ok-line'][$tone] ?? 'border-border';
    $head = $title || $description || isset($actions);
    $staff = \App\Support\StaffNav::viewing(); // Staff pages carry the dashboard's larger heads and corners
    $iconTile = [
        'blue'   => 'bg-blue-100 text-blue-700',
        'violet' => 'bg-violet-100 text-violet-700',
        'sky'    => 'bg-sky-100 text-sky-700',
        'pink'   => 'bg-pink-100 text-pink-700',
        'indigo' => 'bg-indigo-100 text-indigo-700',
        'ink'    => 'bg-office text-white',
    ][$iconTone] ?? 'border border-border bg-card text-gray-600';
@endphp
<section {{ $attributes->merge(['class' => "flex flex-col overflow-hidden supports-[overflow:clip]:overflow-clip " . ($staff ? 'rounded-[16px]' : 'rounded-xl') . " border {$edge}"]) }} @if($collapsible) x-data="{ expanded: @js((bool) $open) }" @endif>
    @if($head)
        <header class="flex flex-wrap items-start justify-between gap-x-3 gap-y-2 px-4 py-3 sm:flex-nowrap {{ $staff ? 'sm:px-5 sm:py-3.5' : '' }}">
            @if($collapsible)
            <button type="button" class="-m-1 flex min-w-0 flex-1 items-center gap-2.5 rounded-lg p-1 text-left focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                    @click="expanded = ! expanded" :aria-expanded="expanded.toString()">
            @else
            <div class="flex min-w-0 flex-1 items-center gap-2.5">
            @endif
                @if($icon)
                    <span class="grid size-8 shrink-0 place-items-center rounded-lg {{ $iconTile }}"><x-icon :name="$icon" class="size-4" /></span>
                @endif
                <div class="min-w-0">
                    @if($title)<h2 class="{{ $staff ? 'text-[16px] tracking-[-0.012em]' : 'text-sm' }} font-semibold leading-5">{{ $title }}</h2>@endif
                    @if($description)<p class="text-[13px] leading-5 text-muted-foreground">{{ $description }}</p>@endif
                </div>
                @if($collapsible)<x-icon name="chevron-down" class="ml-auto size-4 shrink-0 text-subtle transition-transform" x-bind:class="expanded && 'rotate-180'" />@endif
            @if($collapsible)</button>@else</div>@endif
            @isset($actions)<div class="ml-auto flex shrink-0 flex-wrap items-center gap-1.5">{{ $actions }}</div>@endisset
        </header>
    @endif

    <div class="flex-1 bg-card {{ $head ? 'border-t ' . $line : '' }} {{ $flush ? '' : 'p-5' }}" @if($collapsible) x-show="expanded" @unless($open) x-cloak @endunless @endif>{{ $slot }}</div>

    @isset($footer)
        <footer {{ $footer->attributes->merge(['class' => 'border-t border-border bg-muted px-4 py-2.5 text-[13px] text-muted-foreground']) }}>{{ $footer }}</footer>
    @endisset
</section>
