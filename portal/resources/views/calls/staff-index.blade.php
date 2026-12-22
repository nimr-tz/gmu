{{--
    Donor calls as staff read them: the band with the tabs and search, then one card per call, the
    open ones first by closing date, each with its date, money and whether they have said they are
    interested. Donor funding is violet everywhere staff see it; a call that is over is grey.
--}}
@php
    use App\Support\DonorLook;
    $said = ['pending' => ['You are interested: waiting on GMU', 'warn'], 'selected' => ['You are on the team', 'ok'], 'not_selected' => ['Not selected this time', 'neutral']];
@endphp
<x-staff-list title="Donor calls" :description="$counts['open'] ? $counts['open'] . ' open now. Say you are interested, and GMU builds the proposal team.' : 'No donor call is open right now. Earlier ones stay here to read.'"
    :tabs="collect($tabs)->mapWithKeys(fn ($tab, $key) => [$here($key ?: null) => $tab])->all()" :active="$here($filter ?: null)"
    :action="route('calls.index')" :keep="['filter' => $filter]" placeholder="Title, donor or reference" :total="$counts['all']">
    @if($donors->isNotEmpty())
        <x-slot:filters>
            <label class="flex items-center"><span class="sr-only">Donor</span>
                <select name="donor_id" class="select h-[38px] max-w-[190px] rounded-[10px] border-0 bg-white text-[13.5px] text-foreground" x-data x-on:change="$el.form.submit()">
                    <option value="">All donors</option>
                    @foreach($donors as $donor)<option value="{{ $donor->id }}" @selected((string) request('donor_id') === (string) $donor->id)>{{ $donor->acronym ?: $donor->name }}</option>@endforeach
                </select>
            </label>
        </x-slot:filters>
    @endif

    @if($calls->isEmpty())
        <x-staff-empty icon="globe" :title="$searching ? 'No calls match' : 'No donor calls yet'">
            @if($searching) Nothing matches these filters. <a href="{{ route('calls.index') }}" class="font-medium text-primary hover:underline">Show all calls</a>
            @else When GMU posts a call from an outside donor it appears here, with its deadline and budget. You can then say you are interested. @endif
        </x-staff-empty>
    @else
        <ul class="grid gap-4 xl:grid-cols-2">
            @foreach($calls as $call)
                @php
                    [$stLabel, $stTone] = DonorLook::callStatus($call);
                    $over = $stTone === 'neutral';
                    $mineHere = $mine[$call->id] ?? null;
                @endphp
                <li class="{{ $over ? 'tint-closed' : 'tint-4' }} flex flex-col overflow-hidden rounded-[18px] border border-tint-line bg-card shadow-lift">
                    <div class="flex items-start gap-4 bg-tint px-5 py-4">
                        <span class="flex w-[66px] shrink-0 flex-col items-center justify-center rounded-[12px] bg-tint-ink py-3 leading-none text-white">
                            @if($call->deadline)<b class="text-[26px] font-semibold tracking-[-0.03em] tabular-nums">{{ $call->deadline->format('j') }}</b><span class="mt-1 text-[12px] font-medium text-white/90">{{ $call->deadline->format($call->deadline->isCurrentYear() ? 'M' : 'M y') }}</span>@else<x-icon name="calendar" class="size-6" />@endif
                        </span>
                        <div class="min-w-0 flex-1">
                            <p class="text-[12.5px] font-medium text-tint-ink">{{ $call->donor?->name ?? 'No donor recorded' }}</p>
                            <h2 class="mt-0.5 text-balance text-[17.5px] font-semibold leading-snug tracking-[-0.015em]"><a href="{{ route('calls.show', $call) }}" class="hover:text-tint-ink">{{ $call->title }}</a></h2>
                            <p class="mt-1 text-[12.5px] text-gray-600"><span class="font-mono text-[12px]">{{ $call->reference() }}</span>@if($call->theme) · {{ $call->theme }}@endif</p>
                        </div>
                    </div>
                    <div class="flex flex-1 flex-col justify-between gap-4 border-t border-tint-line px-5 py-4">
                        <p class="line-clamp-2 text-[13.5px] leading-normal text-gray-700">{{ $call->description ?: 'The call document has the full text.' }}</p>
                        <dl class="flex flex-wrap gap-x-10 gap-y-3">
                            <div><dt class="text-[12.5px] text-muted-foreground">Budget</dt><dd class="mt-0.5 text-[17px] font-semibold tracking-[-0.02em] tabular-nums">{{ $call->estimated_budget !== null ? DonorLook::shortMoney($call->estimated_budget, $call->currency) : 'Not given' }}</dd></div>
                            <div><dt class="text-[12.5px] text-muted-foreground">Interested</dt><dd class="mt-0.5 text-[17px] font-semibold tracking-[-0.02em] tabular-nums">{{ $call->interests_count }}</dd></div>
                            <div class="ml-auto self-end"><dt class="sr-only">Status</dt><dd><x-badge :tone="$stTone" dot>{{ $stLabel }}</x-badge></dd></div>
                        </dl>
                    </div>
                    <div class="flex min-h-[60px] flex-wrap items-center justify-between gap-3 border-t border-border bg-muted px-5 py-2.5">
                        @if($mineHere)<x-badge :tone="$said[$mineHere][1] ?? 'neutral'" dot>{{ $said[$mineHere][0] ?? $said['pending'][0] }}</x-badge>@else<span></span>@endif
                        @if($over || $mineHere)
                            <a href="{{ route('calls.show', $call) }}" class="inline-flex items-center gap-1 text-[13.5px] font-medium text-primary hover:underline">Read the call<x-icon name="arrow-right" class="size-3.5" /></a>
                        @else
                            <a href="{{ route('calls.show', $call) }}" class="inline-flex h-10 items-center gap-2 rounded-xl border border-blue-200 bg-card px-4 text-[13.5px] font-semibold text-blue-700 hover:bg-blue-50">Read and say you are interested<x-icon name="arrow-right" class="size-4" /></a>
                        @endif
                    </div>
                </li>
            @endforeach
        </ul>
        @if($calls->hasPages())<div class="mt-5">{{ $calls->links() }}</div>@endif
    @endif
</x-staff-list>
