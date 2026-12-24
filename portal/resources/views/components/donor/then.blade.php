{{-- What happens next, in two or three steps. --}}
@props(['items', 'dot' => 'bg-primary'])
<ol class="flex flex-col gap-3.5">
    @foreach($items as $item)<li class="flex gap-3 text-[14px] leading-normal"><span class="grid size-6 shrink-0 place-items-center rounded-full text-[12.5px] font-semibold text-white {{ $dot }}">{{ $loop->iteration }}</span><span>{{ $item }}</span></li>@endforeach
</ol>
