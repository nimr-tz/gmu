@extends('layouts.app')

{{--
    Compliance risk analysis, from the owner's external grant pages design ("Risk analysis"):
    the active awards on the right; pick one and its overall risk and flags show on the left.
--}}

@php
    use App\Support\DonorLook;
    $levels = ['high' => ['High', 'danger'], 'medium' => ['Medium', 'warn'], 'low' => ['Low', 'neutral']];
    $flags = collect($result['flags'] ?? []);
    $overall = $result['overall_risk'] ?? null;
    $tally = collect($levels)->map(fn ($level, $key) => $flags->where('level', $key)->count())
        ->filter()->map(fn ($count, $key) => $count . ' ' . strtolower($levels[$key][0]))->implode(', ');
@endphp

@section('title', $award ? 'Compliance risk: ' . $award->title : 'Compliance risk analysis')
@section('context', 'Insight · AI tools · Compliance risk')
@section('band', DonorLook::band(auth()->user()))

@section('content')
<x-page-header title="Compliance risk analysis" description="Pick an active award to see what could break donor rules" :back="route('ai.hub')" back-label="AI tools" />

@include('ai._notice')

<div class="flex flex-wrap items-start gap-4">
    <div class="flex min-w-0 flex-[999_1_560px] flex-col gap-4">
        @if($award)
            <x-card :title="$award->title" :description="collect([$award->reference(), $award->donor?->name, 'run ' . DonorLook::date(now(), true)])->filter()->implode(' · ')">
                <x-slot:actions>
                    <x-button :href="route('awards.show', $award)">Open award</x-button>
                    <x-button variant="primary" :href="route('ai.risk-analysis', $award)">Run again</x-button>
                </x-slot:actions>
                <div class="flex flex-col gap-3">
                    <div class="flex items-center gap-2.5">
                        <span class="text-[13px] text-muted-foreground">Overall risk</span>
                        @if($overall === 'none' || $flags->isEmpty())
                            <x-badge tone="ok" dot>Nothing flagged</x-badge>
                        @else
                            <x-badge :tone="$levels[$overall][1] ?? 'neutral'" dot>{{ $levels[$overall][0] ?? ucfirst($overall) }}</x-badge>
                        @endif
                    </div>
                    <p class="text-sm leading-[22px] text-gray-700">
                        @if(! empty($result['ai_narrative']))
                            {{ $result['ai_narrative'] }}
                        @elseif($flags->isEmpty())
                            Reports are current, ethics approval is in date, deliverables are on schedule and spending is within range.
                        @else
                            {{ $flags->count() }} {{ Str::plural('flag', $flags->count()) }} from the award’s records. Deal with the high ones first; each names the record it came from.
                        @endif
                    </p>
                </div>
            </x-card>

            @if($flags->isNotEmpty())
                <x-card title="Flags by severity" :description="$tally" flush>
                    <ul>
                        @foreach($flags as $flag)
                            @php [$label, $tone] = $levels[$flag['level']] ?? [ucfirst($flag['level']), 'neutral']; @endphp
                            <li class="flex gap-3 border-b border-gray-100 px-4 py-3 last:border-b-0">
                                <span class="w-[84px] shrink-0"><x-badge :tone="$tone" dot>{{ $label }}</x-badge></span>
                                <div class="flex min-w-0 flex-col gap-0.5">
                                    <span class="font-medium">{{ $flag['category'] }}</span>
                                    <span class="text-[13px] text-gray-700">{{ $flag['message'] }}</span>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </x-card>
            @endif
        @else
            <x-card>
                <x-empty icon="sparkles" title="Pick an active award">
                    Choose an award from the list to read its budget, reports and deadlines for anything that could break donor rules.
                </x-empty>
            </x-card>
        @endif
    </div>

    <div class="flex min-w-0 flex-[1_1_380px] flex-col gap-4">
        <x-card title="Active awards" flush>
            @if($awards->isNotEmpty())
                <div class="overflow-x-auto">
                    <table class="data-table min-w-[360px]">
                        <thead><tr><th class="w-[60%]">Active award</th><th class="w-[40%]">Ends</th></tr></thead>
                        <tbody>
                            @foreach($awards as $item)
                                <tr @class(['bg-blue-50' => $award?->is($item)])>
                                    <td>
                                        <div class="flex min-w-0 flex-col">
                                            <a href="{{ route('ai.risk-analysis', $item) }}" class="font-medium text-foreground hover:text-primary" @if($award?->is($item)) aria-current="true" @endif>{{ $item->title }}</a>
                                            <span class="text-[12.5px] text-muted-foreground"><span class="font-mono">{{ $item->reference() }}</span>{{ $item->donor ? ' · ' . ($item->donor->acronym ?: $item->donor->name) : '' }}</span>
                                        </div>
                                    </td>
                                    <td class="whitespace-nowrap">{{ DonorLook::date($item->end_date) }}</td>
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
</div>
@endsection
