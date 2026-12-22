@extends('layouts.app')

{{--
    A call the finder found, checked and posted: what the search recorded, each fact with the
    funder's own words, then the posting form filled from it. Expects $found, $donors and
    $draftOnly (the donor pages are switched off, so staff could not open the call).
--}}

@section('title', 'Check and post a found call')
@section('context', 'Donor funding · Found calls · Check and post')
@section('band', \App\Support\DonorLook::band(auth()->user()))

@section('content')
<x-page-header title="Check and post a found call" :description="$found->title . ', from ' . $found->funder" />

<div class="flex flex-col gap-4">
    <x-card title="Found by the call finder on {{ $found->created_at->format('j M Y') }}" description="Check each fact marked Check against the funder’s page, correct the form below where they differ, then post. For facts marked Confirmed, the portal found the funder’s words on the page itself.">
        <x-slot:actions><x-button :href="$found->link" target="_blank" rel="noopener" icon="external-link">Open the funder’s page</x-button></x-slot:actions>
        @include('calls.partials.found-facts', ['found' => $found])
        @if(count($found->sources ?? []))
            <p class="mt-3 flex flex-wrap gap-x-3 gap-y-1 border-t border-border pt-3 text-[13px] text-muted-foreground">Also read:
                @foreach($found->sources as $source)<a href="{{ $source }}" target="_blank" rel="noopener" class="text-primary hover:underline">{{ Str::limit(preg_replace('#^https?://(www\.)?#', '', $source), 60) }}</a>@endforeach
            </p>
        @endif
    </x-card>

    <form method="POST" action="{{ route('found-calls.post', $found) }}" enctype="multipart/form-data" class="flex flex-col gap-4">
        @csrf
        @include('calls._form')
        @if($draftOnly)<x-alert tone="neutral" title="This call will be saved as a draft">Staff cannot open donor calls yet, because the donor funding pages are switched off. Nobody is told about it.</x-alert>@endif
        <div class="flex flex-wrap justify-end gap-2 pt-1">
            <x-button :href="route('dashboard', ['pile' => 'found'])">Cancel</x-button>
            <x-button type="submit" variant="primary">{{ $draftOnly ? 'Save the call as a draft' : 'Post funding call' }}</x-button>
        </div>
    </form>
</div>
@endsection
