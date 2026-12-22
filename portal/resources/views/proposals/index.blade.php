@extends('layouts.app')

{{--
    Proposals to outside donors, from the owner's external grant pages design ("Proposals"
    and "Proposals: empty"). GMU sees the whole pipeline; staff see the proposals they lead
    or work on ("My proposals"). Each row: stage, amount requested, internal review progress.
--}}

@php
    use App\Support\DonorLook;
    $user = auth()->user();
    $whole = $user->isGmuStaff() || $user->hasRole('research_scientist');
    $title = $whole ? 'Proposals' : 'My proposals';
    $stage = request('stage');
    $here = fn ($key) => route('proposals.index', array_filter(['stage' => $key, 'search' => request('search'), 'funding_call_id' => request('funding_call_id')]));
    $tabs = [
        ''            => ['All', $counts['all'], null],
        'development' => ['In development', $counts['development'], 'bg-subtle'],
        'review'      => ['In review', $counts['review'], 'bg-review'],
        'clearance'   => ['In clearance', $counts['clearance'], 'bg-warn'],
        'donor'       => ['With donor', $counts['donor'], 'bg-primary'],
        'decided'     => ['Decided', $counts['decided'], 'bg-gray-700'],
    ];
    $searching = request('search') || $stage || $call;
@endphp

@section('title', $title)
@section('context', 'Donor funding · ' . $title)
@section('band', DonorLook::band($user))

@section('content')
@if(\App\Support\StaffNav::viewing())
    @include('proposals.staff-index')
@else
<x-page-header :title="$title"
    :description="$call ? 'For ' . $call->title : ($whole ? 'Proposals to outside donors' . ($counts['clearance'] ? ' · ' . $counts['clearance'] . ' waiting on clearance' : '') : 'Donor proposals you lead or work on')">
    <x-slot:actions>
        @can('create', App\Models\Proposal::class)
            @if($whole)
                <x-button variant="primary" :href="route('proposals.create', array_filter(['funding_call_id' => $call?->id]))" icon="plus">Register a proposal</x-button>
            @else
                <x-button :href="route('calls.index')">Browse funding calls</x-button>
            @endif
        @endcan
    </x-slot:actions>
</x-page-header>

<section class="overflow-hidden rounded-xl border border-border bg-card">
    <form method="GET" action="{{ route('proposals.index') }}" class="flex flex-wrap items-center gap-2 border-b border-border bg-muted px-3 py-2.5">
        <x-filter-tabs :items="collect($tabs)->mapWithKeys(fn ($tab, $key) => [$here($key ?: null) => $tab])->all()" :active="$here($stage ?: null)" label="Show" />
        @if($stage)<input type="hidden" name="stage" value="{{ $stage }}">@endif
        @if($call)<input type="hidden" name="funding_call_id" value="{{ $call->id }}">@endif
        <div class="flex-1"></div>
        @if($call)
            <a href="{{ route('proposals.index', array_filter(['stage' => $stage])) }}" class="inline-flex h-8 items-center gap-1 rounded-md px-2 text-[13px] text-gray-700 hover:text-foreground"><x-icon name="x" class="size-3.5" />All calls</a>
        @endif
        <label class="relative flex items-center">
            <span class="sr-only">Search</span>
            <x-icon name="search" class="pointer-events-none absolute left-2.5 size-3.5 text-muted-foreground" />
            <input type="search" name="search" value="{{ request('search') }}" placeholder="Title or PI" class="input input-sm w-60 max-w-full bg-card pl-8">
        </label>
    </form>

    @if($proposals->isEmpty())
        <x-empty icon="file-text" :title="$searching ? 'No proposals match' : 'No proposals yet'">
            @if($searching)
                Nothing matches these filters. <a href="{{ route('proposals.index') }}" class="text-primary hover:underline">Show all proposals</a>
            @elseif($whole)
                When a proposal is registered for a funding call it appears here, with its stage, the amount requested and its internal reviews.
            @else
                When GMU selects you for a proposal team, or you register a proposal for a funding call, it appears here with its stage and reviews.
            @endif
        </x-empty>
    @else
        <div class="overflow-x-auto">
            <table class="data-table min-w-[900px]">
                <thead><tr>
                    <th class="w-[34%]">Proposal</th>
                    <th class="w-[22%]">Call and donor</th>
                    <th class="w-[16%]">Stage</th>
                    <th class="w-[14%] text-right">Requested</th>
                    <th class="w-[14%]">Internal review</th>
                </tr></thead>
                <tbody>
                    @foreach($proposals as $proposal)
                        @php [$stLabel, $stTone] = DonorLook::proposalStage($proposal); $done = DonorLook::reviewsDone($proposal); @endphp
                        <tr>
                            <td>
                                <div class="flex min-w-0 flex-col">
                                    <a href="{{ route('proposals.show', $proposal) }}" class="font-medium text-foreground hover:text-primary">{{ $proposal->title }}</a>
                                    <span class="text-[12.5px] text-muted-foreground">{{ $proposal->reference() }} · {{ $proposal->leadPi?->name ?? 'No lead PI' }}</span>
                                </div>
                            </td>
                            <td>
                                <div class="flex min-w-0 flex-col">
                                    <span class="font-medium">{{ $proposal->fundingCall?->title ?? '—' }}</span>
                                    <span class="text-[12.5px] text-muted-foreground">{{ $proposal->fundingCall?->donor?->name }}</span>
                                </div>
                            </td>
                            <td><x-badge :tone="$stTone" dot>{{ $stLabel }}</x-badge></td>
                            <td class="num">{{ $proposal->requested_budget !== null ? DonorLook::money($proposal->requested_budget, $proposal->currency) : '—' }}</td>
                            <td>
                                <div class="flex items-center gap-2">
                                    <span class="flex gap-[3px]" role="img" aria-label="{{ $done }} of 3 reviews done">
                                        @for($i = 0; $i < 3; $i++)<span class="h-1.5 w-3.5 rounded-sm {{ $i < $done ? 'bg-review' : 'bg-gray-200' }}"></span>@endfor
                                    </span>
                                    <span class="text-[12.5px] text-gray-700">{{ $done }} of 3</span>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @if($proposals->hasPages())
            <div class="border-t border-border px-4 py-3">{{ $proposals->links() }}</div>
        @endif
    @endif
</section>
@endif
@endsection
