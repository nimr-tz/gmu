{{--
    The side panel's contents for a person working as a Reviewer: how far they have come, what
    is left, their own marks so far (to stay consistent from note to note), and the declaration
    they agreed. The reviews themselves are listed on My reviews, not here, and a figure is here
    only if it helps them review (the owner, 21 Dec 2026).
      reviews  App\Support\SeedNav::reviews()
      agreed   whether they have agreed the reviewer declaration
--}}
@props(['reviews', 'agreed' => true])
@php
    use App\Support\SeedGrant as S;
    $done = $reviews['done'];
    $all = count($reviews['todo']) + count($done);
    $here = request()->routeIs('seed.reviews.show') ? (int) request()->route('assignment')?->id : null;
    $home = request()->routeIs('seed.reviews.index');

    // The entries below the card: label, link, icon, whether it is the page they are on, count.
    $donor = \App\Support\RoleSwitch::donorReviews(auth()->user())->get();
    $entries = array_filter([
        $donor->isNotEmpty() ? ['Donor proposals', route('donor.reviews.index'), 'globe', request()->routeIs('donor.reviews.*'), $donor->whereNull('sent_at')->count()] : null,
        $done ? ['Reviewed', route('seed.reviews.done'), 'check-circle', in_array($here, $done, true) || request()->routeIs('seed.reviews.done'), count($done)] : null,
        ['Reviewer declaration', route('seed.reviews.agreement'), 'shield-check', request()->routeIs('seed.reviews.agreement'), null],
    ]);

    $left = array_filter([
        ['Marked, not submitted', $reviews['left']['marked'] ?? 0],
        ['Started', $reviews['left']['started'] ?? 0],
        ['Not started', $reviews['left']['new'] ?? 0],
    ], fn ($l) => $l[1] > 0);
    $marks = $reviews['marks'];
    // Each criterion's colour, as on the marking page, light enough for the dark panel.
    $bars = ['relevance' => 'bg-blue-400', 'science' => 'bg-violet-400', 'feasibility' => 'bg-sky-400', 'impact' => 'bg-pink-400', 'innovation' => 'bg-indigo-400'];
@endphp
<nav class="flex min-h-0 flex-1 flex-col gap-5 overflow-y-auto px-3 pb-3 pt-2 [scrollbar-color:theme(colors.emerald.800)_transparent] [scrollbar-width:thin]" aria-label="Main">
    {{-- How far they have come; opens the whole list --}}
    <a href="{{ route('seed.reviews.index') }}" @if($home) aria-current="page" @endif
       class="block shrink-0 rounded-2xl px-4 pb-4 pt-3.5 transition-colors focus-visible:ring-white {{ $home ? 'bg-emerald-700' : 'bg-white/10 hover:bg-white/15' }}">
        <span class="flex items-center justify-between text-[14px] font-semibold text-white">My reviews<x-icon name="chevron-right" class="size-4 text-emerald-200" /></span>
        @if($all)
            <span class="mt-2.5 flex items-baseline gap-1.5 leading-none"><b class="text-[34px] font-semibold tracking-[-0.04em] tabular-nums text-white">{{ count($done) }}</b><span class="text-[13px] text-emerald-100">of {{ $all }} reviewed</span></span>
            <span class="mt-3 flex gap-[3px]" aria-hidden="true">
                @for($i = 0; $i < $all; $i++)<span class="h-1.5 min-w-0 flex-1 rounded-full {{ $i < count($done) ? 'bg-emerald-300' : 'bg-white/20' }}"></span>@endfor
            </span>
        @else
            <span class="mt-1 block text-[13px] leading-snug text-emerald-100">What GMU sends you appears here.</span>
        @endif
    </a>

    @if(! $agreed)
        @if($all)<p class="px-2 text-[13px] leading-normal text-emerald-100">Your reviews open once you agree the reviewer declaration.</p>@endif
    @else
        @if($left)
            <section aria-labelledby="left-title" class="px-3">
                <h2 id="left-title" class="flex items-baseline justify-between text-[13px] font-semibold text-white">Still to do<span class="tabular-nums">{{ count($reviews['todo']) }}</span></h2>
                <dl class="mt-1.5 flex flex-col gap-1 text-[13px] text-emerald-100">
                    @foreach($left as [$what, $many])<div class="flex justify-between gap-3"><dt>{{ $what }}</dt><dd class="tabular-nums">{{ $many }}</dd></div>@endforeach
                </dl>
            </section>
        @endif

        @if($marks)
            <section aria-labelledby="marks-title" class="border-t border-white/10 px-3 pt-4">
                <h2 id="marks-title" class="text-[13px] font-semibold text-white">Your average mark</h2>
                <p class="mt-2 flex items-baseline gap-1.5 leading-none"><b class="text-[28px] font-semibold tracking-[-0.03em] tabular-nums text-white">{{ S::trimNumber($marks['mean']) }}</b><span class="text-[13px] text-emerald-100">/ {{ S::trimNumber($marks['max']) }}</span></p>
                <p class="mt-2 text-[12.5px] leading-snug text-emerald-200">{{ $marks['count'] }} concept notes, from {{ S::trimNumber($marks['low']) }} to {{ S::trimNumber($marks['high']) }}</p>
                <dl class="mt-3.5 flex flex-col gap-2.5">
                    @foreach($marks['criteria'] as [$key, $name, $mean, $max])
                        <div>
                            <div class="flex justify-between gap-3 text-[12.5px] text-emerald-100"><dt>{{ Str::before($name, ' and') }}</dt><dd class="tabular-nums"><span class="font-semibold text-white">{{ S::trimNumber($mean) }}</span> / {{ S::trimNumber($max) }}</dd></div>
                            <div class="mt-1 h-1 overflow-hidden rounded-full bg-white/15" aria-hidden="true"><div class="h-full rounded-full {{ $bars[$key] ?? 'bg-emerald-300' }}" style="width: {{ $max > 0 ? min(100, $mean / $max * 100) : 0 }}%"></div></div>
                        </div>
                    @endforeach
                </dl>
            </section>
        @endif

        <div class="flex flex-col gap-px border-t border-white/10 pt-3">
            @foreach($entries as [$label, $url, $icon, $on, $count])
                <a href="{{ $url }}" @if($on) aria-current="page" @endif class="flex h-9 items-center gap-2.5 rounded-lg px-3 text-[13.5px] transition-colors focus-visible:ring-white {{ $on ? 'bg-white font-medium text-foreground' : 'text-emerald-50 hover:bg-white/10' }}">
                    <x-icon :name="$icon" class="size-4 {{ $on ? 'text-emerald-700' : 'text-emerald-200' }}" />
                    <span class="min-w-0 flex-1 truncate">{{ $label }}</span>
                    @if($count)<span class="text-[12.5px] tabular-nums {{ $on ? 'text-gray-600' : 'text-emerald-200' }}">{{ $count }}</span>@endif
                </a>
            @endforeach
        </div>
    @endif
</nav>
