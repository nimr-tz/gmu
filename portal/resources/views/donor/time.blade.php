@extends('layouts.app')
{{-- "Your time": the days to the donor's closing date, shared out the same way for every call (App\Support\DonorTime). --}}
@php
    use App\Models\DonorApplication as A;
    $steps = $time->steps();
    $fill = ['lead' => 'bg-primary', 'extra' => 'bg-blue-300', 'other' => 'bg-gray-300'];
    $next = $a->due_on && in_array($a->status, [A::TEAM, A::DRAFT, A::ANSWERING, A::READY], true) ? $a->due_on : null;
    $what = [A::TEAM => 'Choose your team', A::DRAFT => 'Send your draft to GMU', A::ANSWERING => 'Send your new version', A::READY => 'Apply to the donor'][$a->status] ?? null;
    $left = max(0, App\Support\Days::until($a->closes()));
@endphp
@section('title', 'Your time')
@section('context', 'My grants · My application · Your time')
@section('topbar-colour', 'tint-4 bg-tint-ink')
@section('content')
<x-donor.band class="tint-4" colour="bg-tint-ink" :title="$a->name()" :description="$a->donor_name . '. ' . ($a->lead_id === auth()->id() ? 'You are the lead.' : 'Led by ' . $a->lead->name . '.')" :steps="$a->steps()" :step="$a->step()" />
<div class="grid items-start gap-5 lg:grid-cols-[minmax(0,1fr)_330px]">
    <div class="flex min-w-0 flex-col gap-5">
        <x-donor.next label="Your time" :title="$a->isRunning() ? 'You have ' . $left . ' ' . Str::plural('day', $left) . ' to apply' : 'It is with the donor'" :text="'The portal counts back from the donor’s closing date, ' . $a->closes()->format('j M Y') . ', and shares out the days so your proposal is complete and on time.'">
            @if($a->status === A::TEAM)<x-donor.button kind="white" :href="route('donor.applications.show', $a)" arrow>Go to my application</x-donor.button>@endif
        </x-donor.next>
        @if($time->isShort())<x-alert tone="warn" title="Time is short">There is less time than usual for the reviews and approvals. GMU has been told, and will help you keep to these dates.</x-alert>@endif
        <x-donor.card title="Your dates">
            <div class="px-[22px] pb-1.5 pt-5">
                <div class="flex h-[30px] gap-[3px]" aria-hidden="true">@foreach($steps as [, , $whose, $days])@if($days)<span class="rounded-[5px] {{ $fill[$whose] }}" style="flex: {{ $days }} 1 0%"></span>@endif @endforeach</div>
                <p class="mt-2.5 flex flex-wrap gap-x-5 gap-y-1.5 text-[13.5px] text-muted-foreground">@foreach(['lead' => 'Your time', 'extra' => 'Extra, if needed', 'other' => 'Others have it'] as $key => $word)<span class="flex items-center gap-[7px]"><span class="size-[11px] rounded-[3px] {{ $fill[$key] }}" aria-hidden="true"></span>{{ $word }}</span>@endforeach</p>
            </div>
            <ol class="mt-2">
                @foreach($steps as [$what2, $who, $whose, $days, $date])
                    <li class="flex flex-wrap items-center gap-x-4 gap-y-1 border-t border-gray-100 px-[22px] py-3">
                        <span class="size-[11px] shrink-0 rounded-[3px] {{ $fill[$whose] }}" aria-hidden="true"></span>
                        <span class="min-w-0 flex-[1_1_200px]"><b class="{{ $whose === 'other' ? 'font-medium' : 'font-semibold' }}">{{ $what2 }}</b><span class="block text-[13.5px] text-muted-foreground">{{ $who }}</span></span>
                        <span class="w-[74px] text-[14px] tabular-nums text-muted-foreground">{{ $days }} {{ Str::plural('day', $days) }}</span>
                        <b class="w-[112px] text-right font-semibold tabular-nums">{{ $date->format('j M Y') }}</b>
                    </li>
                @endforeach
            </ol>
        </x-donor.card>
    </div>
    <div class="flex flex-col gap-4">
        @if($next)<section class="rounded-[16px] border border-border bg-card px-6 py-5 shadow-lift"><p class="text-[14px] text-muted-foreground">{{ $a->isLate() ? 'This was due on' : 'Your next date' }}</p><p class="my-0.5 text-[22px] font-semibold tracking-[-0.02em] {{ $a->isLate() ? 'text-danger-ink' : '' }}">{{ $next->format('j M Y') }}</p><p class="text-[14.5px]">{{ $what }}</p></section>@endif
        <section class="rounded-[16px] border border-border bg-card px-6 py-5 text-[14.5px]"><b class="font-semibold">Every call is shared out the same way.</b><p class="mt-1.5">If you finish a step early, the days you save are kept for you as extra time.</p></section>
    </div>
</div>
@endsection
