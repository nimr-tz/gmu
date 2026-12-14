@extends('layouts.app')

@section('title', 'Upload a document')
@section('context', 'Resources · Documents · Upload')
@section('band', \App\Support\DonorLook::band(auth()->user()))

@section('content')
<x-page-header title="Upload a document" description="Stored with its retention period and who may see it" />

<form method="POST" action="{{ route('documents.store') }}" enctype="multipart/form-data" class="flex flex-col gap-4">
    @csrf
    @include('documents._form')
    <div class="flex flex-wrap justify-end gap-2 pt-1">
        <x-button :href="route('documents.index')">Cancel</x-button>
        <x-button type="submit" variant="primary">Upload document</x-button>
    </div>
</form>
@endsection
