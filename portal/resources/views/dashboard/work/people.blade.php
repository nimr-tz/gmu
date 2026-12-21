{{--
    Choosing a proposal team: each funding call with the staff who came forward and why, in their
    own words. Expects $pile. data: the calls, with their interests.
--}}
@php
    use App\Support\Days;
    use App\Support\DonorLook;
    use App\Support\RoleLook;
    $faces = ['bg-violet-600', 'bg-sky-600', 'bg-pink-600', 'bg-indigo-600', 'bg-blue-600'];
    $face = fn ($who) => $faces[$who->user_id % 5];
@endphp
<div class="flex flex-1 flex-col" x-data="{ at: 0 }">
    @if($pile['data']->count() > 1)
        <div class="grid gap-2 border-b border-border px-6 py-4 sm:grid-cols-2 xl:grid-cols-3">
            @foreach($pile['data'] as $i => $call)
                @php $came = $call->interests->where('status', 'pending')->values(); @endphp
                <button type="button" x-on:click="at = {{ $i }}" :aria-pressed="at === {{ $i }}" class="flex flex-col rounded-xl border px-3.5 py-3 text-left transition-colors" :class="at === {{ $i }} ? 'border-office bg-office-soft' : 'border-border hover:border-office-line'">
                    <span class="line-clamp-2 text-[13.5px] font-medium leading-snug">{{ $call->title }}</span>
                    <span class="mt-auto flex items-center justify-between gap-2 pt-2.5"><span class="flex -space-x-1.5" aria-hidden="true">@foreach($came->take(5) as $who)<span class="grid size-7 place-items-center rounded-full text-[10.5px] font-semibold text-white ring-2 ring-white {{ $face($who) }}">{{ RoleLook::initials((string) $who->user?->name) }}</span>@endforeach</span><span class="text-[12.5px] text-muted-foreground">{{ $came->count() }} interested</span></span>
                </button>
            @endforeach
        </div>
    @endif
    @foreach($pile['data'] as $i => $call)
        @php $came = $call->interests->where('status', 'pending')->values(); $left = $call->deadline ? Days::until($call->deadline) : null; @endphp
        <section x-show="at === {{ $i }}" @if($i) x-cloak @endif class="flex flex-1 flex-col gap-5 px-6 py-5">
            <div class="flex flex-wrap items-start justify-between gap-x-8 gap-y-2">
                <div class="min-w-0 flex-1 basis-[300px]"><p class="text-[13px] text-muted-foreground">{{ $call->donor?->name ?? 'No donor' }} · {{ $call->reference() }}</p><h3 class="mt-1 text-balance text-[20px] font-semibold leading-snug tracking-[-0.02em]">{{ $call->title }}</h3></div>
                @if($left !== null && $left < 0)<p class="shrink-0 rounded-lg bg-danger-soft px-3 py-2 text-[13px] font-medium text-danger-ink">The donor’s call closed {{ DonorLook::date($call->deadline) }}</p>
                @elseif($left !== null)<p class="shrink-0 text-right"><span class="block text-[26px] font-semibold tabular-nums leading-none tracking-[-0.03em]">{{ $left === 0 ? 'Today' : $left . ' ' . str('day')->plural($left) }}</span><span class="mt-1 block text-[13px] text-muted-foreground">{{ $left === 0 ? 'is the last day to apply' : 'to apply, by ' . DonorLook::date($call->deadline) }}</span></p>@endif
            </div>
            <ul class="grid gap-3 {{ $came->count() > 1 ? 'md:grid-cols-2' : '' }}">
                @foreach($came as $who)
                    <li class="flex gap-3.5 rounded-2xl border border-border p-4">
                        <span class="grid size-11 shrink-0 place-items-center rounded-full text-[14px] font-semibold text-white {{ $face($who) }}" aria-hidden="true">{{ RoleLook::initials((string) $who->user?->name) }}</span>
                        <div class="min-w-0">
                            <p class="text-[14.5px] font-semibold">{{ $who->user?->name }}</p><p class="text-[12.5px] text-muted-foreground">{{ collect([$who->user?->designation, $who->user?->research_center])->filter()->implode(', ') }}</p>
                            @if($who->motivation)<p class="mt-2 line-clamp-4 text-pretty text-[13.5px] leading-relaxed text-gray-800">{{ $who->motivation }}</p>@endif
                        </div>
                    </li>
                @endforeach
            </ul>
            <div class="mt-auto"><a href="{{ route('calls.show', $call) }}" class="inline-flex h-11 items-center gap-2 rounded-xl bg-office px-5 text-[14px] font-semibold text-white hover:bg-office-deep">Choose the team<x-icon name="arrow-right" class="size-4" /></a></div>
        </section>
    @endforeach
</div>
