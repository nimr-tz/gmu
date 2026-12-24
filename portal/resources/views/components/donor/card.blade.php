{{-- A white card with a light head; "lift" for the main one on the page. --}}
@props(['title' => null, 'description' => null, 'lift' => false])
<section {{ $attributes->merge(['class' => 'min-w-0 overflow-hidden rounded-[16px] border border-border bg-card ' . ($lift ? 'shadow-lift' : '')]) }}>
    @if($title)
        <header class="border-b border-border bg-muted px-[22px] py-4"><h2 class="text-[18px] font-semibold tracking-[-0.015em]">{{ $title }}</h2>@if($description)<p class="mt-0.5 text-[14px] text-muted-foreground">{{ $description }}</p>@endif</header>
    @endif
    {{ $slot }}
</section>
