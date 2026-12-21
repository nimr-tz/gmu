{{--
    The dates ahead: calls closing and what is due to donors, late ones first.
    Part of dashboard/index. Expects $ahead: rows of part, title, meta, date, url, late.
--}}
<section class="overflow-hidden rounded-[18px] border border-border bg-card" aria-labelledby="ahead-title">
    <header class="px-5 pb-3 pt-5"><h2 id="ahead-title" class="text-[17px] font-semibold tracking-[-0.015em]">Dates ahead</h2>
        <p class="mt-0.5 text-[13px] text-muted-foreground">{{ $donor ? 'Calls closing, and what is due to donors' : 'Calls closing' }}</p></header>
    @if($ahead->isNotEmpty())
        <ul class="border-t border-border">
            @foreach($ahead->take(10) as $row)
                <li class="relative flex items-center gap-4 border-b border-gray-100 px-5 py-3 last:border-b-0 {{ $row['url'] ? 'hover:bg-gray-50' : '' }}">
                    <span class="w-12 shrink-0 rounded-[10px] py-1.5 text-center leading-none {{ $row['late'] ? 'bg-danger-soft text-danger-ink' : ($row['part'] === 'seed' ? 'bg-blue-50 text-blue-800' : 'bg-violet-50 text-violet-800') }}">
                        <span class="block text-[18px] font-semibold tabular-nums tracking-[-0.02em]">{{ $row['date']->format('j') }}</span><span class="mt-0.5 block text-[11.5px] font-medium">{{ $row['date']->format('M') }}</span>
                    </span>
                    <div class="min-w-0 flex-1">
                        @if($row['url'])<a href="{{ $row['url'] }}" class="line-clamp-2 text-[14px] font-medium leading-snug after:absolute after:inset-0">{{ $row['title'] }}</a>
                        @else<p class="line-clamp-2 text-[14px] font-medium leading-snug">{{ $row['title'] }}</p>@endif
                        <p class="mt-0.5 truncate text-[12.5px] text-muted-foreground">@if($row['late'])<span class="font-medium text-danger-ink">Late since {{ $row['date']->format('j M Y') }}</span> · @endif{{ $row['meta'] }}</p>
                    </div>
                </li>
            @endforeach
        </ul>
    @else
        <p class="border-t border-border px-5 py-8 text-center text-[13.5px] text-muted-foreground">Closing dates of open calls appear here.</p>
    @endif
</section>
