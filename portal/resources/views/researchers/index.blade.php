@extends('layouts.app')

{{--
    Researcher profiles, from the owner's external grant pages design ("Researcher profiles"
    and its empty state): staff expertise and grant history, for GMU to build proposal teams.
--}}

@php
    use App\Support\DonorLook;
    $user = auth()->user();
    $led = request('led');
    $here = fn ($key) => route('researchers.index', array_filter(['led' => $key, 'search' => request('search'), 'centre' => request('centre')]));
    $tabs = ['' => ['All', $counts['all']], 'yes' => ['Led a grant', $counts['led']], 'no' => ['No grant yet', $counts['none']]];
    $searching = request('search') || request('centre') || $led;
    $withProfile = $counts['all'];
@endphp

@section('title', 'Researcher profiles')
@section('context', 'Resources · Researcher profiles')
@section('band', DonorLook::band($user))

@section('content')
<x-page-header title="Researcher profiles" :description="$withProfile ? $withProfile . ' ' . Str::plural('researcher', $withProfile) . ' · used when GMU builds proposal teams' : 'Staff expertise, publications and grant history'" />

<section class="overflow-hidden rounded-xl border border-border bg-card">
    <form method="GET" action="{{ route('researchers.index') }}" class="flex flex-wrap items-center gap-2 border-b border-border bg-muted px-3 py-2.5">
        <x-filter-tabs :items="collect($tabs)->mapWithKeys(fn ($tab, $key) => [$here($key ?: null) => $tab])->all()" :active="$here($led ?: null)" />
        @if($led)<input type="hidden" name="led" value="{{ $led }}">@endif
        <div class="flex-1"></div>
        <label class="relative flex items-center">
            <span class="sr-only">Search</span>
            <x-icon name="search" class="pointer-events-none absolute left-2.5 size-3.5 text-muted-foreground" />
            <input type="search" name="search" value="{{ request('search') }}" placeholder="Name or expertise" class="input input-sm w-60 max-w-full bg-card pl-8">
        </label>
        <label class="flex items-center">
            <span class="sr-only">Centre</span>
            <select name="centre" class="select select-sm bg-card" x-data x-on:change="$el.form.submit()">
                <option value="">All centres</option>
                @foreach(config('gmu.centres') as $centre)
                    <option value="{{ $centre }}" @selected(request('centre') === $centre)>{{ $centre }}</option>
                @endforeach
            </select>
        </label>
    </form>

    @if($researchers->isEmpty())
        <x-empty icon="users" :title="$searching ? 'No researchers match' : 'No profiles yet'">
            @if($searching)
                Nothing matches these filters. <a href="{{ route('researchers.index') }}" class="text-primary hover:underline">Show everyone</a>
            @else
                Researchers create their profile from their account page. Profiles appear here once saved, so GMU can find the right people for a call.
            @endif
        </x-empty>
    @else
        <div class="overflow-x-auto">
            <table class="data-table min-w-[900px]">
                <thead><tr>
                    <th class="w-[26%]">Researcher</th>
                    <th class="w-[20%]">Position</th>
                    <th class="w-[17%]">Centre</th>
                    <th class="w-[27%]">Expertise</th>
                    <th class="w-[10%] text-right">Grants led</th>
                </tr></thead>
                <tbody>
                    @foreach($researchers as $person)
                        @php $profile = $person->researcherProfile; @endphp
                        <tr>
                            <td>
                                <div class="flex min-w-0 flex-col">
                                    <a href="{{ route('researchers.show', $person) }}" class="font-medium text-foreground hover:text-primary">{{ $person->name }}</a>
                                    <span class="text-[12.5px] text-muted-foreground">
                                        @if(! $profile) No profile yet
                                        @elseif($profile->updated_at?->isCurrentYear()) Profile updated this year
                                        @else Profile updated {{ $profile->updated_at?->format('M Y') }}
                                        @endif
                                    </span>
                                </div>
                            </td>
                            <td>{{ $profile?->position ?: ($person->designation ?: '—') }}</td>
                            <td>{{ $profile?->research_center ?: ($person->research_center ?: '—') }}</td>
                            <td class="text-gray-700">{{ $profile?->expertise_areas ? Str::limit(implode(', ', $profile->expertise_areas), 60) : '—' }}</td>
                            <td class="num">{{ $person->grants_led_count }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @if($researchers->hasPages())
            <div class="border-t border-border px-4 py-3">{{ $researchers->links() }}</div>
        @endif
    @endif
</section>
@endsection
