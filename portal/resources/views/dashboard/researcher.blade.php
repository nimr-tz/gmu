@extends('layouts.app')

{{--
    A staff member's home page with the donor funding part switched on, from the owner's
    external grant pages design ("My grants"): their seed grant applications and donor
    proposals side by side, the deliverables on awards they lead, their awards and the
    calls open to them. Each row says which part it belongs to. Before they hold an award,
    the award figures, deliverables and awards stay out of the way: their applications and
    the open calls come first, and each application says who acts next.
--}}

@php
    use App\Support\DonorLook;
    $tint = ['neutral' => 'border-border bg-muted', 'blue' => 'border-blue-100 bg-blue-50'];
@endphp

@section('title', 'My grants')
@section('context', 'Home · My grants')
@section('band', DonorLook::band($user))

@section('content')
<x-page-header title="My grants" :description="collect([$user->name, $centre])->filter()->implode(' · ')">
    <x-slot:actions>
        <x-button :href="route('calls.index')">Browse funding calls</x-button>
    </x-slot:actions>
</x-page-header>

@if($tiles)
<div class="mb-4 grid gap-3 grid-cols-[repeat(auto-fit,minmax(180px,1fr))]">
    @foreach($tiles as [$label, $value, $note, $tone])
        <div class="flex min-w-0 flex-col gap-1 rounded-xl border px-4 py-3.5 {{ $tint[$tone] }}">
            <span class="text-[12.5px] text-muted-foreground">{{ $label }}</span>
            <span class="text-xl font-semibold leading-7 tracking-tight">{{ $value }}</span>
            <span class="text-[12.5px] text-muted-foreground">{{ $note }}</span>
        </div>
    @endforeach
</div>
@endif

