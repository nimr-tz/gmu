@extends('layouts.app')

@section('title', 'Edit document')
@section('context', 'Resources · Documents · Edit')
@section('band', \App\Support\DonorLook::band(auth()->user()))

@section('content')
<x-page-header title="Edit document" :description="$document->title . ' · v' . $document->version" />

<form id="document-form" method="POST" action="{{ route('documents.update', $document) }}" class="flex flex-col gap-4">
    @csrf @method('PUT')
    @include('documents._form')
</form>

@can('delete', $document)
    <x-card title="Remove this document" class="mt-4">
        <form method="POST" action="{{ route('documents.destroy', $document) }}" class="flex flex-wrap items-center gap-3"
              x-data x-on:submit="if (! confirm('Remove this document and its file? This cannot be undone.')) $event.preventDefault()">
            @csrf @method('DELETE')
            <p class="min-w-[260px] flex-1 text-[13.5px] text-gray-700">The file is deleted with it. Records under a retention period should be kept until {{ \App\Support\DonorLook::date($document->retain_until) }}.</p>
            <x-button type="submit" variant="danger">Remove document</x-button>
        </form>
    </x-card>
@endcan

<div class="mt-4 flex flex-wrap justify-end gap-2">
    <x-button :href="route('documents.index')">Cancel</x-button>
    <x-button type="submit" variant="primary" form="document-form">Save document</x-button>
</div>
@endsection
