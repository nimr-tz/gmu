@extends('layouts.app')

{{--
    Funding calls, from the owner's external grant pages design ("Funding calls" and
    "Funding calls: empty"): outside opportunities GMU records, filtered by where
    they stand, with the donor, deadline, budget and interest so far.
--}}

@php
    use App\Support\DonorLook;
    $here = fn ($filter) => route('calls.index', array_filter(['filter' => $filter, 'search' => request('search'), 'donor_id' => request('donor_id')]));
    $filter = request('filter');
    $tabs = [
        ''             => ['All', $counts['all'], null],
        'open'         => ['Open', $counts['open'], 'bg-primary'],
        'closing_soon' => ['Closing soon', $counts['closing_soon'], 'bg-warn'],
        'past'         => ['Past', $counts['past'], 'bg-subtle'],
    ];
    $searching = request('search') || request('donor_id') || $filter;
@endphp

@section('title', 'Funding calls')
@section('context', 'Donor funding · Funding calls')
@section('band', DonorLook::band(auth()->user()))

@section('content')
<x-page-header title="Funding calls"
    :description="'Outside funding opportunities recorded by GMU' . ($counts['open'] ? ' · ' . $counts['open'] . ' open now' : '')">
    <x-slot:actions>
        <x-button :href="route('shared-calls.create')" icon="link">Share a call you found</x-button>
        @can('create', App\Models\FundingCall::class)
            <x-button variant="primary" :href="route('calls.create')" icon="plus">Post a funding call</x-button>
        @endcan
    </x-slot:actions>
</x-page-header>

{{-- Calls staff shared, waiting on GMU to post them or say why not (the owner, 16 Dec 2026). --}}
@if($shared->isNotEmpty())
    <x-card id="shared" title="Shared by staff" :description="$shared->count() . ' ' . Str::plural('call', $shared->count()) . ' to post or turn down. The person who shared it is told either way.'" flush class="mb-4">
        <ul>
            @foreach($shared as $sc)
                <li class="flex flex-wrap items-start gap-4 border-b border-gray-100 px-4 py-3.5 last:border-b-0" x-data="{ no: false }">
                    <div class="flex min-w-0 flex-[1_1_420px] flex-col gap-1">
                        <a href="{{ $sc->link }}" target="_blank" rel="noopener" class="text-[14.5px] font-semibold leading-snug hover:underline">{{ $sc->title }} <x-icon name="external-link" class="inline size-3.5 text-muted-foreground" /></a>
                        <p class="text-[13px] text-muted-foreground">{{ $sc->donor_name }} · donor’s deadline {{ DonorLook::date($sc->deadline) }} · shared by {{ $sc->sharedBy?->name }} on {{ DonorLook::date($sc->created_at) }}</p>
                        <p class="text-[13.5px] text-gray-700">{{ $sc->why }}</p>
                        @if($sc->document)<a href="{{ route('shared-calls.document', $sc) }}" class="inline-flex items-center gap-1 text-[13px] text-primary hover:underline"><x-icon name="file-text" class="size-3.5" />Call document</a>@endif
                        <form method="POST" action="{{ route('shared-calls.decline', $sc) }}" class="mt-2 flex max-w-xl flex-col gap-2" x-cloak x-show="no">
                            @csrf
                            <x-field label="Why GMU is not taking it up" name="reason" help="{{ $sc->sharedBy?->name }} reads this.">
                                <textarea name="reason" rows="2" class="textarea" required maxlength="1000"></textarea>
                            </x-field>
                            <div class="flex gap-2"><x-button type="submit" variant="stop" size="sm">Tell them</x-button><x-button size="sm" variant="ghost" x-on:click="no = false">Cancel</x-button></div>
                        </form>
                    </div>
                    @can('create', App\Models\FundingCall::class)
                        <div class="flex shrink-0 gap-2" x-show="! no">
                            <x-button size="sm" x-on:click="no = true">Not taking this up</x-button>
                            <x-button size="sm" variant="primary" :href="route('calls.create', ['shared' => $sc->id])" icon="plus">Post this call</x-button>
                        </div>
                    @endcan
                </li>
            @endforeach
        </ul>
    </x-card>
