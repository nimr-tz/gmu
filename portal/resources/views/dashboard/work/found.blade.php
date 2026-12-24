{{--
    Calls the finder found, to read one at a time: along the top, every call by when it closes and
    how far its checking has come; below, the whole call. Nothing is posted from here: the next step
    is the call's own page, where GMU checks each fact on the funder's page, then posts. Expects $pile.
--}}
@php
    use App\Models\FoundCall;
    use App\Support\Days;
    use App\Support\DonorLook;
    $calls = $pile['rows']->pluck('model');
    $first = $calls->firstWhere('id', (int) request('call'))?->id ?? $calls->first()->id;
    $latest = $calls->pluck('finder_run_id')->unique()->count() > 1 ? $calls->max('finder_run_id') : null;   // marked New
    $all = count(FoundCall::FACTS);
    // Each closing month has its own hue, on the card and on the open call. No pink: this large, it reads as red, which means late.
    $hue = fn (FoundCall $c) => ['tint-3', 'tint-4', 'tint-1', 'tint-5'][($c->firstDeadline()->month - 1) % 4];
@endphp
<div class="flex flex-1 flex-col" x-data="{
        at: {{ $first }}, ids: @js($calls->pluck('id')->values()),
        init() { this.$watch('at', () => this.reveal()); this.$watch('pile', () => this.reveal()); this.reveal() },
        {{-- Keep the chosen call in sight in the row, without moving the page. --}}
        reveal() { setTimeout(() => { const row = this.$refs.row, card = row?.querySelector(`[data-call='${this.at}']`); if (card) row.scrollLeft = card.offsetLeft - (row.clientWidth - card.offsetWidth) / 2 }, 60) },
        step(by) { this.at = this.ids[this.ids.indexOf(this.at) + by] ?? this.at },
     }">
    @if($calls->count() > 1)
        <div class="border-b border-border pb-4 pt-3.5">
            <div class="flex items-center justify-between gap-4 px-6">
                <p class="text-[13px] text-muted-foreground"><span class="font-semibold tabular-nums text-foreground" x-text="ids.indexOf(at) + 1">1</span> of {{ $calls->count() }}, closing soonest first</p>
                <div class="flex gap-1">
                    <button type="button" x-on:click="step(-1)" :disabled="ids[0] === at" class="grid size-8 place-items-center rounded-lg text-gray-700 hover:bg-office-soft disabled:opacity-30" aria-label="Previous call"><x-icon name="chevron-left" class="size-4" /></button>
                    <button type="button" x-on:click="step(1)" :disabled="ids[ids.length - 1] === at" class="grid size-8 place-items-center rounded-lg text-gray-700 hover:bg-office-soft disabled:opacity-30" aria-label="Next call"><x-icon name="chevron-right" class="size-4" /></button>
                </div>
            </div>
            <div x-ref="row" class="relative mt-2.5 flex gap-2.5 overflow-x-auto px-6 pb-1 [scrollbar-width:thin]" role="group" aria-label="Found calls">
                @foreach($calls as $c)
                    @php $left = Days::until($c->firstDeadline()); $done = $all - count($c->leftToCheck()); @endphp
                    <button type="button" data-call="{{ $c->id }}" x-on:click="at = {{ $c->id }}" :aria-pressed="at === {{ $c->id }}"
                            class="{{ $hue($c) }} flex w-[216px] shrink-0 flex-col overflow-hidden rounded-xl border text-left transition-colors" :class="at === {{ $c->id }} ? 'border-tint-ink ring-1 ring-tint-ink' : 'border-tint-line hover:border-tint-solid'">
                        <span class="flex w-full items-baseline justify-between gap-2 px-3.5 py-2.5" :class="at === {{ $c->id }} ? 'bg-tint-ink text-white' : 'bg-tint-chip text-tint-ink'"><span class="text-[17px] font-semibold tabular-nums leading-none tracking-[-0.02em]">{{ DonorLook::date($c->firstDeadline()) }}</span><span class="shrink-0 text-[12.5px] font-medium tabular-nums">{{ $left === 0 ? 'Last day' : $left . ' ' . str('day')->plural($left) }}</span></span>
                        <span class="flex w-full flex-1 flex-col px-3.5 pb-3 pt-2.5">
                            <span class="line-clamp-2 text-[13.5px] font-medium leading-snug">{{ $c->title }}</span>
                            <span class="mt-1 block w-full truncate text-[12.5px] text-muted-foreground">@if($c->finder_run_id === $latest)<span class="mr-1 rounded bg-tint-chip px-1.5 py-0.5 font-semibold text-tint-ink">New</span>@endif{{ $c->funder }}</span>
                            <span class="mt-auto flex items-center gap-1.5 pt-2.5 text-[12.5px] {{ $done === $all ? 'font-medium text-pass-ink' : 'text-muted-foreground' }}">@if($done === $all)<x-icon name="check-circle" class="size-3.5" />@endif{{ $done === $all ? 'Checked, ready to post' : ($done ? $done . ' of ' . $all . ' facts checked' : 'Not checked yet') }}</span>
                        </span>
                    </button>
                @endforeach
            </div>
        </div>
    @endif

    @foreach($calls as $f)
        @php
            $left = Days::until($f->firstDeadline());
            $toCheck = count($f->leftToCheck());
            // One funder, one closing day, two titles: often the same call found on two pages.
            $twin = $calls->first(fn ($c) => $c->id !== $f->id && $c->funder === $f->funder && $c->deadline->isSameDay($f->deadline));
        @endphp
        <article x-show="at === {{ $f->id }}" @if($f->id !== $first) x-cloak @endif x-data="{ no: false, why: '' }" class="{{ $hue($f) }} flex flex-1 flex-col">
            <div class="border-b border-border px-6 py-4">@include('calls.partials.found-steps', ['found' => $f, 'on' => 'read'])</div>
            <header class="bg-tint-ink px-6 py-5 text-white">
                <p class="text-[13px] text-white/85">{{ $f->funder }}{{ $f->theme ? ' · ' . $f->theme : '' }}</p>
                <h3 class="mt-1 text-white text-balance max-w-[46ch] text-[24px] font-semibold leading-snug tracking-[-0.02em]">{{ $f->title }}</h3>
                <p class="mt-2 text-[13px]"><a href="{{ $f->link }}" target="_blank" rel="noopener" class="inline-flex items-center gap-1.5 font-medium text-white underline decoration-white/40 underline-offset-4 hover:decoration-white"><x-icon name="external-link" class="size-4" />Open the call on {{ parse_url($f->link, PHP_URL_HOST) }}</a></p>
                @if($twin)<p class="mt-3 text-[13px] text-white/85">This may be the same call as <a href="{{ route('dashboard', ['pile' => 'found', 'call' => $twin->id]) }}" x-on:click.prevent="at = {{ $twin->id }}" class="font-medium text-white underline decoration-white/40 underline-offset-4 hover:decoration-white">{{ $twin->title }}</a>, from the same funder with the same deadline.</p>@endif
                <dl class="mt-5 flex flex-wrap gap-x-10 gap-y-4">
                    <div class="flex flex-col-reverse justify-end"><dt class="mt-1.5 text-[13px] text-white/85">{{ $f->loi_deadline ? 'first stage closes' : 'closes' }}, {{ $left === 0 ? 'today' : $left . ' ' . str('day')->plural($left) . ' left' }}</dt><dd class="text-[26px] font-semibold tabular-nums leading-none tracking-[-0.03em]">{{ DonorLook::date($f->firstDeadline()) }}</dd></div>
                    @if($f->loi_deadline)<div class="flex flex-col-reverse justify-end"><dt class="mt-1.5 text-[13px] text-white/85">full application due</dt><dd class="text-[26px] font-semibold tabular-nums leading-none tracking-[-0.03em]">{{ DonorLook::date($f->deadline) }}</dd></div>@endif
                    @if($f->amount)<div class="flex flex-col-reverse justify-end"><dt class="mt-1.5 text-[13px] text-white/85">the most for one award</dt><dd class="text-[26px] font-semibold tabular-nums leading-none tracking-[-0.03em]">{{ $f->currency }} {{ number_format((float) $f->amount) }}</dd></div>@endif
                </dl>
            </header>
            <div class="flex flex-1 flex-col gap-6 px-6 py-6 xl:flex-row">
                <div class="flex min-w-0 flex-1 flex-col">
                    @if($f->what_it_funds)<h4 class="text-[14px] font-semibold text-tint-ink">What it funds</h4><p class="mt-1 max-w-[62ch] text-pretty text-[15px] leading-relaxed text-gray-800">{{ $f->what_it_funds }}</p>@endif
                    @if($f->why_it_fits)<h4 class="mt-5 text-[14px] font-semibold text-tint-ink">Why it fits NIMR</h4><p class="mt-1 max-w-[62ch] text-pretty text-[15px] leading-relaxed text-gray-800">{{ $f->why_it_fits }}</p>@endif
                    <div class="mt-7">
                        <div class="flex flex-wrap items-center gap-2" x-show="! no">
                            <a href="{{ route('found-calls.show', $f) }}" class="inline-flex h-11 items-center gap-2 rounded-xl bg-office px-5 text-[14px] font-semibold text-white hover:bg-office-deep">{{ $toCheck === $all ? 'Check the facts' : ($toCheck ? 'Carry on checking' : 'Go on to post it') }}<x-icon name="arrow-right" class="size-4" /></a>
                            <button type="button" x-on:click="no = true; $nextTick(() => $refs.reason.focus())" class="inline-flex h-11 items-center rounded-xl px-4 text-[14px] font-medium text-gray-700 hover:bg-office-soft">Dismiss</button>
                        </div>
                        @include('calls.partials.dismiss-found', ['found' => $f])
                    </div>
                </div>
                <div class="min-w-0 self-start rounded-xl border border-tint-line bg-tint px-5 py-4 xl:w-[350px] xl:shrink-0 2xl:w-[430px]">
                    <h4 class="text-[15px] font-semibold">What the search found</h4>
                    <p class="mt-0.5 text-[13px] text-muted-foreground">{{ $toCheck ? 'With the funder’s own words. GMU checks each one next.' : 'GMU has checked every fact.' }}</p>
                    <div class="mt-1">@include('calls.partials.found-facts', ['found' => $f])</div>
                </div>
            </div>
        </article>
    @endforeach
</div>
