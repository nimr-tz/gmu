@extends('layouts.app')

{{--
    The proposal library, from the owner's external grant pages design ("Proposal library" and
    its empty state): reusable, approved text for proposal writing.
--}}

@php
    use App\Support\DonorLook;
    $user = auth()->user();
    $category = request('category');
    $here = fn ($key) => route('library.index', array_filter(['category' => $key, 'search' => request('search')]));
    $tabs = ['' => ['All', array_sum($counts)]];
    foreach (DonorLook::LIBRARY_CATEGORIES as $key => $label) {
        if (($counts[$key] ?? 0) > 0 || $category === $key) {
            $tabs[$key] = [$label, $counts[$key] ?? 0];
        }
    }
    $searching = request('search') || $category || request('approved') !== null;
@endphp

@section('title', 'Proposal library')
@section('context', 'Resources · Proposal library')
@section('band', DonorLook::band($user))

@section('content')
@if(\App\Support\StaffNav::viewing())
    @include('library.staff-index')
@else
<x-page-header title="Proposal library" :description="'Reusable text for proposal writing' . (array_sum($counts) ? ' · copy a block, then adapt it to the call' : '')">
    @can('create', App\Models\LibraryItem::class)
        <x-slot:actions>
            <x-button variant="primary" :href="route('library.create')" icon="plus">Add a block</x-button>
        </x-slot:actions>
    @endcan
</x-page-header>

<section class="overflow-hidden rounded-xl border border-border bg-card">
    <form method="GET" action="{{ route('library.index') }}" class="flex flex-wrap items-center gap-2 border-b border-border bg-muted px-3 py-2.5">
        <x-filter-tabs :items="collect($tabs)->mapWithKeys(fn ($tab, $key) => [$here($key ?: null) => $tab])->all()" :active="$here($category ?: null)" label="Category" />
        @if($category)<input type="hidden" name="category" value="{{ $category }}">@endif
        <div class="flex-1"></div>
        <label class="relative flex items-center">
            <span class="sr-only">Search</span>
            <x-icon name="search" class="pointer-events-none absolute left-2.5 size-3.5 text-muted-foreground" />
            <input type="search" name="search" value="{{ request('search') }}" placeholder="Title or text" class="input input-sm w-60 max-w-full bg-card pl-8">
        </label>
    </form>

    @if($items->isEmpty())
        <x-empty icon="book" :title="$searching ? 'No blocks match' : 'No text blocks yet'">
            @if($searching)
                Nothing matches these filters. <a href="{{ route('library.index') }}" class="text-primary hover:underline">Show all blocks</a>
            @else
                GMU adds approved text here, such as the institutional profile and ethics process, so teams do not rewrite them for every proposal.
            @endif
        </x-empty>
    @else
        <div class="overflow-x-auto">
            <table class="data-table min-w-[860px]">
                <thead><tr>
                    <th class="w-[36%]">Block</th>
                    <th class="w-[12%]">Category</th>
                    <th class="w-[22%]">Relevant funders</th>
                    <th class="w-[16%]">Status</th>
                    <th class="w-[14%]">Updated</th>
                </tr></thead>
                <tbody>
                    @foreach($items as $item)
                        <tr>
                            <td>
                                <div class="flex min-w-0 flex-col">
                                    <a href="{{ route('library.show', $item) }}" class="font-medium text-foreground hover:text-primary">{{ $item->title }}</a>
                                    <span class="text-[12.5px] text-muted-foreground">Text block · {{ str_word_count(strip_tags($item->content)) }} words</span>
                                </div>
                            </td>
                            <td>{{ DonorLook::LIBRARY_CATEGORIES[$item->category] ?? Str::headline($item->category) }}</td>
                            <td class="text-gray-700">{{ DonorLook::funders($item->funder_relevance) }}</td>
                            <td>
                                @if($item->is_approved)
                                    <x-badge tone="ok" dot>Published</x-badge>
                                @else
                                    <x-badge tone="warn" dot>Awaiting approval</x-badge>
                                @endif
                            </td>
                            <td class="whitespace-nowrap">{{ DonorLook::date($item->updated_at) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @if($items->hasPages())
            <div class="border-t border-border px-4 py-3">{{ $items->links() }}</div>
        @endif
    @endif
</section>
@endif
@endsection
