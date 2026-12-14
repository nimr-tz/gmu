@extends('layouts.app')

@section('title', 'Edit funding call')
@section('context', 'Donor funding · Funding calls · ' . $call->reference() . ' · Edit')
@section('band', \App\Support\DonorLook::band(auth()->user()))

@section('content')
<x-page-header title="Edit funding call" :description="$call->reference() . ' · changes are saved for everyone who can see this call'" />

<form id="call-form" method="POST" action="{{ route('calls.update', $call) }}" enctype="multipart/form-data" class="flex flex-col gap-4">
    @csrf @method('PUT')
    @include('calls._form')
</form>

@can('delete', $call)
    <x-card title="Withdraw this call" class="mt-4">
        <form method="POST" action="{{ route('calls.destroy', $call) }}" class="flex flex-wrap items-center gap-3"
              x-data x-on:submit="if (! confirm('Withdraw this call? It leaves the portal; proposals already registered against it are kept.')) $event.preventDefault()">
            @csrf @method('DELETE')
            <p class="min-w-[260px] flex-1 text-[13.5px] text-gray-700">Use this if the donor cancels the call. It leaves the portal; proposals already registered against it are kept.</p>
            <x-button type="submit" variant="danger">Withdraw call</x-button>
        </form>
    </x-card>
@endcan

<div class="mt-4 flex flex-wrap justify-end gap-2">
    <x-button :href="route('calls.show', $call)">Cancel</x-button>
    <x-button type="submit" variant="primary" form="call-form">Save funding call</x-button>
</div>
@endsection
