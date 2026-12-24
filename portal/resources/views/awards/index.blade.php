@extends('layouts.app')

{{--
    Awards, from the owner's external grant pages design ("Awards", "Awards: empty" and the
    phone view): funded grants under management, with their period, budget, spend and health.
    GMU sees the portfolio; staff see the grants they lead or work on.
--}}

@php
    use App\Support\DonorLook;
    $user = auth()->user();
    $mine = ! $user->isGmuStaff();
    $health = request('health');
    $here = fn ($key) => route('awards.index', array_filter(['health' => $key, 'search' => request('search'), 'donor_id' => request('donor_id')]));
    $tabs = [
        ''         => ['All', $counts['all'], null],
        'ontrack'  => ['On track', $counts['ontrack'], 'bg-primary'],
        'atrisk'   => ['At risk', $counts['atrisk'], 'bg-warn'],
        'offtrack' => ['Off track', $counts['offtrack'], 'bg-danger'],
    ];
    if (! $mine) {
        $tabs['closeout'] = ['Awaiting closeout', $counts['closeout'], 'bg-subtle'];
    }
    $searching = request('search') || request('donor_id') || $health;
    $title = $mine ? 'My awards' : 'Active awards';
    $flags = collect([$counts['atrisk'] ? $counts['atrisk'] . ' at risk' : null, $counts['offtrack'] ? $counts['offtrack'] . ' off track' : null])->filter()->implode(', ');
    $description = $mine
        ? 'Funded grants you lead or work on'
        : $counts['all'] . ' funded ' . Str::plural('grant', $counts['all']) . ' under management' . ($flags ? ' · ' . $flags : '');
@endphp

@section('title', $title)
@section('context', (\App\Support\StaffNav::viewing() ? 'My work · My awards' : 'Donor funding · ' . ($mine ? 'My awards' : 'Awards')))
@section('band', DonorLook::band($user))

@section('content')
@if(\App\Support\StaffNav::viewing())
    @include('awards.staff-index')
@else
<x-page-header :title="$title" :description="$description">
    @can('create', App\Models\Award::class)
        <x-slot:actions>
            <x-button variant="primary" :href="route('awards.create')" icon="plus">Record an award</x-button>
        </x-slot:actions>
    @endcan
</x-page-header>

<section class="overflow-hidden rounded-xl border border-border bg-card">
    <form method="GET" action="{{ route('awards.index') }}" class="flex flex-wrap items-center gap-2 border-b border-border bg-muted px-3 py-2.5">
        <x-filter-tabs :items="collect($tabs)->mapWithKeys(fn ($tab, $key) => [$here($key ?: null) => $tab])->all()" :active="$here($health ?: null)" label="Show" />
        @if($health)<input type="hidden" name="health" value="{{ $health }}">@endif
        <div class="flex-1"></div>
        <label class="relative flex items-center">
            <span class="sr-only">Search</span>
            <x-icon name="search" class="pointer-events-none absolute left-2.5 size-3.5 text-muted-foreground" />
            <input type="search" name="search" value="{{ request('search') }}" placeholder="{{ $mine ? 'Title or contract' : 'Title, PI, donor or contract' }}" class="input input-sm w-60 max-w-full bg-card pl-8">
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

    @if($awards->isEmpty())
        <x-empty icon="award" :title="$searching ? 'No awards match' : 'No awards yet'">
            @if($searching)
                Nothing matches these filters. <a href="{{ route('awards.index') }}" class="text-primary hover:underline">Show all awards</a>
            @elseif($mine)
                When a donor funds a proposal you lead, GMU records the award and it appears here with its budget, reports and deadlines.
            @else
                When a donor funds a proposal, record the award here. Its reporting schedule and reminders are created from it.
            @endif
        </x-empty>
    @else
        {{-- Phone: one card per award. --}}
        <ul class="divide-y divide-border md:hidden">
            @foreach($awards as $award)
                @php [, $hLabel, $hTone] = $award->health; $burn = $award->burnRate(); @endphp
                <li class="flex flex-col gap-2 px-4 py-3.5">
                    <div class="flex items-start gap-2">
                        <a href="{{ route('awards.show', $award) }}" class="min-w-0 flex-1 font-medium leading-5 text-foreground hover:text-primary">{{ $award->title }}</a>
                        <x-badge :tone="$hTone" dot>{{ $hLabel }}</x-badge>
                    </div>
                    <span class="text-[12.5px] text-muted-foreground">{{ $award->donor?->acronym ?: ($award->donor?->name ?? 'No donor') }} · <span class="font-mono">{{ DonorLook::money($award->total_budget, $award->currency) }}</span></span>
                    <div class="flex items-center gap-2.5">
                        <span class="text-[12.5px] text-muted-foreground">Budget spent</span>
                        <x-meter :value="$burn" :tone="DonorLook::meterTone($hTone)" class="flex-1" label="Budget spent" />
                        <span class="w-9 text-right font-mono text-xs">{{ round($burn) }}%</span>
                    </div>
                </li>
            @endforeach
        </ul>

        <div class="hidden overflow-x-auto md:block">
            <table class="data-table min-w-[960px]">
                <thead><tr>
                    <th class="w-[34%]">Award</th>
                    <th class="w-[13%]">Donor</th>
                    <th class="w-[17%]">Period</th>
                    <th class="w-[11%] text-right">Budget</th>
                    <th class="w-[14%]">Budget spent</th>
                    <th class="w-[11%]">Health</th>
                </tr></thead>
                <tbody>
                    @foreach($awards as $award)
                        @php [, $hLabel, $hTone] = $award->health; $burn = $award->burnRate(); @endphp
                        <tr>
                            <td>
                                <div class="flex min-w-0 flex-col">
                                    <a href="{{ route('awards.show', $award) }}" class="font-medium text-foreground hover:text-primary">{{ $award->title }}</a>
                                    <span class="text-[12.5px] text-muted-foreground"><span class="font-mono">{{ $award->reference() }}</span> · {{ $award->proposal?->leadPi?->name ?? 'No lead PI' }}</span>
                                </div>
                            </td>
                            <td>{{ $award->donor?->acronym ?: ($award->donor?->name ?? '—') }}</td>
                            <td class="whitespace-nowrap text-gray-700">{{ DonorLook::period($award->start_date, $award->end_date) }}</td>
                            <td class="num">{{ DonorLook::money($award->total_budget, $award->currency) }}</td>
                            <td>
                                <div class="flex items-center gap-2.5">
                                    <x-meter :value="$burn" :tone="DonorLook::meterTone($hTone)" class="flex-1" :label="'Budget spent on ' . $award->title" />
                                    <span class="w-9 text-right font-mono text-xs">{{ round($burn) }}%</span>
                                </div>
                            </td>
                            <td><x-badge :tone="$hTone" dot>{{ $hLabel }}</x-badge></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @if($awards->hasPages())
            <div class="border-t border-border px-4 py-3">{{ $awards->links() }}</div>
        @endif
        <div class="flex flex-wrap gap-x-5 gap-y-1 border-t border-border bg-muted px-4 py-2.5 text-[12.5px] text-muted-foreground">
            <span><b class="font-medium text-ok-ink">On track</b>: no report overdue, nothing due in the next 14 days, under 90% of the budget spent</span>
            <span><b class="font-medium text-warn-ink">At risk</b>: a deadline falls in the next 14 days, or over 90% spent</span>
            <span><b class="font-medium text-danger-ink">Off track</b>: a report is overdue, or over 110% spent</span>
        </div>
    @endif
</section>
@endif
@endsection
