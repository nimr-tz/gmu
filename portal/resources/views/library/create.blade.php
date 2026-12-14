@extends('layouts.app')

@section('title', 'Add a library block')
@section('context', 'Resources · Proposal library · Add')
@section('band', \App\Support\DonorLook::band(auth()->user()))

@section('content')
<x-page-header title="Add a library block" :description="auth()->user()->hasRole('coordinator') ? 'Published for all staff as soon as you save' : 'GMU checks new blocks before other teams can see them'" />

<form method="POST" action="{{ route('library.store') }}" class="flex flex-col gap-4">
    @csrf
    @include('library._form')
    <div class="flex flex-wrap justify-end gap-2 pt-1">
        <x-button :href="route('library.index')">Cancel</x-button>
        <x-button type="submit" variant="primary">Add block</x-button>
    </div>
</form>
@endsection
