@extends('layouts.app')

@section('title', 'Record an award')
@section('context', 'Donor funding · Awards · Record')
@section('band', \App\Support\DonorLook::band(auth()->user()))

@section('content')
<x-page-header title="Record an award" description="From a funded proposal · the award page, reporting schedule and reminders are created from this" />

<form method="POST" action="{{ route('awards.store') }}" enctype="multipart/form-data" class="flex flex-col gap-4">
    @csrf
    @include('awards._form')
    <div class="flex flex-wrap justify-end gap-2 pt-1">
        <x-button :href="route('awards.index')">Cancel</x-button>
        <x-button type="submit" variant="primary">Record award</x-button>
    </div>
</form>
@endsection
