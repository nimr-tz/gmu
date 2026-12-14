@extends('layouts.app')

@section('title', 'Upload donor guidance')
@section('context', 'Resources · Donor policies · Upload')
@section('band', \App\Support\DonorLook::band(auth()->user()))

@section('content')
<x-page-header title="Upload donor guidance" description="Replaces nothing: older versions stay listed with their dates" />

<form method="POST" action="{{ route('donor-policies.store') }}" enctype="multipart/form-data" class="flex flex-col gap-4">
    @csrf
    @include('donor-policies._form')
    <div class="flex flex-wrap justify-end gap-2 pt-1">
        <x-button :href="route('donor-policies.index')">Cancel</x-button>
        <x-button type="submit" variant="primary">Upload guidance</x-button>
    </div>
</form>
@endsection
