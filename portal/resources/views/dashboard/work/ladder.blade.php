{{--
    Signing off: recommended proposals against the money. The bar is the call's funds: what is
    approved, what the DRCP and the DG hold, and what is ticked here; it moves as GMU ticks.
    Sends exactly as the ranking does. Expects $pile. data: DeskWork::ladder().
--}}
@php
    use App\Support\SeedGrant as S;
    $m = fn ($n) => S::trimNumber(round($n / 1e6, 1)) . 'M';
    $id = fn ($item) => (string) $item['row']['model']->id;
    $amounts = $pile['data']->flatMap(fn ($c) => $c['items'])->mapWithKeys(fn ($item) => ['p' . $id($item) => $item['amount']]);
    // Ticked to begin with: the best first, as far as each call's money goes.
    $first = $pile['data']->flatMap(fn ($c) => $c['on']->map(fn ($on) => (string) $on))->values();
@endphp
<form method="POST" action="{{ route('seed.ranking.send') }}" class="flex flex-1 flex-col"
      x-data="{ amounts: @js($amounts), on: @js($first),
                sum(ids) { return ids.filter(id => this.on.includes(id)).reduce((t, id) => t + this.amounts['p' + id], 0) },
                short(n) { return (Math.round(n / 1e5) / 10) + 'M' } }">
    @csrf
    <div class="flex flex-1 flex-col divide-y divide-border">
        @foreach($pile['data'] as $c)
            @php
                $ids = $c['items']->map($id)->values();
                $held = $c['approved'] + $c['ahead']; $asked = $c['items']->sum('amount'); $ticked = $c['items']->filter(fn ($item) => $c['on']->contains($item['row']['model']->id))->sum('amount');
            @endphp
            <section class="{{ $c['call']->tintClass() }} px-6 py-5" x-data="{ get ticked() { return this.sum(@js($ids)) }, get left() { return {{ $c['envelope'] - $held }} - this.ticked } }">
                <div class="flex flex-wrap items-end justify-between gap-x-6 gap-y-2">
                    <div class="min-w-0">@include('seed.partials.call-tag', ['call' => $c['call']])</div>
                    @if($c['envelope'])
                        <p class="text-[13.5px]"><span class="text-[22px] font-semibold tabular-nums tracking-[-0.03em]" x-text="short(Math.abs(left))">{{ $m(abs($c['envelope'] - $held - $ticked)) }}</span>
                            <span x-text="left < 0 ? 'more than the call has' : 'left of {{ $m($c['envelope']) }}'" :class="left < 0 ? 'font-medium text-danger-ink' : 'text-muted-foreground'">{{ $held + $ticked > $c['envelope'] ? 'more than the call has' : 'left of ' . $m($c['envelope']) }}</span></p>
                    @endif
                </div>
                <div class="mt-3">@include('seed.partials.money-bar', ['money' => $c])</div>
                <div class="mt-4 flex flex-col gap-2">
                    @foreach($c['items'] as $item)
                        @php $a = $item['row']['model']; $full100 = fn ($n) => min(100, $n / $c['max'] * 100); @endphp
                        <div class="flex items-center gap-4 rounded-xl border px-4 py-3 transition-colors" :class="on.includes('{{ $a->id }}') ? 'border-office-line bg-office-soft' : 'border-border'">
                            <input type="checkbox" name="ids[]" value="{{ $a->id }}" x-model="on" @checked($c['on']->contains($a->id)) class="checkbox size-5 accent-office" aria-label="Sign off {{ $a->reference }}">
                            <div class="min-w-0 flex-1"><a href="{{ $a->gmuUrl() }}" class="line-clamp-1 text-[14px] font-medium hover:underline">{{ $a->title }}</a><p class="mt-0.5 text-[12.5px] text-muted-foreground">Ranked {{ $item['rank'] }} · {{ $item['row']['person'] }}@if($sent = \App\Support\CallMoney::returned($a))<span class="font-medium text-warn-ink"> · returned by the {{ \App\Models\Seed\SeedApproval::LEVELS[$sent->level] }}</span>@endif</p></div>
                            <div class="w-[112px] shrink-0 max-md:hidden">
                                <p class="text-[13px] font-semibold tabular-nums">{{ $item['score'] === null ? '–' : S::trimNumber($item['score']) }}<span class="font-normal text-muted-foreground"> / {{ S::trimNumber($c['max']) }}</span></p>
                                <div class="relative mt-1.5 h-1.5 rounded-full bg-gray-200" title="The dark line is the pass mark, {{ S::trimNumber($c['pass']) }}"><span class="absolute inset-y-0 left-0 rounded-full bg-tint-solid" style="width: {{ $full100($item['score'] ?? 0) }}%"></span><span class="absolute -inset-y-1 w-0.5 bg-foreground" style="left: {{ $full100($c['pass']) }}%"></span></div>
                            </div>
                            <p class="w-[64px] shrink-0 text-right text-[15px] font-semibold tabular-nums">{{ $m($item['amount']) }}</p>
                        </div>
                    @endforeach
                </div>
            </section>
        @endforeach
    </div>
    <div class="flex flex-wrap items-center gap-x-4 gap-y-2 border-t border-border px-6 py-4">
        <button type="submit" :disabled="! on.length" class="inline-flex h-11 items-center gap-2 rounded-xl bg-office px-5 text-[14px] font-semibold text-white hover:bg-office-deep disabled:cursor-not-allowed disabled:opacity-40"><x-icon name="send" class="size-4" /><span x-text="on.length ? 'Sign off ' + on.length + ' and send to the DRCP' : 'Tick at least one'">Sign off and send to the DRCP</span></button>
        <span class="text-[13px] text-muted-foreground">After the DRCP, the Director General decides.</span>
    </div>
</form>
