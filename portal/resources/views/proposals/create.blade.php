@extends('layouts.app')

@section('title', 'Register a proposal')
@section('context', 'Donor funding · Proposals · New')
@section('band', \App\Support\DonorLook::band(auth()->user()))

@section('content')
<x-page-header title="Register a proposal" description="Links a proposal to a funding call so its review and clearance can start" />

@if($calls->isEmpty())
    <x-card>
        <x-empty icon="globe" title="No open funding calls">
            A proposal is registered against an open funding call. When GMU posts one, you can register your proposal here.
            <x-slot:action><x-button :href="route('calls.index')">See funding calls</x-button></x-slot:action>
        </x-empty>
    </x-card>
@else
    <form method="POST" action="{{ route('proposals.store') }}" class="flex flex-col gap-4">
        @csrf
        @include('proposals._form')
        <div class="flex flex-wrap justify-end gap-2 pt-1">
            <x-button :href="route('proposals.index')">Cancel</x-button>
            <x-button type="submit" variant="primary">Register proposal</x-button>
        </div>
    </form>
@endif
@endsection
