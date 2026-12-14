@extends('layouts.app')

{{--
    A donor, from the owner's external grant pages design ("Donor"): its funding calls, its
    awards with their health, and its guidelines and templates, with the donor's details aside.
--}}

@php
    use App\Support\DonorLook;
    $user = auth()->user();
    $type = DonorLook::DONOR_TYPES[$donor->type] ?? Str::headline($donor->type);
    $summary = collect([
        $type,
        $donor->country,
        $donor->active_awards_count . ' active ' . Str::plural('award', $donor->active_awards_count),
        $donor->open_calls_count . ' open ' . Str::plural('call', $donor->open_calls_count),
    ])->filter()->implode(' · ');
@endphp

@section('title', $donor->name)
@section('context', 'Resources · Donors · ' . ($donor->acronym ?: $donor->name))
@section('band', DonorLook::band($user))

@section('content')
<x-page-header :title="$donor->name" :description="$summary">
    <x-slot:actions>
        @can('update', $donor)<x-button :href="route('donors.edit', $donor)" icon="pencil">Edit donor</x-button>@endcan
        @can('create', App\Models\FundingCall::class)<x-button variant="primary" :href="route('calls.create', ['donor_id' => $donor->id])" icon="plus">Post a funding call</x-button>@endcan
    </x-slot:actions>
</x-page-header>

<div class="flex flex-wrap items-start gap-4">
    <div class="flex min-w-0 flex-[999_1_560px] flex-col gap-4">
        <x-card title="Funding calls" flush>
            @if($donor->fundingCalls->isEmpty())
                <x-empty icon="file-text" title="No calls yet">Calls from this donor appear here once GMU posts them.</x-empty>
            @else
                <div class="overflow-x-auto">
                    <table class="data-table min-w-[560px]">
                        <thead><tr><th class="w-[56%]">Funding call</th><th>Deadline</th><th>Status</th></tr></thead>
                        <tbody>
                            @foreach($donor->fundingCalls as $call)
                                @php [$cLabel, $cTone] = DonorLook::callStatus($call); @endphp
                                <tr>
                                    <td>
                                        <div class="flex min-w-0 flex-col">
                                            <a href="{{ route('calls.show', $call) }}" class="font-medium text-foreground hover:text-primary">{{ $call->title }}</a>
                                            <span class="font-mono text-xs text-muted-foreground">{{ $call->reference() }}</span>
                                        </div>
                                    </td>
                                    <td class="whitespace-nowrap">{{ DonorLook::date($call->deadline) }}</td>
                                    <td><x-badge :tone="$cTone" dot>{{ $cLabel }}</x-badge></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-card>

        <x-card title="Awards" flush>
            @if($donor->awards->isEmpty())
                <x-empty icon="award" title="No awards yet">When this donor funds a proposal, its award appears here.</x-empty>
            @else
                <div class="overflow-x-auto">
                    <table class="data-table min-w-[560px]">
                        <thead><tr><th class="w-[56%]">Award</th><th class="text-right">Budget</th><th>Health</th></tr></thead>
                        <tbody>
                            @foreach($donor->awards as $award)
                                @php [, $hLabel, $hTone] = DonorLook::awardHealth($award); @endphp
                                <tr>
                                    <td>
                                        <div class="flex min-w-0 flex-col">
                                            @can('view', $award)
                                                <a href="{{ route('awards.show', $award) }}" class="font-medium text-foreground hover:text-primary">{{ $award->title }}</a>
                                            @else
                                                <span class="font-medium">{{ $award->title }}</span>
                                            @endcan
                                            <span class="text-[12.5px] text-muted-foreground"><span class="font-mono">{{ $award->reference() }}</span> · ends {{ DonorLook::date($award->end_date) }}</span>
                                        </div>
                                    </td>
                                    <td class="num">{{ DonorLook::money($award->total_budget, $award->currency) }}</td>
                                    <td><x-badge :tone="$hTone" dot>{{ $hLabel }}</x-badge></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-card>

        <x-card title="Guidelines and templates" flush>
            @can('create', App\Models\DonorPolicy::class)
                <x-slot:actions><x-button variant="ghost" icon="upload" :href="route('donor-policies.create', ['donor_id' => $donor->id])">Upload guidance</x-button></x-slot:actions>
            @endcan
            @if($donor->policies->isEmpty())
                <x-empty icon="book" title="No guidance yet">The donor’s policies, grant conditions and templates appear here once GMU uploads them.</x-empty>
            @else
                <div class="overflow-x-auto">
                    <table class="data-table min-w-[560px]">
                        <thead><tr><th class="w-[56%]">Guideline or template</th><th>Type</th><th>Effective from</th></tr></thead>
                        <tbody>
                            @foreach($donor->policies as $policy)
                                <tr>
                                    <td>
                                        <div class="flex min-w-0 flex-col">
                                            <a href="{{ route('donor-policies.show', $policy) }}" class="font-medium text-foreground hover:text-primary">{{ $policy->title }}</a>
                                            <span class="text-[12.5px] text-muted-foreground">v{{ $policy->version }} · {{ DonorLook::fileKind($policy->file_name) }}</span>
                                        </div>
                                    </td>
                                    <td>{{ DonorLook::POLICY_TYPES[$policy->policy_type] ?? Str::headline($policy->policy_type) }}</td>
                                    <td class="whitespace-nowrap">{{ DonorLook::date($policy->effective_date) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-card>
    </div>

    <div class="flex min-w-0 flex-[1_1_300px] flex-col gap-4">
        <x-card title="Details">
            <dl class="flex flex-col gap-3">
                @foreach(['Acronym' => $donor->acronym, 'Type' => $type, 'Country' => $donor->country] as $label => $value)
                    <div class="flex items-baseline justify-between gap-3">
                        <dt class="text-[13px] text-muted-foreground">{{ $label }}</dt>
                        <dd class="text-right text-[13.5px] font-medium">{{ $value ?: '—' }}</dd>
                    </div>
                @endforeach
                <div class="flex items-baseline justify-between gap-3">
                    <dt class="text-[13px] text-muted-foreground">Website</dt>
                    <dd class="min-w-0 truncate text-right text-[13.5px] font-medium">
                        @if($donor->website)<a href="{{ $donor->website }}" class="text-primary hover:underline" rel="noopener" target="_blank">{{ preg_replace('#^https?://(www\.)?#', '', rtrim($donor->website, '/')) }}</a>@else — @endif
                    </dd>
                </div>
                <div class="flex items-baseline justify-between gap-3">
                    <dt class="text-[13px] text-muted-foreground">Grants contact</dt>
                    <dd class="min-w-0 truncate text-right text-[13.5px] font-medium">
                        @if($donor->contact_email)<a href="mailto:{{ $donor->contact_email }}" class="text-primary hover:underline">{{ $donor->contact_email }}</a>@else — @endif
                    </dd>
                </div>
                @if($donor->notes)
                    <div class="flex flex-col gap-1 border-t border-border pt-3">
                        <dt class="text-[13px] text-muted-foreground">Notes</dt>
                        <dd class="whitespace-pre-line text-[13.5px] leading-5">{{ $donor->notes }}</dd>
                    </div>
                @endif
            </dl>
        </x-card>
    </div>
</div>
@endsection
