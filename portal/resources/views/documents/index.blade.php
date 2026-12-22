@extends('layouts.app')

{{--
    The document repository, from the owner's external grant pages design ("Documents" and
    "Documents: empty"): contracts, approvals, reports and policies for donor-funded work,
    with their version, who may see them and how long they are kept.
--}}

@php
    use App\Support\DonorLook;
    $user = auth()->user();
    $category = request('category');
    $here = fn ($key) => route('documents.index', array_filter(['category' => $key, 'search' => request('search')]));
    $tabs = ['' => ['All', array_sum($counts)]];
    foreach (DonorLook::DOCUMENT_CATEGORIES as $key => $label) {
        if (($counts[$key] ?? 0) > 0 || $category === $key) {
            $tabs[$key] = [$label, $counts[$key] ?? 0];
        }
    }
    $searching = request('search') || $category;
    $gmu = $user->hasAnyRole(['coordinator', 'planning_officer']);
@endphp

@section('title', 'Document repository')
@section('context', 'Resources · Documents')
@section('band', DonorLook::band($user))

@section('content')
@if(\App\Support\StaffNav::viewing())
    @include('documents.staff-index')
@else
<x-page-header title="Document repository" :description="$gmu ? 'Contracts, approvals and reports for donor-funded work · each kept for its retention period' : 'Contracts, approvals and reports you are allowed to see'">
    @can('create', App\Models\Document::class)
        <x-slot:actions>
            <x-button variant="primary" :href="route('documents.create')" icon="upload">Upload a document</x-button>
        </x-slot:actions>
    @endcan
</x-page-header>

<section class="overflow-hidden rounded-xl border border-border bg-card">
    <form method="GET" action="{{ route('documents.index') }}" class="flex flex-wrap items-center gap-2 border-b border-border bg-muted px-3 py-2.5">
        <x-filter-tabs :items="collect($tabs)->mapWithKeys(fn ($tab, $key) => [$here($key ?: null) => $tab])->all()" :active="$here($category ?: null)" label="Category" />
        @if($category)<input type="hidden" name="category" value="{{ $category }}">@endif
        <div class="flex-1"></div>
        <label class="relative flex items-center">
            <span class="sr-only">Search</span>
            <x-icon name="search" class="pointer-events-none absolute left-2.5 size-3.5 text-muted-foreground" />
            <input type="search" name="search" value="{{ request('search') }}" placeholder="Title or file name" class="input input-sm w-60 max-w-full bg-card pl-8">
        </label>
    </form>

    @if($documents->isEmpty())
        <x-empty icon="folder" :title="$searching ? 'No documents match' : 'No documents to show'">
            @if($searching)
                Nothing matches these filters. <a href="{{ route('documents.index') }}" class="text-primary hover:underline">Show all documents</a>
            @elseif($gmu)
                Upload contracts, approvals and reports here. Each is kept for its retention period and seen only by the people you choose.
            @else
                Documents GMU shares with all staff, and the ones you upload, appear here. Ask GMU if you expect a document that is not listed.
            @endif
        </x-empty>
    @else
        <div class="overflow-x-auto">
            <table class="data-table min-w-[920px]">
                <thead><tr>
                    <th class="w-[34%]">Document</th>
                    <th class="w-[12%]">Category</th>
                    <th class="w-[8%]">Version</th>
                    <th class="w-[12%]">Uploaded</th>
                    <th class="w-[16%]">Who may see it</th>
                    <th class="w-[13%]">Retain until</th>
                    <th class="w-10"><span class="sr-only">Edit</span></th>
                </tr></thead>
                <tbody>
                    @foreach($documents as $doc)
                        <tr>
                            <td>
                                <div class="flex min-w-0 flex-col">
                                    <a href="{{ route('documents.show', $doc) }}" class="font-medium text-foreground hover:text-primary">{{ $doc->title }}</a>
                                    <span class="text-[12.5px] text-muted-foreground">{{ DonorLook::fileKind($doc->file_name, $doc->file_size) }}</span>
                                </div>
                            </td>
                            <td>{{ DonorLook::DOCUMENT_CATEGORIES[$doc->category] ?? Str::headline($doc->category) }}</td>
                            <td class="font-mono text-xs">v{{ $doc->version }}</td>
                            <td class="whitespace-nowrap">{{ DonorLook::date($doc->created_at) }}</td>
                            <td>{{ $doc->is_public ? 'All staff' : 'GMU and the uploader' }}</td>
                            <td class="whitespace-nowrap">
                                @if($doc->isDueForReview())
                                    <x-badge tone="warn" dot>Review now</x-badge>
                                @else
                                    {{ $doc->retain_until ? DonorLook::date($doc->retain_until) : '—' }}
                                @endif
                            </td>
                            <td class="text-right">
                                @can('update', $doc)
                                    <x-button variant="ghost" size="icon-sm" icon="pencil" :href="route('documents.edit', $doc)" :aria-label="'Edit ' . $doc->title" />
                                @endcan
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @if($documents->hasPages())
            <div class="border-t border-border px-4 py-3">{{ $documents->links() }}</div>
        @endif
    @endif
</section>
@endif
@endsection
