@extends('layouts.app')
{{-- A staff member tells GMU about a call: one they only saw, or one they are in a consortium for (which only GMU sees). --}}
@section('title', 'Tell GMU about a call')
@section('context', 'Donor grants · Tell GMU about a call')
@section('topbar-colour', 'bg-primary')
@section('content')
<x-donor.band title="Tell GMU about a call" description="Answer one question, then give us the details you have." />
<div class="grid items-start gap-5 lg:grid-cols-[minmax(0,1fr)_330px]" x-data="{ how: @js(old('how', 'seen')) }">
    <x-donor.card lift class="!overflow-visible p-[26px]">
        @if($sent)
            <div class="flex gap-4" role="status">
                <span class="grid size-11 shrink-0 place-items-center rounded-full bg-pass text-white"><x-icon name="check" class="size-[22px]" /></span>
                <div><h2 class="text-[20px] font-semibold tracking-[-0.015em]">Thank you, GMU has it</h2><p class="mb-4 mt-1.5 text-[15px]">You will hear from us by {{ $sent }}, by email and here.</p><x-donor.button kind="plain" :href="route('donor.tell')">Tell GMU about another call</x-donor.button></div>
            </div>
        @else
            <form method="POST" action="{{ route('donor.tell.store') }}">
                @csrf
                <fieldset><legend class="mb-4 text-[20px] font-semibold tracking-[-0.015em]">Are you already in a consortium for this call?</legend>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <x-donor.choice value="seen" title="No, I’ve only seen it" text="GMU checks the call, then posts it for all staff." icon="eye" />
                        <x-donor.choice value="consortium" title="Yes, I’m in a consortium" text="Only GMU sees it. We never post it." icon="lock" />
                    </div>
                </fieldset>
                <div class="mt-6 flex flex-col gap-5" x-show="how === 'seen'">
                    <x-donor.input name="link" type="url" label="Link to the call" placeholder="https://" help="The page where the donor describes it. GMU finds the rest." x-bind:disabled="how !== 'seen'" />
                    <div><x-donor.button>Send to GMU</x-donor.button></div>
                </div>
                <fieldset class="mt-6 flex flex-col gap-5" x-show="how === 'consortium'" x-cloak x-bind:disabled="how !== 'consortium'">
                    <x-donor.input name="call_title" label="Name of the call" />
                    <div class="grid gap-4 sm:grid-cols-2"><x-donor.input name="consortium_lead" label="Who leads the consortium?" placeholder="Institution" /><x-donor.input name="closes_on" type="date" label="Donor’s deadline" /></div>
                    <x-donor.input name="nimr_part" type="area" label="What will NIMR do?" placeholder="In a sentence or two" />
                    @include('donor.partials.need-private')
                    <div><x-donor.button>Send to GMU only</x-donor.button></div>
                </fieldset>
            </form>
        @endif
    </x-donor.card>
    <div class="flex flex-col gap-4">
        <section class="rounded-[16px] border border-border bg-card px-6 py-5 shadow-lift">
            <h2 class="mb-3.5 text-[16px] font-semibold">What happens next</h2>
            <div x-show="how === 'seen'"><x-donor.then :items="['GMU checks the call within 2 working days.', 'We tell you either way: posted, or why not.', 'If it’s posted, you can apply like everyone else.']" /></div>
            <div x-show="how === 'consortium'" x-cloak><x-donor.then :items="['GMU checks NIMR’s part.', 'If you need people, GMU helps you find them.', 'Your consortium sends the bid to the donor.']" /></div>
        </section>
        @if($tips->isNotEmpty())
            <section class="rounded-[16px] border border-border bg-card px-6 py-[18px]">
                <h2 class="mb-1 text-[15px] font-semibold">Calls you told us about</h2>
                <ul>@foreach($tips as $tip)<li class="py-2 text-[14px] leading-snug">@if($tip->call)<a href="{{ route('calls.show', $tip->call) }}" class="font-medium hover:text-primary">{{ $tip->call->title }}</a><span class="block text-muted-foreground">Posted on {{ $tip->answered_at->format('j M Y') }}</span>@else<span class="font-medium">{{ $tip->host() }}</span><span class="block text-muted-foreground">{{ $tip->status === 'waiting' ? 'GMU answers by ' . $tip->answer_by->format('j M Y') : 'Not posted. ' . $tip->answer }}</span>@endif</li>@endforeach</ul>
            </section>
        @endif
    </div>
</div>
@endsection
