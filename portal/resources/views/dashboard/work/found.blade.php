{{--
    Calls the finder found, one at a time: along the top, each call by how long it has left; below,
    what it funds and why it fits NIMR, beside the facts with the funder's own words. GMU goes on to
    post it, or dismisses it here with a reason. Expects $pile.
--}}
@php
    use App\Support\Days;
    use App\Support\DonorLook;
@endphp
<div class="flex flex-1 flex-col" x-data="{ at: 0 }">
    @if($pile['rows']->count() > 1)
        <div class="flex gap-2 overflow-x-auto border-b border-border px-6 py-4" role="group" aria-label="Found calls, closing soonest first">
            @foreach($pile['rows'] as $i => $row)
                @php $left = Days::until($row['model']->firstDeadline()); @endphp
                <button type="button" x-on:click="at = {{ $i }}" :aria-pressed="at === {{ $i }}" class="flex w-[190px] shrink-0 flex-col rounded-xl border px-3.5 py-3 text-left transition-colors" :class="at === {{ $i }} ? 'border-office bg-office-soft' : 'border-border hover:border-office-line'">
                    <span class="text-[17px] font-semibold tabular-nums leading-none tracking-[-0.02em]">{{ $left === 0 ? 'Last day' : $left . ' ' . str('day')->plural($left) }}</span>
                    <span class="mt-2 line-clamp-2 text-[13px] leading-snug">{{ $row['title'] }}</span>
                </button>
            @endforeach
        </div>
    @endif
    @foreach($pile['rows'] as $i => $row)
        @php $f = $row['model']; $left = Days::until($f->firstDeadline()); $check = count($f->toCheck()); @endphp
        <article x-show="at === {{ $i }}" @if($i) x-cloak @endif x-data="{ no: false }" class="flex flex-1 flex-col gap-6 px-6 py-5 xl:flex-row">
            <div class="flex min-w-0 flex-1 flex-col">
                <p class="text-[13px] text-muted-foreground">{{ $f->funder }}{{ $f->theme ? ' · ' . $f->theme : '' }}</p>
                <h3 class="mt-1 text-balance text-[20px] font-semibold leading-snug tracking-[-0.02em]"><a href="{{ $f->link }}" target="_blank" rel="noopener" class="hover:underline">{{ $f->title }}<x-icon name="external-link" class="ml-1.5 inline size-4 text-muted-foreground" /></a></h3>
                <div class="mt-4 flex flex-wrap gap-x-10 gap-y-3">
                    <p><span class="block text-[24px] font-semibold tabular-nums leading-none tracking-[-0.03em]">{{ $left === 0 ? 'Today' : $left . ' ' . str('day')->plural($left) }}</span><span class="mt-1.5 block text-[13px] text-muted-foreground">{{ $f->loi_deadline ? 'to send the first stage, by' : 'to apply, by' }} {{ DonorLook::date($f->firstDeadline()) }}</span></p>
                    @if($f->amount)<p><span class="block text-[24px] font-semibold tabular-nums leading-none tracking-[-0.03em]">{{ $f->currency }} {{ number_format((float) $f->amount) }}</span><span class="mt-1.5 block text-[13px] text-muted-foreground">the most for one award</span></p>@endif
                </div>
                @if($f->what_it_funds)<p class="mt-5 text-[13px] font-medium text-office">What it funds</p><p class="mt-1 max-w-[62ch] text-pretty text-[15px] leading-relaxed text-gray-800">{{ $f->what_it_funds }}</p>@endif
                @if($f->why_it_fits)<p class="mt-4 text-[13px] font-medium text-office">Why it fits NIMR</p><p class="mt-1 max-w-[62ch] text-pretty text-[15px] leading-relaxed text-gray-800">{{ $f->why_it_fits }}</p>@endif
                <div class="mt-auto pt-6">
                    <div class="flex flex-wrap items-center gap-2" x-show="! no">
                        <a href="{{ $row['url'] }}" class="inline-flex h-11 items-center gap-2 rounded-xl bg-office px-5 text-[14px] font-semibold text-white hover:bg-office-deep">Check and post<x-icon name="arrow-right" class="size-4" /></a>
                        <button type="button" x-on:click="no = true; $nextTick(() => setTimeout(() => $refs.reason.focus()))" class="inline-flex h-11 items-center rounded-xl px-4 text-[14px] font-medium text-gray-700 hover:bg-office-soft">Dismiss</button>
                    </div>
                    <form method="POST" action="{{ route('found-calls.dismiss', $f) }}" x-cloak x-show="no" class="flex max-w-xl flex-col gap-2.5">
                        @csrf
                        <x-field label="Why GMU is not taking it up" name="reason" help="Kept with the call. If a later file brings it again, the portal skips it.">
                            <textarea x-ref="reason" name="reason" rows="2" class="textarea" required maxlength="1000"></textarea>
                        </x-field>
                        <div class="flex gap-2"><x-button type="submit" variant="stop">Dismiss the call</x-button><x-button variant="ghost" x-on:click="no = false">Keep it</x-button></div>
                    </form>
                </div>
            </div>
            <div class="min-w-0 xl:w-[400px] xl:shrink-0 xl:border-l xl:border-border xl:pl-6">
                <p class="text-[14px] font-semibold">{{ $check ? $check . ' ' . str('fact')->plural($check) . ' to check before posting' : 'Every fact was confirmed on the funder’s page' }}</p>
                <div class="mt-1">@include('calls.partials.found-facts', ['found' => $f])</div>
            </div>
        </article>
    @endforeach
</div>