@endif

{{-- Calls the weekly finder found (plan of 14 Dec 2026): GMU checks the flagged facts, then posts or dismisses. --}}
@if($lastRun?->status === 'failed')
    <x-alert tone="danger" title="The last call search did not finish" class="mb-4">{{ $lastRun->started_at->format('j M Y H:i') }}: {{ $lastRun->error }}</x-alert>
@endif
@if($found->isNotEmpty())
    <x-card id="found" title="Found by the call finder" :description="$found->count() . ' ' . Str::plural('call', $found->count()) . ' to check, closing soonest first. Nothing reaches staff until GMU posts it.' . ($lastRun ? ' Last searched ' . $lastRun->started_at->format('j M Y') . '.' : '')" flush class="mb-4">
        <ul>
            @foreach($found as $fc)
                @php $toCheck = count($fc->toCheck()); @endphp
                <li class="flex flex-wrap items-start gap-4 border-b border-gray-100 px-4 py-3.5 last:border-b-0" x-data="{ no: false }">
                    <div class="flex min-w-0 flex-[1_1_420px] flex-col gap-1">
                        <a href="{{ $fc->link }}" target="_blank" rel="noopener" class="text-[14.5px] font-semibold leading-snug hover:underline">{{ $fc->title }} <x-icon name="external-link" class="inline size-3.5 text-muted-foreground" /></a>
                        <p class="text-[13px] text-muted-foreground">{{ $fc->funder }} · closes {{ DonorLook::date($fc->deadline) }} ({{ $fc->deadline->copy()->endOfDay()->diffForHumans() }})@if($fc->amount) · <span class="font-mono">{{ $fc->currency }} {{ number_format((float) $fc->amount) }}</span>@endif</p>
                        @if($fc->what_it_funds)<p class="text-[13.5px] text-gray-700">{{ $fc->what_it_funds }}</p>@endif
                        <div class="mt-0.5 flex flex-wrap gap-1.5">
                            <x-badge>{{ $fc->limitLabel() }}</x-badge>
                            @if($fc->stages === 'letter_of_intent_first')<x-badge>Letter of intent first</x-badge>@endif
                            @if($toCheck)<x-badge tone="warn">{{ $toCheck }} {{ Str::plural('fact', $toCheck) }} to check</x-badge>@else<x-badge tone="pass">Facts confirmed</x-badge>@endif
                        </div>
                        <form method="POST" action="{{ route('found-calls.dismiss', $fc) }}" class="mt-2 flex max-w-xl flex-col gap-2" x-cloak x-show="no">
                            @csrf
                            <x-field label="Why GMU is not taking it up" name="reason" help="The finder reads this, and looks for fewer calls like it.">
                                <textarea name="reason" rows="2" class="textarea" required maxlength="1000"></textarea>
                            </x-field>
                            <div class="flex gap-2"><x-button type="submit" variant="stop" size="sm">Dismiss the call</x-button><x-button size="sm" variant="ghost" x-on:click="no = false">Cancel</x-button></div>
                        </form>
                    </div>
                    <div class="flex shrink-0 gap-2" x-show="! no">
                        <x-button size="sm" x-on:click="no = true">Dismiss</x-button>
                        <x-button size="sm" variant="primary" :href="route('calls.create', ['found' => $fc->id])" icon="plus">Check and post</x-button>
                    </div>
                </li>
            @endforeach
        </ul>
    </x-card>
@endif

