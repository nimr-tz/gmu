@extends('layouts.app')

@section('title', 'Edit donor guidance')
@section('context', 'Resources · Donor policies · Edit')
@section('band', \App\Support\DonorLook::band(auth()->user()))

@section('content')
<x-page-header title="Edit donor guidance" :description="$donorPolicy->title . ' · v' . $donorPolicy->version" />

<form id="policy-form" method="POST" action="{{ route('donor-policies.update', $donorPolicy) }}" enctype="multipart/form-data" class="flex flex-col gap-4">
    @csrf @method('PUT')
    @include('donor-policies._form')
</form>

@can('delete', $donorPolicy)
    <x-card title="Remove this guidance" class="mt-4">
        <form method="POST" action="{{ route('donor-policies.destroy', $donorPolicy) }}" class="flex flex-wrap items-center gap-3"
              x-data x-on:submit="if (! confirm('Remove this guidance and its file?')) $event.preventDefault()">
            @csrf @method('DELETE')
            <p class="min-w-[260px] flex-1 text-[13.5px] text-gray-700">The file is deleted with it. To publish a newer version, upload it as new guidance instead, so the old one stays on record.</p>
            <x-button type="submit" variant="danger">Remove guidance</x-button>
        </form>
    </x-card>
@endcan

<div class="mt-4 flex flex-wrap justify-end gap-2">
    <x-button :href="route('donor-policies.index')">Cancel</x-button>
    <x-button type="submit" variant="primary" form="policy-form">Save guidance</x-button>
</div>
@endsection
