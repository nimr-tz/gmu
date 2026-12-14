@extends('layouts.app')

@section('title', 'Record a report')
@section('context', 'Donor funding · ' . (auth()->user()->isGmuStaff() ? 'Reports' : 'My reports') . ' · Record')
@section('band', \App\Support\DonorLook::band(auth()->user()))

@section('content')
<x-page-header title="Record a report" description="A report owed to a donor that is not already in the award’s reporting schedule" />

<form method="POST" action="{{ route('reports.store') }}" enctype="multipart/form-data" class="flex flex-col gap-4">
    @csrf
    @include('reports._form')
    <div class="flex flex-wrap justify-end gap-2 pt-1">
        <x-button :href="$selectedAward ? route('awards.show', $selectedAward) : route('reports.index')">Cancel</x-button>
        <x-button type="submit" variant="primary">Save report</x-button>
    </div>
</form>
@endsection
