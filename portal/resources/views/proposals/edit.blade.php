@extends('layouts.app')

@section('title', 'Edit proposal')
@section('context', 'Donor funding · Proposals · ' . $proposal->reference() . ' · Edit')
@section('band', \App\Support\DonorLook::band(auth()->user()))

@section('content')
<x-page-header title="Edit proposal" :description="$proposal->reference() . ' · ' . $proposal->title" />

<form id="proposal-form" method="POST" action="{{ route('proposals.update', $proposal) }}" class="flex flex-col gap-4">
    @csrf @method('PUT')
    @include('proposals._form')
</form>

@can('delete', $proposal)
    <x-card title="Remove this proposal" class="mt-4">
        <form method="POST" action="{{ route('proposals.destroy', $proposal) }}" class="flex flex-wrap items-center gap-3"
              x-data x-on:submit="if (! confirm('Remove this proposal? Its reviews and documents leave the portal with it.')) $event.preventDefault()">
            @csrf @method('DELETE')
            <p class="min-w-[260px] flex-1 text-[13.5px] text-gray-700">Use this only for a proposal registered by mistake. Its reviews and documents leave the portal with it.</p>
            <x-button type="submit" variant="danger">Remove proposal</x-button>
        </form>
    </x-card>
@endcan

<div class="mt-4 flex flex-wrap justify-end gap-2">
    <x-button :href="route('proposals.show', $proposal)">Cancel</x-button>
    <x-button type="submit" variant="primary" form="proposal-form">Save proposal</x-button>
</div>
@endsection
