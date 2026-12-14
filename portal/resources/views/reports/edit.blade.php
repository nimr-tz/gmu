@extends('layouts.app')

@section('title', 'Update report')
@section('context', 'Donor funding · ' . (auth()->user()->isGmuStaff() ? 'Reports' : 'My reports') . ' · ' . $report->reference() . ' · Update')
@section('band', \App\Support\DonorLook::band(auth()->user()))

@section('content')
<x-page-header title="Update report" :description="$report->reference() . ' · ' . $report->title" />

<form id="report-form" method="POST" action="{{ route('reports.update', $report) }}" enctype="multipart/form-data" class="flex flex-col gap-4">
    @csrf @method('PUT')
    @include('reports._form')
</form>

@can('delete', $report)
    <x-card title="Remove this report" class="mt-4">
        <form method="POST" action="{{ route('reports.destroy', $report) }}" class="flex flex-wrap items-center gap-3"
              x-data x-on:submit="if (! confirm('Remove this report? Use this only for a report recorded by mistake.')) $event.preventDefault()">
            @csrf @method('DELETE')
            <p class="min-w-[260px] flex-1 text-[13.5px] text-gray-700">Only for a report recorded by mistake. A report the donor no longer needs can stay, so the schedule is complete.</p>
            <x-button type="submit" variant="danger">Remove report</x-button>
        </form>
    </x-card>
@endcan

<div class="mt-4 flex flex-wrap justify-end gap-2">
    <x-button :href="route('reports.show', $report)">Cancel</x-button>
    <x-button type="submit" variant="primary" form="report-form">Save report</x-button>
</div>
@endsection
