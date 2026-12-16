@extends('layouts.app')

{{--
    Share a call you found (the owner, 16 Dec 2026): the link, donor, call title, the donor's
    deadline and why it is worth a look now, with the call document if you have it. It asks
    nothing about interest or leading: once GMU posts it, the sharer says so like everyone.
    Below, the calls they shared and what GMU did with each. It follows the existing call
    pages until the owner sends a design for it.
--}}

@php use App\Support\DonorLook; @endphp

@section('title', 'Share a call')
@section('context', 'Donor funding · Funding calls · Share a call')
@section('band', DonorLook::band(auth()->user()))

@section('content')
<x-page-header title="Share a call you found" description="GMU posts it for all staff, or tells you why not. Nothing here asks whether you would lead it: once it is posted, say so on the call like everyone else."
    :back="route('calls.index')" />

<div class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_380px]">
    <form method="POST" action="{{ route('shared-calls.store') }}" enctype="multipart/form-data">
        @csrf
        <x-card title="The call">
            <div class="grid gap-4 sm:grid-cols-2">
                <x-field label="Link to the call" name="link" required class="sm:col-span-2" help="The donor’s page for it. If GMU already has the call, you are taken to it.">
                    <input id="link" type="url" name="link" class="input" value="{{ old('link') }}" required maxlength="500" placeholder="https://" @error('link') aria-invalid="true" @enderror>
                </x-field>
                <x-field label="Call title" name="title" required class="sm:col-span-2">
                    <input id="title" name="title" class="input" value="{{ old('title') }}" required maxlength="255" @error('title') aria-invalid="true" @enderror>
                </x-field>
                <x-field label="Donor" name="donor_name" required>
                    <input id="donor_name" name="donor_name" class="input" value="{{ old('donor_name') }}" required maxlength="255" @error('donor_name') aria-invalid="true" @enderror>
                </x-field>
                <x-field label="Donor’s deadline" name="deadline" required>
                    <input id="deadline" type="date" name="deadline" class="input" value="{{ old('deadline') }}" required min="{{ today()->toDateString() }}" @error('deadline') aria-invalid="true" @enderror>
                </x-field>
                <x-field label="Why it is worth a look now" name="why" required class="sm:col-span-2" help="A sentence or two for GMU: what it funds, and why it fits NIMR.">
                    <textarea id="why" name="why" rows="3" class="textarea" required minlength="20" maxlength="2000" @error('why') aria-invalid="true" @enderror>{{ old('why') }}</textarea>
                </x-field>
                <x-field label="Call document" name="document" class="sm:col-span-2" help="If you have it. PDF or Word.">
                    <input id="document" type="file" name="document" accept=".pdf,.doc,.docx" class="input py-1.5 text-[13px]">
                </x-field>
            </div>
            <x-slot:footer>
                <div class="flex justify-end"><x-button type="submit" variant="primary" icon="send">Share with GMU</x-button></div>
            </x-slot:footer>
        </x-card>
    </form>

    <x-card title="Calls you shared" flush>
        @forelse($mine as $sc)
            <div class="flex flex-col gap-1 border-b border-gray-100 px-4 py-3 last:border-b-0">
                <div class="flex items-start justify-between gap-3">
                    <span class="text-[13.5px] font-medium leading-snug">{{ $sc->title }}</span>
                    @switch($sc->status)
                        @case('posted')<x-badge tone="ok">Posted</x-badge>@break
                        @case('declined')<x-badge tone="neutral">Not taken up</x-badge>@break
                        @default<x-badge tone="warn">With GMU</x-badge>
                    @endswitch
                </div>
                <span class="text-[12.5px] text-muted-foreground">{{ $sc->donor_name }} · shared {{ DonorLook::date($sc->created_at) }}</span>
                @if($sc->status === 'posted' && $sc->fundingCall)
                    <a href="{{ route('calls.show', $sc->fundingCall) }}" class="text-[13px] text-primary hover:underline">Read the call and say if you are interested</a>
                @elseif($sc->status === 'declined')
                    <p class="text-[13px] text-gray-700"><span class="text-muted-foreground">GMU:</span> {{ $sc->decline_reason }}</p>
                @else
                    <p class="text-[13px] text-muted-foreground">GMU will post it or tell you why not.</p>
                @endif
            </div>
        @empty
            <x-empty icon="link" compact>Calls you share appear here, with what GMU did: posted for all staff, or why not.</x-empty>
        @endforelse
    </x-card>
</div>
@endsection
