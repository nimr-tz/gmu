{{--
    The band at the head of a Staff page, as on their dashboard: a line above, the title, a line
    below, then tabs or chips; actions sit on the right. What follows is lifted over its foot.
    x-page-header, x-record-header and x-staff-list draw it for staff, so pages rarely call it.
      hue   a call's hue (tint-1 … tint-5, tint-closed) for a page about one call; else brand blue
--}}
@props(['title', 'eyebrow' => null, 'description' => null, 'back' => null, 'backLabel' => 'Back', 'hue' => null, 'chips' => null, 'badge' => null, 'meta' => null, 'actions' => null])
<header {{ $attributes->merge(['class' => '-mx-4 -mt-5 mb-[-68px] px-7 pb-[96px] pt-6 text-white lg:-mx-6 lg:-mt-6 print:hidden ' . ($hue ? $hue . ' bg-tint-ink' : 'bg-primary')]) }}>
    <div class="flex flex-wrap items-end justify-between gap-x-8 gap-y-4">
        <div class="min-w-0 max-w-[900px]">
            @if($back)<a href="{{ $back }}" class="mb-2 inline-flex items-center gap-1 text-[13px] text-white/85 hover:text-white focus-visible:ring-white"><x-icon name="arrow-left" class="size-3.5" />{{ $backLabel }}</a>@endif
            @isset($chips)<div class="mb-2.5 flex flex-wrap items-center gap-2 [&_.text-muted-foreground]:text-white/85">{{ $chips }}</div>@endisset
            @if($eyebrow)<p class="text-[13px] text-white/85">{{ $eyebrow }}</p>@endif
            <div class="mt-1.5 flex flex-wrap items-center gap-3"><h1 class="text-balance text-[34px] font-semibold leading-[1.12] tracking-[-0.03em] text-white">{{ $title }}</h1>{{ $badge ?? '' }}</div>
            @if($description)<p class="mt-2 max-w-3xl text-[15px] leading-normal text-white/90 [&_a]:text-white [&_a]:underline">{{ $description }}</p>@endif
            {{ $meta ?? '' }}
        </div>
        @isset($actions)
            <div class="flex flex-wrap items-center gap-2 [&_.inline-flex]:h-10 [&_.inline-flex]:rounded-xl [&_.inline-flex]:border-transparent [&_.inline-flex]:bg-white [&_.inline-flex]:px-4 [&_.inline-flex]:text-[13.5px] [&_.inline-flex]:font-semibold [&_.inline-flex]:text-gray-900 [&_.inline-flex:hover]:bg-gray-100">{{ $actions }}</div>
        @endisset
    </div>
    {{ $slot }}
</header>
