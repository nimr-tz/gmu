{{--
    GMU's work, in piles. The left side lists the piles in the order the work happens, with how
    many are in each; the right side opens the chosen pile as a workspace shaped for its job.
    The address keeps the choice, so coming back from an item opens the same pile.
    Part of dashboard/index. Expects $piles (GmuDesk::piles()) and $open, the pile to open on.
--}}
@php
    $parts = ['seed' => 'Internal grant', 'donor' => 'Donor funding'];
    // Each stage's hue, as in the bar on the band.
    $hues = ['concept' => 'bg-blue-100 text-blue-700', 'proposal' => 'bg-pink-100 text-pink-700', 'approval' => 'bg-sky-100 text-sky-700', 'donor' => 'bg-violet-100 text-violet-700'];
    // How long a row has waited on GMU, in whole days.
    $days = fn ($row) => ($from = $row['since'] ?? null) && $from->isPast() ? (int) $from->copy()->startOfDay()->diffInDays(now()->startOfDay()) : null;
    $order = $piles->keys()->all();
@endphp
@if($piles->isEmpty())
    <section class="flex flex-col items-center gap-1.5 rounded-[18px] border border-border bg-card px-6 py-14 text-center shadow-lift">
        <span class="mb-1.5 grid size-12 place-items-center rounded-2xl bg-pass-soft text-pass-ink"><x-icon name="check-circle" class="size-6" /></span>
        <h2 class="text-[20px] font-semibold tracking-[-0.02em]">All caught up</h2>
        <p class="max-w-[52ch] text-[14px] text-muted-foreground">When something needs GMU, it appears here, sorted by what there is to do.</p>
    </section>
@else
    <section class="overflow-hidden rounded-[18px] border border-border bg-card shadow-lift lg:grid lg:grid-cols-[330px_minmax(0,1fr)]" aria-label="Waiting on GMU"
             {{-- Doing something here comes back to the same place on the page, with what happened said in the desk itself. --}}
             x-on:submit="sessionStorage.setItem('desk', window.scrollY)"
             x-init="const y = sessionStorage.getItem('desk'); sessionStorage.removeItem('desk'); if (y && done) $nextTick(() => { window.scrollTo(0, Number(y)); if ($refs.open.getBoundingClientRect().top < 56) $refs.open.scrollIntoView({ block: 'start' }) })"
             x-data="{ pile: @js($open), done: @js((bool) session('success')), pick(key) {
                 this.pile = key; this.done = false;
                 const url = new URL(window.location); url.searchParams.set('pile', key); window.history.replaceState(null, '', url);
                 if (window.innerWidth < 1024) this.$nextTick(() => this.$refs.open.scrollIntoView({ block: 'start' }));
             } }">
        {{-- The piles --}}
        <div class="flex flex-col gap-4 bg-office-soft px-3 pb-4 pt-4 lg:border-r lg:border-office-edge">
            @foreach($piles->groupBy('part', true) as $part => $mine)
                <div>
                    <p class="mb-1.5 px-2 text-[13px] font-medium text-gray-600">{{ $parts[$part] }}</p>
                    <ul class="flex flex-col gap-0.5">
                        @foreach($mine as $key => $pile)
                            <li><button type="button" x-on:click="pick('{{ $key }}')" :aria-pressed="pile === '{{ $key }}'"
                                        class="flex min-h-[40px] w-full items-center gap-2.5 rounded-[11px] py-1 pl-1.5 pr-3 text-left transition-colors"
                                        :class="pile === '{{ $key }}' ? 'bg-office text-white shadow-sm' : 'hover:bg-office-edge/70'">
                                <span class="grid size-[30px] shrink-0 place-items-center rounded-[8px] {{ $hues[$pile['stage']] }}"><x-icon :name="$pile['icon']" class="size-4" /></span>
                                <span class="min-w-0 flex-1 text-[14px] font-medium leading-tight">{{ $pile['title'] }}</span>
                                @if($pile['late'])<span class="rounded-md bg-danger px-1.5 py-0.5 text-[11.5px] font-semibold text-white">{{ $pile['late'] === $pile['total'] ? 'Late' : $pile['late'] . ' late' }}</span>@endif
                                <span class="min-w-6 text-right text-[17px] font-semibold tabular-nums tracking-[-0.02em]">{{ $pile['total'] }}</span>
                            </button></li>
                        @endforeach
                    </ul>
                </div>
            @endforeach
        </div>

        {{-- The open pile, in the workspace made for its job (dashboard/work) --}}
        <div x-ref="open" class="flex min-w-0 scroll-mt-14 flex-col">
            @if(session('success'))
                <p role="status" x-show="done" class="flex items-center gap-2.5 border-b border-pass-line bg-pass-soft px-6 py-3 text-[13.5px] font-medium text-pass-ink"><x-icon name="check-circle" class="size-[18px] shrink-0" />{{ session('success') }}</p>
            @endif
            @foreach($piles as $key => $pile)
                @php $next = $order[array_search($key, $order, true) + 1] ?? null; @endphp
                <div x-show="pile === '{{ $key }}'" @if($key !== $open) x-cloak @endif class="flex flex-1 flex-col">
                    <header class="flex items-center gap-4 border-b border-border px-6 py-4">
                        <span class="grid size-11 shrink-0 place-items-center rounded-xl {{ $hues[$pile['stage']] }}"><x-icon :name="$pile['icon']" class="size-5" /></span>
                        <div class="min-w-0 flex-1">
                            <h2 class="text-[21px] font-semibold leading-tight tracking-[-0.02em]">{{ $pile['title'] }}</h2>
                            <p class="mt-0.5 text-[13.5px] text-muted-foreground">{{ $pile['what'] }}@if($pile['rows']->count() < $pile['total']). {{ $pile['total'] - $pile['rows']->count() }} more follow as you clear these @endif</p>
                        </div>
                        @if($next)<button type="button" x-on:click="pick('{{ $next }}')" class="hidden h-9 shrink-0 items-center gap-2 rounded-lg px-3 text-[13px] text-muted-foreground hover:bg-office-soft hover:text-foreground xl:inline-flex">Next: {{ $piles[$next]['title'] }}<x-icon name="arrow-right" class="size-3.5" /></button>@endif
                    </header>
                    @include('dashboard.work.' . $pile['view'], ['pile' => $pile + ['key' => $key]])
                </div>
            @endforeach
        </div>
    </section>
@endif
