{{-- One award of theirs: the money used as a ring, beside the time used. $award carries 'health'. --}}
@php
    use App\Support\DonorLook;
    [, $hLabel, $hTone] = $award->health; $burn = (int) round($award->burnRate()); $time = DonorLook::timeUsed($award);
    $ring = ['ok' => 'stroke-primary', 'warn' => 'stroke-warn', 'danger' => 'stroke-danger'][$hTone] ?? 'stroke-gray-400';
@endphp
<div class="flex items-center gap-5">
    <span class="relative block size-[92px] shrink-0" role="img" aria-label="{{ $burn }}% of the budget spent">
        <svg viewBox="0 0 36 36" class="size-full -rotate-90" aria-hidden="true"><circle cx="18" cy="18" r="15.5" fill="none" stroke-width="3.6" class="stroke-gray-200" /><circle cx="18" cy="18" r="15.5" fill="none" stroke-width="3.6" pathLength="100" stroke-dasharray="{{ min(100, $burn) }} 100" class="{{ $ring }}" /></svg>
        <span class="absolute inset-0 flex flex-col items-center justify-center leading-none"><b class="text-[20px] font-semibold tracking-[-0.03em] tabular-nums">{{ $burn }}%</b><span class="mt-1 text-[11px] text-muted-foreground">spent</span></span>
    </span>
    <div class="min-w-0 flex-1">
        <x-badge :tone="$hTone" dot>{{ $hLabel }}</x-badge>
        <a href="{{ route('awards.show', $award) }}" class="mt-1.5 block text-balance text-[15.5px] font-semibold leading-snug hover:text-primary">{{ $award->title }}</a>
        <p class="mt-1 text-[12.5px] text-muted-foreground">{{ collect([$award->reference(), $award->donor?->name])->filter()->implode(' · ') }}</p>
        <p class="mt-1 text-[13px]"><span class="font-mono text-[12.5px] font-medium">{{ DonorLook::money($award->spent_total, $award->currency) }}</span> of <span class="font-mono text-[12.5px]">{{ DonorLook::money($award->total_budget, $award->currency) }}</span></p>
        <p class="mt-0.5 text-[12.5px] text-muted-foreground">{{ DonorLook::period($award->start_date, $award->end_date) }}, {{ $time }}% of the time gone</p>
    </div>
</div>
