@extends('layouts.app')

@section('title', 'Add a donor')
@section('context', 'Resources · Donors · Add')
@section('band', \App\Support\DonorLook::band(auth()->user()))

@section('content')
<x-page-header title="Add a donor" description="Donors are shared by funding calls, awards and guidelines" />

<form method="POST" action="{{ route('donors.store') }}" class="flex flex-col gap-4">
    @csrf
    @include('donors._form')
    <div class="flex flex-wrap justify-end gap-2 pt-1">
        <x-button :href="route('donors.index')">Cancel</x-button>
        <x-button type="submit" variant="primary">Add donor</x-button>
    </div>
</form>
@endsection
