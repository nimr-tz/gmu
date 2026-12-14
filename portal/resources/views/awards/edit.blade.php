@extends('layouts.app')

@section('title', 'Edit award')
@section('context', 'Donor funding · Awards · ' . $award->reference() . ' · Edit')
@section('band', \App\Support\DonorLook::band(auth()->user()))

@section('content')
<x-page-header title="Edit award" :description="$award->reference() . ' · ' . $award->title" />

<form id="award-form" method="POST" action="{{ route('awards.update', $award) }}" enctype="multipart/form-data" class="flex flex-col gap-4">
    @csrf @method('PUT')
    @include('awards._form')
</form>

@can('delete', $award)
    <x-card title="Remove this award" class="mt-4">
        <form method="POST" action="{{ route('awards.destroy', $award) }}" class="flex flex-wrap items-center gap-3"
              x-data x-on:submit="if (! confirm('Remove this award? Use this only for an award recorded by mistake.')) $event.preventDefault()">
            @csrf @method('DELETE')
            <p class="min-w-[260px] flex-1 text-[13.5px] text-gray-700">Only for an award recorded by mistake. A finished award is closed out instead, so its record is kept for audit.</p>
            <x-button type="submit" variant="danger">Remove award</x-button>
        </form>
    </x-card>
@endcan

<div class="mt-4 flex flex-wrap justify-end gap-2">
    <x-button :href="route('awards.show', $award)">Cancel</x-button>
    <x-button type="submit" variant="primary" form="award-form">Save award</x-button>
</div>
@endsection
