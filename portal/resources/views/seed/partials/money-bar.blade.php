{{--
    A call's money: approved, with the DRCP or the DG, and what is ticked now, which moves as GMU ticks.
    Sits in an Alpine scope with ticked, left and short(). Expects $money (CallMoney::of), $asked (all that
    could be ticked here), $ticked (what is, to begin with) and $m, which writes an amount in millions.
--}}
@php $held = $money['approved'] + $money['ahead']; $full = max(1, $money['envelope'], $held + $asked); $over = $money['envelope'] && $full > $money['envelope']; @endphp
<div class="relative flex h-7 overflow-hidden rounded-lg bg-gray-100" aria-hidden="true">
    <span class="bg-tint-ink" style="width: {{ $money['approved'] / $full * 100 }}%"></span><span class="bg-tint-solid opacity-50" style="width: {{ $money['ahead'] / $full * 100 }}%"></span>
    <span class="bg-office transition-[width] duration-200" style="width: {{ $ticked / $full * 100 }}%" :style="{ width: ticked / {{ $full }} * 100 + '%' }"></span>
    @if($over)<span class="absolute inset-y-0 w-[3px] bg-danger" style="left: {{ $money['envelope'] / $full * 100 }}%"></span>@endif
</div>
<ul class="mt-2.5 flex flex-wrap gap-x-5 gap-y-1 text-[12.5px] text-gray-700">
    @if($money['approved'])<li class="flex items-center gap-1.5"><span class="size-2.5 rounded-[3px] bg-tint-ink"></span>Approved {{ $m($money['approved']) }}</li>@endif
    @if($money['ahead'])<li class="flex items-center gap-1.5"><span class="size-2.5 rounded-[3px] bg-tint-solid opacity-50"></span>With the DRCP or DG {{ $m($money['ahead']) }}</li>@endif
    <li x-show="ticked" @unless($ticked) x-cloak @endunless class="flex items-center gap-1.5"><span class="size-2.5 rounded-[3px] bg-office"></span>Ticked here <span class="tabular-nums" x-text="short(ticked)">{{ $m($ticked) }}</span></li>
    @if($over)<li class="flex items-center gap-1.5"><span class="h-3 w-[3px] bg-danger"></span>All the call has, {{ $m($money['envelope']) }}</li>@endif
</ul>
