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

@section('title', \App\Support\StaffNav::viewing() ? 'Donor calls' : 'Funding calls')
@section('context', \App\Support\StaffNav::viewing() ? 'Donor grants · Donor calls' : 'Donor funding · Funding calls')
@section('band', DonorLook::band(auth()->user()))

@section('content')
@if(\App\Support\StaffNav::viewing())
    @include('calls.staff-index')
@else
<x-page-header title="Funding calls"
    :description="'Outside funding opportunities recorded by GMU' . ($counts['open'] ? ' · ' . $counts['open'] . ' open now' : '')">
    @can('create', App\Models\FundingCall::class)
        <x-slot:actions>
            @if($canUpload) @include('calls.partials.upload-found') @endif
            <x-button variant="primary" :href="route('calls.create')" icon="plus">Post a funding call</x-button>
        </x-slot:actions>
    @endcan
</x-page-header>

@if($lastRun?->status === 'failed')
    <x-alert tone="danger" title="The last found calls were not all checked" class="mb-4">Received {{ $lastRun->started_at->format('j M Y H:i') }}. {{ $lastRun->requested_by ? 'Upload it again for the rest: calls GMU already has are skipped.' : 'The next daily search brings the rest again.' }}</x-alert>
@endif
@if($lastRun && $lastRun->status === 'done')
    <p class="mb-3 text-[13px] text-muted-foreground">Last search for calls: {{ $lastRun->started_at->format('j M Y H:i') }}, {{ $lastRun->kept ? $lastRun->kept . ' new' : 'nothing new' }}.</p>
@endif
@if($foundCount)
    <x-alert tone="warn" :title="$foundCount . ' found ' . str('call')->plural($foundCount) . ' to check'" class="mb-4">Found by the call finder. Staff see nothing until GMU posts it. <a href="{{ route('dashboard', ['pile' => 'found']) }}" class="font-medium underline">Check them on the dashboard</a></x-alert>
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
@endif
@endsection
