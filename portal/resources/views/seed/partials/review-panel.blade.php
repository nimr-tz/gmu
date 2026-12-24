{{--
    Beside a concept note under review: the total and how much is marked, the criteria filling up,
    the one next step, and whether the work is saved.
    Part of seed/review-concept, whose variables and conceptReview() state it uses.
--}}
@php use App\Support\SeedGrant as S; @endphp
<aside class="flex min-w-0 flex-col gap-3.5 lg:sticky lg:top-[68px] lg:-m-1.5 lg:max-h-[calc(100vh-76px)] lg:overflow-y-auto lg:overscroll-contain lg:p-1.5 lg:[scrollbar-color:theme(colors.gray.300)_transparent] lg:[scrollbar-width:thin] [&>*]:shrink-0" aria-label="Your review so far">
    <section class="rounded-[18px] bg-emerald-800 px-5 py-5 text-white shadow-lift">
        @if($submitted)
            <p class="flex items-center gap-2 text-[13.5px] font-medium"><span class="grid size-5 place-items-center rounded-full bg-white text-emerald-800"><x-icon name="check" class="size-3" /></span>Review submitted</p>
        @endif
        @if($questions)
            <div class="flex items-end justify-between gap-3 {{ $submitted ? 'mt-3' : '' }}">
                <p class="leading-none"><span class="sr-only">Your total</span><span class="inline-block text-[52px] font-semibold tracking-[-0.045em] tabular-nums" :class="settled ? 'motion-safe:animate-settle' : ''" @if($marked) x-text="total" @endif data-total>{{ S::trimNumber($review?->total ?? 0) }}</span>@if($marked)<span class="ml-1.5 text-[17px] text-emerald-200">/ {{ S::trimNumber($maxTotal) }}</span>@endif</p>
                @unless($submitted)<p class="pb-1 text-right text-[12.5px] leading-snug text-emerald-100"><b class="font-semibold text-white" x-text="done">0</b> of {{ count($questions) }}<br>marked</p>@endunless
            </div>
            @if($marked)
                {{-- One step for each mark, in the note's order --}}
                <div class="mt-4 flex gap-1" aria-hidden="true">
                    @foreach($questions as $key => $q)<span class="h-1.5 flex-1 rounded-full transition-colors duration-300" :class="has('{{ $key }}') ? 'bg-white' : 'bg-white/20'"></span>@endforeach
                </div>
            @endif
        @endif
        @if($editable && $assignment->due_at)
            <div class="flex items-center justify-between gap-3 text-[12.5px] text-emerald-100 {{ $questions ? 'mt-4 border-t border-white/15 pt-3' : '' }}" x-data="{ up: @js($assignment->timeIsUp()) }" x-on:countdown-done.window="up = true"><span><span x-text="up ? 'Time is up' : 'Time left'">{{ $assignment->timeIsUp() ? 'Time is up' : 'Time left' }}</span><span class="block text-[12px] text-emerald-200" x-text="up ? 'You can still submit' : @js('Until ' . $assignment->due_at->format('j M H:i') . ' EAT')">{{ $assignment->timeIsUp() ? 'You can still submit' : 'Until ' . $assignment->due_at->format('j M H:i') . ' EAT' }}</span></span><x-countdown :to="$assignment->due_at" hours :tones="['text-white', 'text-amber-300', 'rounded-lg bg-danger px-2 py-1 text-white']" class="shrink-0 text-[17px] font-semibold" /></div>
        @elseif(! $submitted && ! $round?->isOpen())
            <p class="mt-3 text-[13px] text-emerald-100">This round is closed, so a review can no longer be sent.</p>
        @endif
    </section>

    @if($criteria)
        <section class="rounded-[18px] border border-border bg-card px-5 py-4" aria-label="Your marks by criterion">
            <ul class="flex flex-col gap-3.5">
                @foreach($criteria as $key => [$name, , $max])
                    @php $was = $marked ? null : $review?->score($key); @endphp
                    <li>
                        <div class="flex items-baseline justify-between gap-3 text-[13px]"><span class="font-medium">{{ $name }}</span>
                            <span class="shrink-0 font-mono text-[12.5px]"><b class="font-semibold" @if($marked) :class="started('{{ $key }}') ? '' : 'text-gray-400'" x-text="started('{{ $key }}') ? earned('{{ $key }}') : '–'" @endif>{{ $was !== null ? S::trimNumber($was) : '–' }}</b><span class="text-muted-foreground"> / {{ S::trimNumber($max) }}</span></span></div>
                        <div class="mt-1.5 h-1.5 overflow-hidden rounded-full bg-gray-100"><span class="block h-full w-0 rounded-full transition-[width] duration-500 ease-out {{ $looks[$key]['bar'] }}" @if($marked) :style="{ width: earned('{{ $key }}') / {{ $max }} * 100 + '%' }" @else style="width: {{ min(100, ($was ?? 0) / $max * 100) }}%" @endif></span></div>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @if($editable)
        @php $go = 'flex h-11 w-full items-center justify-between gap-3 rounded-xl px-4 text-[14px] font-semibold text-white transition-colors'; @endphp
        <div class="flex flex-col gap-2">
            <button type="button" x-show="upNext" @if(! $questions) x-cloak @endif x-on:click="next()" class="{{ $go }} bg-foreground hover:bg-gray-800">
                <span x-text="done ? 'Next answer to mark' : 'Start marking'">Start marking</span><span class="flex items-center gap-1.5 font-mono text-[13px] font-medium text-gray-300"><span x-text="upNext ? codes[upNext.section] : ''"></span><x-icon name="arrow-right" class="size-4" /></span></button>
            <button type="button" x-show="! upNext && missing.length" x-cloak x-on:click="go(missing[0].to)" class="{{ $go }} bg-foreground hover:bg-gray-800"><span>Finish your review</span><x-icon name="arrow-right" class="size-4 text-gray-300" /></button>
            <button type="button" x-show="! missing.length" x-cloak x-on:click="finish()" class="{{ $go }} bg-emerald-700 hover:bg-emerald-800"><span>Submit review</span><x-icon name="arrow-right" class="size-4 text-emerald-200" /></button>

            {{-- Is my work safe? It saves by itself, and they can save it and stop at any point. --}}
            <button type="button" x-on:click="saveDraft()" class="flex h-11 w-full items-center justify-center gap-2 rounded-xl border border-input bg-card px-4 text-[14px] font-semibold text-foreground transition-colors hover:bg-gray-100"><x-icon name="save" class="size-4 text-gray-600" x-show="! (asked && saveState === 'saved')" /><x-icon name="check" class="size-4 text-emerald-700" x-show="asked && saveState === 'saved'" x-cloak /><span x-text="draftLabel">Save draft</span></button>
            <div role="status" class="min-h-5 px-1 text-[12.5px] text-muted-foreground">
                <p x-show="saveState === 'new'">Stop whenever you need to. Your marks and comments also save by themselves.</p>
                <p x-show="saveState === 'waiting' || saveState === 'saving'" x-cloak>Saving…</p>
                <p x-show="saveState === 'saved'" x-cloak>Draft saved at <span class="font-mono" x-text="savedAt"></span>. You can leave and finish it later.</p>
                <p x-show="saveState === 'offline'" x-cloak class="text-warn-ink">No connection. Your work is kept on this device and saves when it is back.</p>
                <p x-show="saveState === 'signedout'" x-cloak class="text-warn-ink">You have been signed out. Your work is kept on this device: <a class="font-medium underline" href="{{ route('seed.reviews.show', $assignment) }}" x-on:click="leaving = true">sign in again</a> to carry on.</p>
                <p x-show="saveState === 'refused'" x-cloak class="text-danger-ink">Not saved. <span x-text="problem"></span></p>
            </div>
        </div>
    @elseif($next)
        <a href="{{ route('seed.reviews.show', $next) }}" class="group flex flex-col gap-1 rounded-[18px] border border-emerald-200 bg-emerald-50 px-5 py-4 transition-colors hover:bg-emerald-100">
            <span class="flex items-center justify-between text-[12.5px] font-medium text-emerald-800">Next for you<x-icon name="arrow-right" class="size-4 transition-transform group-hover:translate-x-0.5" /></span>
            <span class="text-[14.5px] font-semibold leading-snug">{{ $next->coi_status === 'pending' ? 'Declare your interests first' : $next->application->title }}</span>
            <span class="font-mono text-xs text-muted-foreground">{{ $next->application->reference }}</span>
        </a>
    @endif
</aside>
