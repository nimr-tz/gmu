@extends('layouts.app')

{{--
    GMU's home page with the donor funding part switched on, from the owner's external grant
    pages design ("Main"): what waits on GMU from both parts of the portal, calls closing,
    donor deliverables due and the awards at a glance. Each row says which part it belongs to;
    the two processes stay separate. The seed grant overview keeps its own page.
--}}

@php
    use App\Support\DonorLook;
    $tint = ['neutral' => 'border-border bg-muted', 'blue' => 'border-blue-100 bg-blue-50', 'violet' => 'border-violet-100 bg-violet-50'];
@endphp

@section('title', 'Dashboard')
@section('context', 'Home · Dashboard')
@section('band', DonorLook::band($user))

@section('content')
<x-page-header title="Dashboard" :description="now()->format('l, j M Y') . ' · seed grant and donor funding together'">
    <x-slot:actions>
        @can('manage-seed-grants')
            <x-button :href="route('seed.overview')" icon="layout-dashboard">Seed grant overview</x-button>
        @endcan
        @can('create', App\Models\FundingCall::class)
            <x-button :href="route('calls.create')" icon="plus">Post a funding call</x-button>
        @endcan
        @can('manage-seed-grants')
            <x-button variant="primary" :href="route('seed.calls.create')" icon="plus">New seed grant call</x-button>
        @endcan
    </x-slot:actions>
</x-page-header>

<div class="mb-4 grid gap-3 grid-cols-[repeat(auto-fit,minmax(180px,1fr))]">
    @foreach($tiles as [$label, $value, $note, $tone])
        <div class="flex min-w-0 flex-col gap-1 rounded-xl border px-4 py-3.5 {{ $tint[$tone] }}">
            <span class="text-[12.5px] text-muted-foreground">{{ $label }}</span>
            <span class="text-xl font-semibold leading-7 tracking-tight">{{ $value }}</span>
            <span class="text-[12.5px] text-muted-foreground">{{ $note }}</span>
        </div>
    @endforeach
</div>

