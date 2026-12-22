{{-- The sections of the form with what is done, as of the last save. Expects $nav and $gaps from seed/application-edit. --}}
<ul class="flex flex-col">
    @foreach($nav as [$anchor, $mark, $name])
        @php $gap = $gaps->has($anchor); @endphp
        <li><a href="#{{ $anchor }}" class="flex items-start gap-2.5 rounded-lg px-2.5 py-1.5 text-[13.5px] leading-snug hover:bg-gray-100 {{ $gap ? 'text-foreground' : 'text-gray-600' }}">
            @if($gap)<span class="mt-px size-[17px] shrink-0 rounded-full border-[1.5px] border-gray-400"></span><span class="sr-only">Not done: </span>
            @else<span class="mt-px grid size-[17px] shrink-0 place-items-center rounded-full bg-pass text-white"><x-icon name="check" class="size-2.5" /></span><span class="sr-only">Done: </span>@endif
            <span>{{ $mark !== '' ? $mark . '. ' : '' }}{{ $name }}</span>
        </a></li>
    @endforeach
</ul>
