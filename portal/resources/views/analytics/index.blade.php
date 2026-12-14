@extends('layouts.app')

{{--
    Portfolio analytics, from the owner's external grant pages design ("Analytics"):
    six key figures, then the pipeline, award health, funders, reporting on time,
    spend against time, awards per year and recent activity. Money is summed in the
    reporting currency at the rate each award was booked at.
--}}

@php
    use App\Support\DonorLook;
    $user = auth()->user();
    $money = fn ($amount) => DonorLook::money($amount, $base);
    $tiles = [
        ['Under management', $money($kpis['managed']), $kpis['managed_count'] . ' active ' . Str::plural('award', $kpis['managed_count']) . ' · at each award’s booked rate', true, true],
        ['Success rate', $kpis['success_rate'] === null ? '—' : $kpis['success_rate'] . '%', $kpis['decided'] ? $kpis['funded'] . ' of ' . $kpis['decided'] . ' decided ' . Str::plural('proposal', $kpis['decided']) . ' funded' : 'No donor decisions yet', false, false],
        ['Audit readiness', $kpis['readiness'] . ' of 100', 'average across awards', false, false],
        ['With partners', $money($kpis['partners']), 'disbursed to ' . $kpis['partners_count'] . ' ' . Str::plural('sub-award', $kpis['partners_count']), true, false],
        ['Overdue reports', (string) $kpis['overdue'], $kpis['overdue_refs'] ?? 'None late', false, false],
        ['Awaiting closeout', (string) $kpis['closeout'], $kpis['closeout_refs'] ?? 'None waiting', false, false],
    ];
    $grid = 'grid gap-4 grid-cols-[repeat(auto-fit,minmax(min(420px,100%),1fr))]';
    $reference = function ($log) {
        $subject = $log->subject;
        return match (true) {
            $subject && method_exists($subject, 'reference') => $subject->reference(),
            $subject && $subject->award_id && $subject->award => $subject->award->reference(),
            default => null,
        };
    };
@endphp

@section('title', 'Portfolio analytics')
@section('context', 'Insight · Analytics')
@section('band', DonorLook::band($user))

@section('content')
<x-page-header title="Portfolio analytics" :description="'Donor funding · ' . $span . ' · in ' . $base" />

<div class="mb-4 grid gap-3 grid-cols-[repeat(auto-fit,minmax(180px,1fr))]">
    @foreach($tiles as [$label, $value, $note, $mono, $tint])
        <div class="flex min-w-0 flex-col gap-1 rounded-xl border px-4 py-3.5 {{ $tint ? 'border-violet-100 bg-violet-50' : 'border-border bg-muted' }}">
            <span class="text-[12.5px] text-muted-foreground">{{ $label }}</span>
            <span class="{{ $mono ? 'font-mono text-lg' : 'text-xl' }} font-semibold leading-7 tracking-tight">{{ $value }}</span>
            <span class="text-[12.5px] text-muted-foreground">{{ $note }}</span>
        </div>
    @endforeach
</div>

<div class="flex flex-col gap-4">
    <div class="{{ $grid }}">
        <x-card title="Proposals by stage" description="All proposals registered, withdrawn ones aside">
            @if(array_sum($stages))
                <x-bar-rows :rows="$stages" bar="bg-violet-500" label="Proposals by stage" />
            @else
                <x-empty icon="file-text" compact>Proposals appear here once staff register them against a funding call.</x-empty>
            @endif
        </x-card>

        <x-card title="Awards by status" description="Active and ended awards">
            @if(array_sum($health))
                <x-bar-rows :rows="$health" bar="bg-primary" label="Awards by status" />
            @else
                <x-empty icon="award" compact>Awards appear here once GMU records the first signed contract.</x-empty>
            @endif
        </x-card>
    </div>

    <div class="{{ $grid }}">
        <x-card title="Funding by donor" :description="'Total award value, ' . $base . ' equivalent'">
            @if($donors)
                <x-bar-rows :rows="collect($donors)->mapWithKeys(fn ($row) => [$row['label'] => [$row['amount'], DonorLook::shortMoney($row['amount'], $base)]])->all()" bar="bg-primary" label="Funding by donor" />
            @else
                <x-empty icon="building" compact>Each donor’s total appears here once awards are recorded.</x-empty>
            @endif
        </x-card>

        <x-card title="Reports sent on time" description="Share of reports sent to the donor by their due date, %">
            @if(collect($onTime)->filter(fn ($value) => $value !== null)->isNotEmpty())
                <x-bar-columns :columns="$onTime" bar="bg-primary" :max="100" unit="%" label="Reports sent on time, by quarter" />
            @else
                <x-empty icon="send" compact>Nothing has fallen due in the last four quarters.</x-empty>
            @endif
        </x-card>
    </div>

    <div class="{{ $grid }}">
        <x-card title="Budget spent against time used" description="Awards spending ahead of time need a look" flush>
            @if($spend)
                <div class="overflow-x-auto">
                    <table class="data-table min-w-[560px]">
                        <thead>
                            <tr><th class="w-[44%]">Award</th><th class="w-[32%]">Budget spent</th><th class="w-[24%]">Time used</th></tr>
                        </thead>
                        <tbody>
                            @foreach($spend as $row)
                                @php [, , $tone] = $row['award']->health; @endphp
                                <tr>
                                    <td>
                                        <div class="flex min-w-0 flex-col">
                                            <a href="{{ route('awards.show', $row['award']) }}" class="font-medium text-foreground hover:text-primary">{{ $row['award']->title }}</a>
                                            <span class="font-mono text-[12.5px] text-muted-foreground">{{ $row['award']->reference() }}</span>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="flex items-center gap-2">
                                            <x-meter :value="$row['spent']" :tone="DonorLook::meterTone($tone)" class="flex-1" :label="'Budget spent on ' . $row['award']->title" />
                                            <span class="font-mono text-xs text-gray-700">{{ $row['spent'] }}%</span>
                                        </div>
                                    </td>
                                    <td><span class="font-mono text-[12.5px]">{{ $row['time'] }}%</span></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <x-empty icon="wallet" compact>Running awards appear here with their spend and the time they have used.</x-empty>
            @endif
        </x-card>

        <x-card title="Awards started per year">
            @if($perYear->isNotEmpty())
                <x-bar-columns :columns="$perYear->all()" bar="bg-sky-500" label="Awards started per year" />
            @else
                <x-empty icon="calendar" compact>Each year’s new awards appear here.</x-empty>
            @endif
        </x-card>
    </div>

    <x-card title="Recent activity">
        @if($activity->isNotEmpty())
            <ol class="flex flex-col">
                @foreach($activity as $log)
                    <li class="relative flex gap-3 pb-3.5 last:pb-0">
                        @unless($loop->last)<span class="absolute bottom-[-6px] left-1.5 top-[18px] w-0.5 bg-gray-100" aria-hidden="true"></span>@endunless
                        <span class="mt-[3px] size-3.5 shrink-0 rounded-full border-2 border-primary bg-primary" aria-hidden="true"></span>
                        <div class="flex min-w-0 flex-col">
                            <span class="text-[13.5px] font-medium">{{ $log->description }}</span>
                            <span class="text-[12.5px] text-muted-foreground">
                                {{ collect([$reference($log), $log->user?->name ?? 'System', DonorLook::date($log->created_at, true)])->filter()->implode(' · ') }}
                            </span>
                        </div>
                    </li>
                @endforeach
            </ol>
        @else
            <x-empty icon="history" compact>Changes to calls, proposals and awards appear here as people make them.</x-empty>
        @endif
    </x-card>
</div>
@endsection
