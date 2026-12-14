@extends('layouts.app')

@section('title', 'Edit library block')
@section('context', 'Resources · Proposal library · Edit')
@section('band', \App\Support\DonorLook::band(auth()->user()))

@section('content')
<x-page-header title="Edit library block" :description="auth()->user()->hasRole('coordinator') ? $library->title : $library->title . ' · GMU checks it again before other teams see your changes'" />

<form id="library-form" method="POST" action="{{ route('library.update', $library) }}" class="flex flex-col gap-4">
    @csrf @method('PUT')
    @include('library._form')
</form>

@can('delete', $library)
    <x-card title="Remove this block" class="mt-4">
        <form method="POST" action="{{ route('library.destroy', $library) }}" class="flex flex-wrap items-center gap-3"
              x-data x-on:submit="if (! confirm('Remove this block from the library?')) $event.preventDefault()">
            @csrf @method('DELETE')
            <p class="min-w-[260px] flex-1 text-[13.5px] text-gray-700">Proposals that already use the text keep their copy.</p>
            <x-button type="submit" variant="danger">Remove block</x-button>
        </form>
    </x-card>
@endcan

<div class="mt-4 flex flex-wrap justify-end gap-2">
    <x-button :href="route('library.show', $library)">Cancel</x-button>
    <x-button type="submit" variant="primary" form="library-form">Save block</x-button>
</div>
@endsection
