{{--
    The tabs at the head of a list, from the owner's external grant pages design: each a
    link with an optional status dot and a count ("Overdue 1").
      items   [url => [label, count, dot class or null]]
      active  the url that is current
--}}
@props(['items', 'active' => null, 'label' => 'Show'])
<nav {{ $attributes->merge(['class' => 'inline-flex max-w-full gap-0.5 overflow-x-auto rounded-lg border border-input bg-card p-0.5']) }} aria-label="{{ $label }}">
    @foreach($items as $url => $item)
        @php [$text, $count, $dot] = $item + [1 => null, 2 => null]; $on = $url === $active; @endphp
        <a href="{{ $url }}" @if($on) aria-current="page" @endif
           class="inline-flex h-7 items-center gap-1.5 whitespace-nowrap rounded-md px-2.5 text-[13px] {{ $on ? 'bg-gray-100 font-medium text-foreground' : 'text-gray-700 hover:text-foreground' }}">
            @if($dot)<span class="size-1.5 rounded-full {{ $dot }}" aria-hidden="true"></span>@endif
            {{ $text }}@if($count !== null) <span class="font-normal tabular-nums text-muted-foreground">{{ $count }}</span>@endif
        </a>
    @endforeach
</nav>
