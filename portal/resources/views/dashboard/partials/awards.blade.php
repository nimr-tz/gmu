{{--
    The running awards, those needing a look first: money spent as a bar, with a mark where the
    time stands, so an award spending ahead or behind shows at once.
    Part of dashboard/index. Expects $glance (DashboardController::glance()).
--}}
@php use App\Support\DonorLook; @endphp
<section class="overflow-hidden rounded-[18px] border border-border bg-card" aria-labelledby="awards-title">
    <header class="flex items-start justify-between gap-4 px-5 pb-3 pt-5">
        <div><h2 id="awards-title" class="text-[17px] font-semibold tracking-[-0.015em]">Donor awards</h2><p class="mt-0.5 text-[13px] text-muted-foreground">Money spent, against time used</p></div>
        <a href="{{ route('awards.index') }}" class="mt-1 shrink-0 text-[13px] font-medium text-ok-ink hover:underline">All awards</a>
    </header>
    @if($glance->isNotEmpty())
        <ul class="border-t border-border">
            @foreach($glance as $row)
                @php $award = $row['award']; [, $health, $tone] = $award->health; @endphp
                <li class="relative border-b border-gray-100 px-5 py-4 last:border-b-0 hover:bg-gray-50">
                    <div class="flex items-start justify-between gap-4">
                        <a href="{{ route('awards.show', $award) }}" class="line-clamp-2 text-[14px] font-medium leading-snug after:absolute after:inset-0">{{ $award->title }}</a>
                        <x-badge :tone="$tone" dot class="shrink-0">{{ $health }}</x-badge>
                    </div>
                    <div class="relative mt-3 h-2 rounded-full bg-gray-100">
                        <span class="absolute inset-y-0 left-0 rounded-full bg-violet-600" style="width: {{ min(100, $row['spent']) }}%"></span>
                        <span class="absolute -inset-y-1 w-[3px] rounded-full bg-foreground ring-2 ring-white" style="left: {{ min(99, $row['time']) }}%" title="Time used"></span>
                    </div>
                    <p class="mt-2.5 flex flex-wrap justify-between gap-x-4 text-[12.5px] text-muted-foreground"><span><b class="font-semibold text-foreground">{{ $row['spent'] }}%</b> spent, <b class="font-semibold text-foreground">{{ $row['time'] }}%</b> of the time used</span><span>{{ DonorLook::money($award->total_budget, $award->currency) }}</span></p>
                </li>
            @endforeach
        </ul>
    @else
        <p class="border-t border-border px-5 py-8 text-center text-[13.5px] text-muted-foreground">Awards appear here once GMU records a signed contract.</p>
    @endif
</section>