<div class="flex flex-wrap items-start gap-4">
    <div class="flex min-w-0 flex-[999_1_560px] flex-col gap-4">
        <x-card title="My applications and proposals" description="Seed grant applications and donor proposals you lead" flush>
            @if($applications->isNotEmpty())
                <div class="overflow-x-auto">
                    <table class="data-table min-w-[680px]">
                        <thead><tr><th class="w-[42%]">Application or proposal</th><th class="w-[14%]">Part</th><th class="w-[20%]">Where it is</th><th class="w-[24%]">Your next step</th></tr></thead>
                        <tbody>
                            @foreach($applications as $row)
                                <tr>
                                    <td>
                                        <div class="flex min-w-0 flex-col">
                                            <a href="{{ $row['url'] }}" class="font-medium text-foreground hover:text-primary">{{ $row['title'] }}</a>
                                            <span class="text-[12.5px] text-muted-foreground">{{ $row['meta'] }}</span>
                                        </div>
                                    </td>
                                    <td><x-part :part="$row['part']" /></td>
                                    <td>
                                        @if($row['application'])
                                            @include('seed.partials.status', ['application' => $row['application']])
                                        @else
                                            @php [$stage, $tone] = DonorLook::proposalStage($row['proposal']); @endphp
                                            <x-badge :tone="$tone" dot>{{ $stage }}</x-badge>
                                        @endif
                                    </td>
                                    <td>
                                        @if($row['next'])
                                            <a href="{{ $row['nextUrl'] }}" class="font-medium text-primary hover:underline">{{ $row['next'] }}</a>
                                        @elseif($row['waiting'])
                                            <span class="flex flex-col"><span class="font-medium">{{ $row['waiting'][0] }}</span><span class="text-[12.5px] text-muted-foreground">{{ $row['waiting'][1] }}</span></span>
                                        @else
                                            <span class="text-muted-foreground">Nothing due from you</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <x-empty icon="file-text" title="Nothing yet">
                    Seed grant applications and donor proposals you lead appear here. Open calls are listed on this page.
                </x-empty>
            @endif
        </x-card>

        @if($awards->isNotEmpty() || $deliverables->isNotEmpty())
        <x-card title="My deliverables" description="For the awards you lead or work on, nearest first" flush>
            @if($deliverables->isNotEmpty())
                <div class="overflow-x-auto">
                    <table class="data-table min-w-[520px]">
                        <thead><tr><th class="w-[52%]">Deliverable</th><th class="w-[20%]">Award</th><th class="w-[28%]">Due</th></tr></thead>
                        <tbody>
                            @foreach($deliverables as $row)
                                <tr>
                                    <td>
                                        <div class="flex min-w-0 flex-col">
                                            @if($row['url'])
                                                <a href="{{ $row['url'] }}" class="font-medium text-foreground hover:text-primary">{{ $row['title'] }}</a>
                                            @else
                                                <span class="font-medium">{{ $row['title'] }}</span>
                                            @endif
                                            @if($row['detail'])<span class="text-[12.5px] text-muted-foreground">{{ $row['detail'] }}</span>@endif
                                        </div>
                                    </td>
                                    <td class="whitespace-nowrap font-mono text-[12.5px]">{{ $row['award']->reference() }}</td>
                                    <td class="whitespace-nowrap">
                                        @if($row['late'])
                                            <x-badge tone="danger" dot>Overdue · {{ DonorLook::date($row['date']) }}</x-badge>
                                        @elseif($row['ethics'])
                                            <x-badge tone="warn" dot>Renew by {{ DonorLook::date($row['date']) }}</x-badge>
                                        @else
                                            {{ DonorLook::date($row['date']) }}
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <x-empty icon="calendar" compact>Reports, deliverables and ethics renewals for your awards appear here.</x-empty>
            @endif
        </x-card>
        @endif
    </div>

    <div class="flex min-w-0 flex-[1_1_340px] flex-col gap-4">
        @if($awards->isNotEmpty())
        <x-card :title="$awards->count() === 1 ? 'My active award' : 'My active awards'" flush>
            @forelse($awards as $award)
                @php [, $hLabel, $hTone] = $award->health; $burn = (int) round($award->burnRate()); $time = DonorLook::timeUsed($award); @endphp
                <div class="flex flex-col gap-3 border-b border-gray-100 p-4 last:border-b-0">
                    <div class="flex min-w-0 flex-col">
                        <a href="{{ route('awards.show', $award) }}" class="font-medium text-foreground hover:text-primary">{{ $award->title }}</a>
                        <span class="text-[12.5px] text-muted-foreground">{{ collect([$award->reference(), $award->donor?->name, DonorLook::period($award->start_date, $award->end_date)])->filter()->implode(' · ') }}</span>
                    </div>
                    <div class="grid grid-cols-3 gap-3">
                        <div class="flex min-w-0 flex-col gap-0.5"><span class="text-[12.5px] text-muted-foreground">Budget</span><span class="font-mono text-[13px]">{{ DonorLook::money($award->total_budget, $award->currency) }}</span></div>
                        <div class="flex min-w-0 flex-col gap-0.5"><span class="text-[12.5px] text-muted-foreground">Spent</span><span class="font-mono text-[13px]">{{ DonorLook::money($award->spent_total, $award->currency) }}</span></div>
                        <div class="flex min-w-0 flex-col items-start gap-0.5"><span class="text-[12.5px] text-muted-foreground">Health</span><x-badge :tone="$hTone" dot>{{ $hLabel }}</x-badge></div>
                    </div>
                    <div class="flex flex-col gap-1.5">
                        <div class="flex justify-between text-[12.5px] text-muted-foreground"><span>Budget spent</span><span>{{ $burn }}% of budget · {{ $time }}% of time</span></div>
                        <x-meter :value="$burn" :tone="DonorLook::meterTone($hTone)" :label="'Budget spent on ' . $award->title" />
                    </div>
                </div>
            @empty
                <x-empty icon="award" compact>Awards you lead or work on appear here once GMU records the signed contract.</x-empty>
            @endforelse
        </x-card>
        @endif

        <x-card title="Open calls" flush>
            <x-slot:actions><x-button variant="link" :href="route('calls.index')">All</x-button></x-slot:actions>
            @if($calls->isNotEmpty())
                <ul>
                    @foreach($calls as $row)
                        <li class="flex items-center gap-3 border-b border-gray-100 px-4 py-2.5 last:border-b-0">
                            <div class="flex min-w-0 flex-1 flex-col">
                                <a href="{{ $row['url'] }}" class="text-[13.5px] font-medium text-foreground hover:text-primary">{{ $row['title'] }}</a>
                                <span class="text-[12.5px] text-muted-foreground">{{ $row['meta'] }}</span>
                            </div>
                            <x-part :part="$row['part']" />
                        </li>
                    @endforeach
                </ul>
            @else
                <x-empty icon="megaphone" compact>Calls open to staff appear here.</x-empty>
            @endif
        </x-card>
    </div>
</div>
@endsection
