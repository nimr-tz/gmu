@extends('layouts.app')
{{-- Calls that come back every year, or are open all year. Staff ask to be told; GMU keeps the list. --}}
@php $names = ['January','February','March','April','May','June','July','August','September','October','November','December']; @endphp
@section('title', 'Regular calls')
@section('context', ($staff ? 'Donor grants' : 'Donor funding') . ' · Regular calls')
@section('topbar-colour', $staff ? 'bg-primary' : 'bg-office')
@section('content')
<x-donor.band :colour="$staff ? 'bg-primary' : 'bg-office'" title="Regular calls" description="These calls are always there, or come back every year. Start preparing early." />
<div class="flex flex-col gap-5">
    <section class="overflow-hidden rounded-[16px] border border-border bg-card shadow-lift">
        <h2 class="px-6 pb-3.5 pt-[18px] text-[20px] font-semibold tracking-[-0.015em]">Come back every year</h2>
        @forelse($yearly as $c)
            <div class="flex flex-wrap items-center gap-x-7 gap-y-3.5 border-t border-border px-6 py-5">
                <div class="min-w-0 flex-[1_1_230px]"><b class="text-[16px] font-semibold">@if($c->link)<a href="{{ $c->link }}" target="_blank" rel="noopener" class="hover:text-primary">{{ $c->title }}</a>@else{{ $c->title }}@endif</b><p class="text-[14px] text-muted-foreground">{{ $c->donor_name }}@if($c->note). {{ $c->note }}@endif</p></div>
                <div class="min-w-0 flex-[1_1_300px]"><p class="mb-1.5 text-[14px] font-medium">{{ $c->opens() }}</p><div class="grid max-w-[360px] grid-cols-12 gap-1" aria-hidden="true">@foreach($names as $i => $m)<span class="grid h-[30px] place-items-center rounded-md text-[12.5px] {{ in_array($i + 1, $c->months) ? 'bg-violet-700 font-semibold text-white' : 'bg-gray-100 text-muted-foreground' }}">{{ $m[0] }}</span>@endforeach</div></div>
                @if($staff)<form method="POST" action="{{ route('donor.regular.watch', $c) }}" class="flex-[0_1_250px]">@csrf @php $on = in_array($c->id, $watching); @endphp<button aria-pressed="{{ $on ? 'true' : 'false' }}" class="inline-flex min-h-[44px] w-full items-center justify-center gap-2 rounded-xl border px-4 text-[14px] font-semibold {{ $on ? 'border-blue-300 bg-primary-soft text-blue-700' : 'border-input bg-card hover:bg-muted' }}"><x-icon name="bell" class="size-4" />{{ $on ? 'We will tell you' : 'Tell me when it’s coming' }}</button></form>@endif
                @if($gmu)<form method="POST" action="{{ route('donor.regular.destroy', $c) }}" onsubmit="return confirm('Take this call off the list?')">@csrf @method('DELETE')<x-donor.button kind="plain">Take off the list</x-donor.button></form>@endif
            </div>
        @empty<p class="border-t border-border px-6 py-5 text-[14.5px] text-muted-foreground">None yet. GMU adds the calls that come back every year.</p>@endforelse
        @if($staff && $yearly->isNotEmpty())<p class="border-t border-border bg-muted px-6 py-3.5 text-[14px]">Ask us to tell you, and you hear 2 months before a call usually opens.</p>@endif
    </section>
    @if($always->isNotEmpty())
        <section class="overflow-hidden rounded-[16px] border border-border bg-card">
            <h2 class="px-6 pb-3.5 pt-[18px] text-[20px] font-semibold tracking-[-0.015em]">Open all year</h2>
            @foreach($always as $c)<div class="flex flex-wrap items-center gap-x-7 gap-y-3.5 border-t border-border px-6 py-5"><div class="min-w-0 flex-[1_1_300px]"><b class="text-[16px] font-semibold">@if($c->link)<a href="{{ $c->link }}" target="_blank" rel="noopener" class="hover:text-primary">{{ $c->title }}</a>@else{{ $c->title }}@endif</b><p class="text-[14px] text-muted-foreground">{{ $c->donor_name }}. Apply any time; you set your own date.</p></div>@if($staff)<x-donor.button :href="route('donor.regular.apply', $c)" class="flex-[0_1_250px]">I’m applying</x-donor.button>@endif @if($gmu)<form method="POST" action="{{ route('donor.regular.destroy', $c) }}" onsubmit="return confirm('Take this call off the list?')">@csrf @method('DELETE')<x-donor.button kind="plain">Take off the list</x-donor.button></form>@endif</div>@endforeach
        </section>
    @endif
    @if($gmu)
        <x-donor.card title="Add a regular call" description="Leave the months empty for a call that is open all year.">
            <form method="POST" action="{{ route('donor.regular.store') }}" class="flex flex-col gap-4 p-[22px]">@csrf
                <div class="grid gap-4 md:grid-cols-3"><x-donor.input name="title" label="Name of the call" /><x-donor.input name="donor_name" label="Donor" /><x-donor.input name="link" type="url" label="Link" placeholder="https://" /></div>
                <fieldset><legend class="mb-2 text-[14px] font-semibold">Usually opens in</legend><div class="flex flex-wrap gap-x-5 gap-y-2.5">@foreach($names as $i => $m)<label class="flex items-center gap-2 text-[14px]"><input type="checkbox" class="checkbox" name="months[]" value="{{ $i + 1 }}" @checked(in_array($i + 1, (array) old('months')))>{{ $m }}</label>@endforeach</div></fieldset>
                <div><x-donor.button hue="office">Add it</x-donor.button></div>
            </form>
        </x-donor.card>
    @endif
</div>
@endsection
