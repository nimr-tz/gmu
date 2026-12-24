@extends('layouts.app')

{{--
    Donor reports, from the owner's external grant pages design ("Reports" and "Reports:
    empty"): the technical and financial reports owed to donors, made from each award's
    reporting schedule, filtered by where they stand.
--}}

@php
    use App\Support\DonorLook;
    $user = auth()->user();
    $mine = ! $user->isGmuStaff();
    $view = request('view');
    $here = fn ($key) => route('reports.index', array_filter(['view' => $key, 'search' => request('search'), 'award_id' => request('award_id')]));
    $tabs = ['' => ['All', $counts['all'], null], 'overdue' => ['Overdue', $counts['overdue'], 'bg-danger'], 'due' => ['Due in 30 days', $counts['due'], 'bg-warn']];
    if (! $mine) {
        $tabs['gmu'] = ['With GMU', $counts['gmu'], 'bg-review'];
    }
    $tabs['sent'] = ['Sent', $counts['sent'], 'bg-primary'];
    $searching = request('search') || request('award_id') || request('status') || request('type') || $view;
    $title = $mine ? 'My reports' : 'Reports';
@endphp

@section('title', $title)
@section('context', (\App\Support\StaffNav::viewing() ? 'My work · ' : 'Donor funding · ') . $title)
@section('band', DonorLook::band($user))

@section('content')
@if(\App\Support\StaffNav::viewing())
    @include('reports.staff-index')
@else
<x-page-header :title="$title" :description="$mine ? 'Reports owed to donors for the awards you lead' : 'Technical and financial reports owed to donors · created from each award’s reporting schedule'">
    @can('create', App\Models\Report::class)
        @unless($mine)
            <x-slot:actions>
                <x-button variant="primary" :href="route('reports.create')" icon="plus">Record a report</x-button>
            </x-slot:actions>
        @endunless
    @endcan
</x-page-header>

<section class="overflow-hidden rounded-xl border border-border bg-card">
    <form method="GET" action="{{ route('reports.index') }}" class="flex flex-wrap items-center gap-2 border-b border-border bg-muted px-3 py-2.5">
        <x-filter-tabs :items="collect($tabs)->mapWithKeys(fn ($tab, $key) => [$here($key ?: null) => $tab])->all()" :active="$here($view ?: null)" label="Show" />
        @if($view)<input type="hidden" name="view" value="{{ $view }}">@endif
        @if(request('award_id'))<input type="hidden" name="award_id" value="{{ request('award_id') }}">@endif
        <div class="flex-1"></div>
        <label class="relative flex items-center">
            <span class="sr-only">Search</span>
            <x-icon name="search" class="pointer-events-none absolute left-2.5 size-3.5 text-muted-foreground" />
            <input type="search" name="search" value="{{ request('search') }}" placeholder="Report, award or donor" class="input input-sm w-60 max-w-full bg-card pl-8">
        </label>
    </form>

    @if($reports->isEmpty())
        <x-empty icon="clipboard-list" :title="$searching ? 'No reports match' : 'No reports due'">
            @if($searching)
                Nothing matches these filters. <a href="{{ route('reports.index') }}" class="text-primary hover:underline">Show all reports</a>
            @elseif($mine)
                Reports appear here once GMU records an award you lead. Each one is created from the award’s reporting schedule, with its due date and period.
            @else
                Reports appear here when an award is recorded. Each one is created from the award’s reporting schedule, with its due date and period.
            @endif
        </x-empty>
    @else
        <div class="overflow-x-auto">
            <table class="data-table min-w-[960px]">
                <thead><tr>
                    <th class="w-[32%]">Report</th>
                    <th class="w-[10%]">Type</th>
                    <th class="w-[15%]">Period</th>
                    <th class="w-[11%]">Due</th>
                    <th class="w-[17%]">Status</th>
                    <th class="w-[15%]">Sent to donor</th>
                </tr></thead>
                <tbody>
                    @foreach($reports as $report)
                        @php [, $sLabel, $sTone] = DonorLook::reportStatus($report); @endphp
                        <tr>
                            <td>
                                <div class="flex min-w-0 flex-col">
                                    <a href="{{ route('reports.show', $report) }}" class="font-medium text-foreground hover:text-primary">{{ $report->title }}</a>
                                    <span class="text-[12.5px] text-muted-foreground"><span class="font-mono">{{ $report->award?->reference() }}</span> · {{ $report->award?->donor?->acronym ?: ($report->award?->donor?->name ?? 'No donor') }}</span>
                                </div>
                            </td>
                            <td>{{ DonorLook::reportType($report->report_type) }}</td>
                            <td class="whitespace-nowrap text-gray-700">{{ DonorLook::months($report->period_start, $report->period_end) }}</td>
                            <td class="whitespace-nowrap">{{ DonorLook::date($report->due_date) }}</td>
                            <td><x-badge :tone="$sTone" dot>{{ $sLabel }}</x-badge></td>
                            <td class="whitespace-nowrap {{ $report->sent_to_donor_on ? '' : 'text-muted-foreground' }}">{{ $report->sent_to_donor_on ? DonorLook::date($report->sent_to_donor_on) : 'Not sent' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @if($reports->hasPages())
            <div class="border-t border-border px-4 py-3">{{ $reports->links() }}</div>
        @endif
    @endif
</section>
@endif
@endsection
