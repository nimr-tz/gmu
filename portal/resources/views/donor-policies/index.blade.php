@extends('layouts.app')

{{--
    Donor policies and guidelines, from the owner's external grant pages design ("Donor
    policies" and its empty state): the current rules and templates for each donor.
--}}

@php
    use App\Support\DonorLook;
    $user = auth()->user();
    $group = request('group');
    $here = fn ($key) => route('donor-policies.index', array_filter(['group' => $key, 'search' => request('search'), 'donor_id' => request('donor_id')]));
    $tabs = ['' => ['All', array_sum($counts)]];
    foreach (DonorLook::POLICY_GROUPS as $key => [$label, $types]) {
        $n = array_sum(array_intersect_key($counts, array_flip($types)));
        if ($n > 0 || $key !== 'other' || $group === $key) {
            $tabs[$key] = [$label, $n];
        }
    }
    $searching = request('search') || $group || request('donor_id') || request('policy_type');
@endphp

@section('title', 'Donor policies')
@section('context', 'Resources · Donor policies')
@section('band', DonorLook::band($user))

@section('content')
@if(\App\Support\StaffNav::viewing())
    @include('donor-policies.staff-index')
@else
<x-page-header title="Donor policies and guidelines" :description="'The current rules and templates for each donor' . (array_sum($counts) ? ' · read these before you write a proposal' : '')">
    @can('create', App\Models\DonorPolicy::class)
        <x-slot:actions>
            <x-button variant="primary" :href="route('donor-policies.create')" icon="upload">Upload guidance</x-button>
        </x-slot:actions>
    @endcan
</x-page-header>

<section class="overflow-hidden rounded-xl border border-border bg-card">
    <form method="GET" action="{{ route('donor-policies.index') }}" class="flex flex-wrap items-center gap-2 border-b border-border bg-muted px-3 py-2.5">
        <x-filter-tabs :items="collect($tabs)->mapWithKeys(fn ($tab, $key) => [$here($key ?: null) => $tab])->all()" :active="$here($group ?: null)" label="Type" />
        @if($group)<input type="hidden" name="group" value="{{ $group }}">@endif
        <div class="flex-1"></div>
        <label class="relative flex items-center">
            <span class="sr-only">Search</span>
            <x-icon name="search" class="pointer-events-none absolute left-2.5 size-3.5 text-muted-foreground" />
            <input type="search" name="search" value="{{ request('search') }}" placeholder="Title" class="input input-sm w-60 max-w-full bg-card pl-8">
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

    @if($policies->isEmpty())
        <x-empty icon="book" :title="$searching ? 'No guidance matches' : 'No guidance yet'">
            @if($searching)
                Nothing matches these filters. <a href="{{ route('donor-policies.index') }}" class="text-primary hover:underline">Show all guidance</a>
            @else
                GMU uploads each donor’s policies, grant conditions and templates here. They appear as soon as GMU adds the first one.
            @endif
        </x-empty>
    @else
        <div class="overflow-x-auto">
            <table class="data-table min-w-[820px]">
                <thead><tr>
                    <th class="w-[36%]">Title</th>
                    <th class="w-[20%]">Donor</th>
                    <th class="w-[16%]">Type</th>
                    <th class="w-[10%]">Version</th>
                    <th class="w-[14%]">Effective from</th>
                    <th class="w-10"><span class="sr-only">Edit</span></th>
                </tr></thead>
                <tbody>
                    @foreach($policies as $policy)
                        <tr>
                            <td>
                                <div class="flex min-w-0 flex-col">
                                    <a href="{{ route('donor-policies.show', $policy) }}" class="font-medium text-foreground hover:text-primary">{{ $policy->title }}</a>
                                    <span class="text-[12.5px] text-muted-foreground">{{ DonorLook::fileKind($policy->file_name) }}</span>
                                </div>
                            </td>
                            <td>@if($policy->donor)<a href="{{ route('donors.show', $policy->donor) }}" class="hover:text-primary">{{ $policy->donor->acronym ?: $policy->donor->name }}</a>@else — @endif</td>
                            <td>{{ DonorLook::POLICY_TYPES[$policy->policy_type] ?? Str::headline($policy->policy_type) }}</td>
                            <td class="font-mono text-xs">v{{ $policy->version }}</td>
                            <td class="whitespace-nowrap">{{ DonorLook::date($policy->effective_date) }}</td>
                            <td class="text-right">
                                @can('update', $policy)
                                    <x-button variant="ghost" size="icon-sm" icon="pencil" :href="route('donor-policies.edit', $policy)" :aria-label="'Edit ' . $policy->title" />
                                @endcan
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @if($policies->hasPages())
            <div class="border-t border-border px-4 py-3">{{ $policies->links() }}</div>
        @endif
    @endif
</section>
@endif
@endsection
