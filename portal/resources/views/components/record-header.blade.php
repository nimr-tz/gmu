{{--
    The head of a donor funding record (call, proposal, award, report): chips, the title, one line,
    then what the reader can do or is waiting for (the default slot). Staff get their band; offices
    keep the plain head on the white page.
--}}
@props(['title', 'hue' => null, 'chips' => null, 'description' => null])
@if(\App\Support\StaffNav::viewing())
    <x-staff-band :title="$title" :hue="$hue" :chips="$chips ?? null" :description="$description ?? null">
        @if($slot->isNotEmpty())
            <div class="mt-5 [&_.inline-flex]:h-10 [&_.inline-flex]:rounded-xl [&_.inline-flex]:border-transparent [&_.inline-flex]:bg-white [&_.inline-flex]:px-4 [&_.inline-flex]:text-[13.5px] [&_.inline-flex]:font-semibold [&_.inline-flex]:text-gray-900 [&_.inline-flex:hover]:bg-gray-100 [&_[role=status]]:bg-white/15 [&_[role=status]]:text-white [&_[role=status]_a]:text-white [&_[role=status]_a]:underline [&>*]:mb-0">{{ $slot }}</div>
        @endif
    </x-staff-band>
@else
    <header class="mb-[18px] flex flex-col gap-2">
        <div class="flex flex-wrap items-center gap-2">{{ $chips ?? '' }}</div>
        <div class="max-w-[820px]">
            <h1 class="text-[22px] font-semibold leading-[30px] tracking-tight">{{ $title }}</h1>
            <p class="text-[13.5px] text-muted-foreground">{{ $description ?? '' }}</p>
        </div>
    </header>
    {{ $slot }}
@endif
