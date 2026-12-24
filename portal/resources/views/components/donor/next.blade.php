{{-- The one deep-blue card on an application: what is happening, and the button when it is theirs to do. --}}
@props(['label', 'title', 'text' => null])
<section class="rounded-[18px] bg-office-panel p-6 text-white shadow-lift">
    <p class="text-[14px] text-white/90">{{ $label }}</p>
    <h2 class="mt-1 max-w-[640px] text-balance text-[25px] font-semibold leading-tight tracking-[-0.02em] text-white">{{ $title }}</h2>
    @if($text)<p class="mt-1.5 max-w-[620px] text-[15px] leading-normal text-white/90">{{ $text }}</p>@endif
    @if($slot->isNotEmpty())<div class="mt-[18px] flex flex-wrap gap-3">{{ $slot }}</div>@endif
</section>
