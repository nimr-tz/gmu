{{--
    A Staff list page: the band with what is there, the tabs and the search in it, and the cards
    lifted over its foot. An empty list shows no tabs or search, only what will appear and when.
      tabs    [url => [label, count, dot]]   active  the url in view (as x-filter-tabs takes them)
      action  where the search goes          keep    [name => value] it carries along
      total   how many there are before any filter
--}}
@props(['title', 'description' => null, 'eyebrow' => null, 'tabs' => [], 'active' => null, 'action' => null, 'keep' => [], 'placeholder' => 'Search', 'total' => 1])
<x-staff-band :title="$title" :eyebrow="$eyebrow" :description="$description" :actions="$actions ?? null">
    @if($total)
        <div class="mt-4 flex flex-wrap items-center justify-between gap-3">
            <nav class="inline-flex max-w-full gap-0.5 overflow-x-auto rounded-[10px] bg-white/15 p-[3px]" aria-label="Show">
                @foreach($tabs as $url => $tab)
                    @if($url === $active || $tab[1] !== 0)
                        <a href="{{ $url }}" @if($url === $active) aria-current="page" @endif class="inline-flex h-8 items-center gap-1.5 whitespace-nowrap rounded-[8px] px-3 text-[13px] font-medium focus-visible:ring-white {{ $url === $active ? 'bg-white text-blue-700' : 'text-white hover:bg-white/10' }}">{{ $tab[0] }}@if($tab[1] !== null)<span class="text-[12px] tabular-nums">{{ $tab[1] }}</span>@endif</a>
                    @endif
                @endforeach
            </nav>
            @if($action)
                <form method="GET" action="{{ $action }}" class="flex flex-wrap items-center gap-2" role="search">
                    @foreach(array_filter($keep) as $name => $value)<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endforeach
                    <label class="relative flex items-center"><span class="sr-only">Search</span><x-icon name="search" class="pointer-events-none absolute left-3 size-4 text-muted-foreground" /><input type="search" name="search" value="{{ request('search') }}" placeholder="{{ $placeholder }}" class="h-[38px] w-64 max-w-full rounded-[10px] border-0 bg-white pl-9 pr-3 text-[13.5px] text-foreground placeholder:text-muted-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white focus-visible:ring-offset-2 focus-visible:ring-offset-primary"></label>
                    {{ $filters ?? '' }}
                </form>
            @endif
        </div>
    @endif
</x-staff-band>
{{ $slot }}
