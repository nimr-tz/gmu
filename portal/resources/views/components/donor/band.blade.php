{{--
    The band at the head of a donor funding page, in the colour of who reads it; what follows is
    lifted over its foot. With $steps it shows how far an application has come.
      colour  the background class; match it in the page's topbar-colour section
--}}
@props(['title', 'description' => null, 'colour' => 'bg-primary', 'steps' => [], 'step' => 0, 'done' => false])
<header {{ $attributes->merge(['class' => '-mx-4 -mt-5 mb-[-56px] px-7 pb-[84px] pt-6 text-white lg:-mx-6 lg:-mt-6 ' . $colour]) }}>
    <h1 class="max-w-[860px] text-balance text-[34px] font-semibold leading-[1.12] tracking-[-0.03em] text-white max-sm:text-[27px]">{{ $title }}</h1>
    @if($description)<p class="mt-2.5 max-w-[680px] text-[15.5px] leading-normal text-white/90">{{ $description }}</p>@endif
    {{ $slot }}
    @if($steps)
        <ol class="mt-6 flex gap-2">
            @foreach($steps as $i => $name)
                @php $past = $done || $i < $step; $now = ! $done && $i === $step; @endphp
                <li class="min-w-0 flex-1 text-[14px] {{ $now ? 'font-semibold' : '' }}" @if($now) aria-current="step" @endif>
                    <span class="mb-2 block h-[7px] rounded-full {{ $past || $now ? 'bg-white' : 'bg-white/30' }}" aria-hidden="true"></span>
                    <span class="flex items-center gap-1.5 {{ $now ? '' : 'max-sm:sr-only' }}">@if($past)<x-icon name="check" class="size-3.5 shrink-0" />@endif{{ $name }}</span>
                </li>
            @endforeach
        </ol>
    @endif
</header>
