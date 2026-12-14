@extends('layouts.app')

{{--
    Donors, from the owner's external grant pages design ("Donors" and "Donors: empty"): the
    organisations that fund NIMR research, with their active awards and open calls.
--}}

@php
    use App\Support\DonorLook;
    $user = auth()->user();
    $group = request('group');
    $here = fn ($key) => route('donors.index', array_filter(['group' => $key, 'search' => request('search')]));
    $tabs = ['' => ['All', array_sum($counts)]];
    foreach (DonorLook::DONOR_GROUPS as $key => [$label, $types]) {
        $n = array_sum(array_intersect_key($counts, array_flip($types)));
        if ($n > 0 || in_array($key, ['foundation', 'government'], true) || $group === $key) {
            $tabs[$key] = [$label, $n];
        }
    }
    $searching = request('search') || $group || request('type');
    $active = \App\Models\Award::where('status', 'active')->count();
@endphp

@section('title', 'Donors')
@section('context', 'Resources · Donors')
@section('band', DonorLook::band($user))

@section('content')
<x-page-header title="Donors and funders" :description="array_sum($counts) ? array_sum($counts) . ' ' . Str::plural('donor', array_sum($counts)) . ' · ' . $active . ' active ' . Str::plural('award', $active) . ' between them' : 'Organisations that fund NIMR research'">
    @can('create', App\Models\Donor::class)
        <x-slot:actions>
            <x-button variant="primary" :href="route('donors.create')" icon="plus">Add a donor</x-button>
        </x-slot:actions>
    @endcan
</x-page-header>

<section class="overflow-hidden rounded-xl border border-border bg-card">
    <form method="GET" action="{{ route('donors.index') }}" class="flex flex-wrap items-center gap-2 border-b border-border bg-muted px-3 py-2.5">
        <x-filter-tabs :items="collect($tabs)->mapWithKeys(fn ($tab, $key) => [$here($key ?: null) => $tab])->all()" :active="$here($group ?: null)" label="Type" />
        @if($group)<input type="hidden" name="group" value="{{ $group }}">@endif
        <div class="flex-1"></div>
        <label class="relative flex items-center">
            <span class="sr-only">Search</span>
            <x-icon name="search" class="pointer-events-none absolute left-2.5 size-3.5 text-muted-foreground" />
            <input type="search" name="search" value="{{ request('search') }}" placeholder="Name, acronym or country" class="input input-sm w-60 max-w-full bg-card pl-8">
        </label>
    </form>

    @if($donors->isEmpty())
        <x-empty icon="building" :title="$searching ? 'No donors match' : 'No donors yet'">
            @if($searching)
                Nothing matches these filters. <a href="{{ route('donors.index') }}" class="text-primary hover:underline">Show all donors</a>
            @else
                Add a donor before you post its first funding call. Its calls, awards and guidelines then gather on the donor’s page.
            @endif
        </x-empty>
    @else
        <div class="overflow-x-auto">
            <table class="data-table min-w-[760px]">
                <thead><tr>
                    <th class="w-[40%]">Donor</th>
                    <th class="w-[18%]">Type</th>
                    <th class="w-[18%]">Country</th>
                    <th class="w-[12%] text-right">Active awards</th>
                    <th class="w-[12%] text-right">Open calls</th>
                </tr></thead>
                <tbody>
                    @foreach($donors as $donor)
                        <tr>
                            <td>
                                <div class="flex min-w-0 flex-col">
                                    <a href="{{ route('donors.show', $donor) }}" class="font-medium text-foreground hover:text-primary">{{ $donor->name }}</a>
                                    @if($donor->acronym)<span class="text-[12.5px] text-muted-foreground">{{ $donor->acronym }}</span>@endif
                                </div>
                            </td>
                            <td>{{ DonorLook::DONOR_TYPES[$donor->type] ?? Str::headline($donor->type) }}</td>
                            <td>{{ $donor->country ?: '—' }}</td>
                            <td class="num">{{ $donor->active_awards_count }}</td>
                            <td class="num">{{ $donor->open_calls_count }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @if($donors->hasPages())
            <div class="border-t border-border px-4 py-3">{{ $donors->links() }}</div>
        @endif
    @endif
</section>
@endsection
