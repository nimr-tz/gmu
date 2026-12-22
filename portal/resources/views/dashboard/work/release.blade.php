{{--
    Results ready to go out: each call with the two counts and the projects going forward, and the page
    where GMU sets the full proposals' deadline and releases them. Expects $pile; each row's list is an
    App\Support\Shortlist.
--}}
<div class="flex flex-1 flex-col divide-y divide-border">
    @foreach($pile['rows'] as $row)
        @php $list = $row['list']; $in = $list->in->count(); @endphp
        <section class="{{ $row['call']->tintClass() }} flex flex-col gap-5 px-6 py-5">
            <div class="flex flex-wrap items-end justify-between gap-x-8 gap-y-4">
                <div class="min-w-0">@include('seed.partials.call-tag', ['call' => $row['call']])
                    <p class="mt-2.5 text-[30px] font-semibold leading-none tabular-nums tracking-[-0.035em]">{{ $in }} <span class="text-[15px] font-normal tracking-normal text-muted-foreground">shortlisted</span><span class="ml-5">{{ $list->declining()->count() }}</span> <span class="text-[15px] font-normal tracking-normal text-muted-foreground">not shortlisted</span></p></div>
                <a href="{{ $row['url'] }}" class="inline-flex h-11 items-center gap-2 rounded-xl bg-office px-5 text-[14px] font-semibold text-white hover:bg-office-deep">{{ $in ? 'Set the proposal deadline and release' : 'Release the results' }}<x-icon name="arrow-right" class="size-4" /></a>
            </div>
            @if($in)
                <ul class="grid gap-x-8 md:grid-cols-2">
                    @foreach($list->in->take(8) as $a)<li class="border-t border-gray-100 py-2.5"><p class="line-clamp-1 text-[14px] font-medium">{{ $a->title }}</p><p class="text-[12.5px] text-muted-foreground">{{ $a->pi?->name }}</p></li>@endforeach
                </ul>
                @if($in > 8)<p class="text-[13px] text-muted-foreground">and {{ $in - 8 }} more</p>@endif
            @endif
        </section>
    @endforeach
</div>