<div class="flex flex-col gap-4">
    <div class="flex flex-wrap items-start gap-4">
        <div class="flex min-w-0 flex-[999_1_560px] flex-col gap-4">
            <x-card title="Waiting on GMU" description="Oldest and most urgent first, from both parts of the portal" flush>
                @if($waiting->isNotEmpty())
                    <div class="overflow-x-auto">
                        <table class="data-table min-w-[720px]">
                            <thead><tr><th class="w-[40%]">Item</th><th class="w-[14%]">Part</th><th class="w-[28%]">What GMU does next</th><th class="w-[18%]">Due</th></tr></thead>
                            <tbody>
                                @foreach($waiting->take(10) as $row)
                                    <tr>
                                        <td>
                                            <div class="flex min-w-0 flex-col">
                                                <a href="{{ $row['url'] }}" class="font-medium text-foreground hover:text-primary">{{ $row['title'] }}</a>
                                                <span class="text-[12.5px] text-muted-foreground">{{ $row['meta'] }}</span>
                                            </div>
                                        </td>
                                        <td><x-part :part="$row['part']" /></td>
                                        <td>{{ $row['action'] }}</td>
                                        <td class="whitespace-nowrap">
                                            @if($row['when'])
                                                <x-badge tone="warn" dot>{{ $row['when'] }}</x-badge>
                                            @elseif($row['late'])
                                                <x-badge tone="danger" dot>Overdue{{ $row['date'] ? ' · ' . DonorLook::date($row['date']) : '' }}</x-badge>
                                            @else
                                                {{ $row['date'] ? DonorLook::date($row['date']) : '—' }}
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @if($waiting->count() > 10)
                        <x-slot:footer><span class="text-[13px] text-muted-foreground">{{ $waiting->count() - 10 }} more: see Submissions, Proposals and Reports in the side panel.</span></x-slot:footer>
                    @endif
                @else
                    <x-empty icon="check" title="Nothing waits on GMU">Screening, reviews, reports to check and closeouts appear here as they come in.</x-empty>
                @endif
            </x-card>
        </div>

        <div class="flex min-w-0 flex-[1_1_340px] flex-col gap-4">
            <x-card title="Calls closing soon" flush>
                @if($closing->isNotEmpty())
                    <ul>
                        @foreach($closing as $row)
                            <li class="flex items-center gap-3 border-b border-gray-100 px-4 py-2.5 last:border-b-0">
                                <div class="flex min-w-0 flex-1 flex-col">
                                    <a href="{{ $row['url'] }}" class="text-[13.5px] font-medium text-foreground hover:text-primary">{{ $row['title'] }}</a>
                                    <span class="text-[12.5px] text-muted-foreground">{{ $row['meta'] }}</span>
                                </div>
                                <div class="flex shrink-0 flex-col items-end gap-1">
                                    <x-part :part="$row['part']" />
                                    <span class="whitespace-nowrap text-[12.5px]">{{ DonorLook::date($row['date']) }}</span>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @else
                    <x-empty icon="megaphone" compact>Open calls appear here with their closing dates.</x-empty>
                @endif
            </x-card>

            <x-card title="Donor deliverables due" description="Next 60 days" flush>
                @if($deliverables->isNotEmpty())
                    <ul>
                        @foreach($deliverables as $row)
                            <li class="flex items-center gap-3 border-b border-gray-100 px-4 py-2.5 last:border-b-0">
                                <div class="flex min-w-0 flex-1 flex-col">
                                    @if($row['url'])
                                        <a href="{{ $row['url'] }}" class="text-[13.5px] font-medium text-foreground hover:text-primary">{{ $row['title'] }}{{ $row['ethics'] && $row['detail'] ? ', ' . $row['detail'] : '' }}</a>
                                    @else
                                        <span class="text-[13.5px] font-medium">{{ $row['title'] }}</span>
                                    @endif
                                    <span class="text-[12.5px] text-muted-foreground">{{ $row['meta'] }}</span>
                                </div>
                                @if($row['late'])
                                    <x-badge tone="danger" dot>Overdue · {{ DonorLook::date($row['date']) }}</x-badge>
                                @else
                                    <span class="whitespace-nowrap text-[12.5px]">{{ DonorLook::date($row['date']) }}</span>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @else
                    <x-empty icon="calendar" compact>Reports, deliverables and ethics renewals due in the next 60 days appear here.</x-empty>
                @endif
            </x-card>
        </div>
    </div>

    <x-card title="Awards at a glance" description="Budget spent against time used shows which awards are spending ahead or behind" flush>
        <x-slot:actions><x-button :href="route('awards.index')">All awards</x-button></x-slot:actions>
        @if($glance->isNotEmpty())
            <div class="overflow-x-auto">
                <table class="data-table min-w-[760px]">
                    <thead><tr><th class="w-[38%]">Award</th><th class="w-[22%]">Budget spent</th><th class="w-[14%]">Time used</th><th class="w-[12%]">Health</th><th class="w-[14%]">Next deliverable</th></tr></thead>
                    <tbody>
                        @foreach($glance as $row)
                            @php $award = $row['award']; [, $hLabel, $hTone] = $award->health; @endphp
                            <tr>
                                <td>
                                    <div class="flex min-w-0 flex-col">
                                        <a href="{{ route('awards.show', $award) }}" class="font-medium text-foreground hover:text-primary">{{ $award->title }}</a>
                                        <span class="text-[12.5px] text-muted-foreground">{{ collect([$award->reference(), $award->donor?->name, DonorLook::money($award->total_budget, $award->currency)])->filter()->implode(' · ') }}</span>
                                    </div>
                                </td>
                                <td>
                                    <div class="flex items-center gap-2">
                                        <x-meter :value="$row['spent']" :tone="DonorLook::meterTone($hTone)" class="flex-1" :label="'Budget spent on ' . $award->title" />
                                        <span class="font-mono text-xs text-gray-700">{{ $row['spent'] }}%</span>
                                    </div>
                                </td>
                                <td><span class="font-mono text-[12.5px]">{{ $row['time'] }}%</span></td>
                                <td><x-badge :tone="$hTone" dot>{{ $hLabel }}</x-badge></td>
                                <td class="whitespace-nowrap">{{ $row['next'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <x-empty icon="award" compact>Active awards appear here once GMU records a signed contract.</x-empty>
        @endif
    </x-card>
</div>
@endsection
