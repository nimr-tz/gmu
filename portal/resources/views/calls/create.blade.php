@extends('layouts.app')

@section('title', 'Post a funding call')
@section('context', 'Donor funding · Funding calls · New')
@section('band', \App\Support\DonorLook::band(auth()->user()))

@section('content')
<x-page-header title="Post a funding call" description="Staff see it once it is open, and can then say they are interested" />

<form method="POST" action="{{ route('calls.store') }}" enctype="multipart/form-data" class="flex flex-col gap-4">
    @csrf
    @include('calls._form')
    <div class="flex flex-wrap justify-end gap-2 pt-1">
        <x-button :href="route('calls.index')">Cancel</x-button>
        <x-button type="submit" variant="primary">Post funding call</x-button>
    </div>
</form>
@endsection
