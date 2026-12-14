@extends('layouts.app')

@section('title', 'Edit donor')
@section('context', 'Resources · Donors · ' . ($donor->acronym ?: $donor->name) . ' · Edit')
@section('band', \App\Support\DonorLook::band(auth()->user()))

@section('content')
<x-page-header title="Edit donor" :description="$donor->name" />

<form id="donor-form" method="POST" action="{{ route('donors.update', $donor) }}" class="flex flex-col gap-4">
    @csrf @method('PUT')
    @include('donors._form')
</form>

@can('delete', $donor)
    <x-card title="Remove this donor" class="mt-4">
        <form method="POST" action="{{ route('donors.destroy', $donor) }}" class="flex flex-wrap items-center gap-3"
              x-data x-on:submit="if (! confirm('Remove this donor?')) $event.preventDefault()">
            @csrf @method('DELETE')
            <p class="min-w-[260px] flex-1 text-[13.5px] text-gray-700">Only a donor with no funding calls and no awards can be removed.</p>
            <x-button type="submit" variant="danger">Remove donor</x-button>
        </form>
    </x-card>
@endcan

<div class="mt-4 flex flex-wrap justify-end gap-2">
    <x-button :href="route('donors.show', $donor)">Cancel</x-button>
    <x-button type="submit" variant="primary" form="donor-form">Save donor</x-button>
</div>
@endsection