<section class="overflow-hidden rounded-xl border border-border bg-card">
    <form method="GET" action="{{ route('calls.index') }}" class="flex flex-wrap items-center gap-2 border-b border-border bg-muted px-3 py-2.5">
        <x-filter-tabs :items="collect($tabs)->mapWithKeys(fn ($tab, $key) => [$here($key ?: null) => $tab])->all()" :active="$here($filter ?: null)" label="Show" />
        @if($filter)<input type="hidden" name="filter" value="{{ $filter }}">@endif
        <div class="flex-1"></div>
        <label class="relative flex items-center">
            <span class="sr-only">Search</span>
            <x-icon name="search" class="pointer-events-none absolute left-2.5 size-3.5 text-muted-foreground" />
            <input type="search" name="search" value="{{ request('search') }}" placeholder="Title, donor or reference" class="input input-sm w-60 max-w-full bg-card pl-8">
        </label>
        @if($donors->isNotEmpty())
            <label class="flex items-center">
                <span class="sr-only">Donor</span>
                <select name="donor_id" class="select select-sm bg-card" x-data x-on:change="$el.form.submit()">
                    <option value="">All donors</option>
                    @foreach($donors as $donor)
                        <option value="{{ $donor->id }}" @selected((string) request('donor_id') === (string) $donor->id)>{{ $donor->acronym ?: $donor->name }}</option>
                    @endforeach
                </select>
            </label>
        @endif
    </form>

    @if($calls->isEmpty())
        <x-empty icon="file-text" :title="$searching ? 'No calls match' : 'No funding calls yet'">
            @if($searching)
                Nothing matches these filters. <a href="{{ route('calls.index') }}" class="text-primary hover:underline">Show all calls</a>
            @else
                When GMU records an outside funding opportunity it appears here, with its deadline and budget. You can then say you are interested.
            @endif
        </x-empty>
    @else
        <div class="overflow-x-auto">
            <table class="data-table min-w-[900px]">
                <thead><tr>
                    <th class="w-[38%]">Call</th>
                    <th class="w-[9%]">Theme</th>
                    <th class="w-[12%]">Deadline</th>
                    <th class="w-[14%] text-right">Estimated budget</th>
                    <th class="w-[15%]">Interest</th>
                    <th class="w-[12%]">Status</th>
                </tr></thead>
                <tbody>
                    @foreach($calls as $call)
                        @php [$stLabel, $stTone] = DonorLook::callStatus($call); @endphp
                        <tr>
                            <td>
                                <div class="flex min-w-0 flex-col">
                                    <a href="{{ route('calls.show', $call) }}" class="font-medium text-foreground hover:text-primary">{{ $call->title }}</a>
                                    <span class="text-[12.5px] text-muted-foreground">{{ $call->donor?->name ?? 'No donor' }} · {{ $call->reference() }}</span>
                                </div>
                            </td>
                            <td>
                                @if($call->theme)
                                    <span class="inline-flex h-5 items-center whitespace-nowrap rounded-md px-[7px] text-xs font-semibold {{ DonorLook::theme($call->theme) }}" title="{{ $call->theme }}">{{ DonorLook::themeShort($call->theme) }}</span>
                                @else
                                    <span class="text-muted-foreground">—</span>
                                @endif
                            </td>
                            <td class="whitespace-nowrap">{{ DonorLook::date($call->deadline) }}</td>
                            <td class="num">{{ $call->estimated_budget !== null ? DonorLook::money($call->estimated_budget, $call->currency) : '—' }}</td>
                            <td class="whitespace-nowrap text-gray-700">
                                {{ $call->interests_count }} interested ·
                                {{ $call->proposals_count ? $call->proposals_count . ' ' . Str::plural('proposal', $call->proposals_count) : 'none yet' }}
                            </td>
                            <td><x-badge :tone="$stTone" dot>{{ $stLabel }}</x-badge></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @if($calls->hasPages())
            <div class="border-t border-border px-4 py-3">{{ $calls->links() }}</div>
        @endif
    @endif
</section>
@endsection
