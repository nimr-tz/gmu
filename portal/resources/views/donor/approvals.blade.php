@extends('layouts.app')
{{-- What the coordinator sent the DRCP or the Director General: one Approve button each, with several for one call shown together under it. --}}
@php
    use App\Support\DonorLook;
    $n = $waiting->count(); $drcp = $level === 'drcp';
    $title = $n ? $n . ' ' . Str::plural('proposal', $n) . ($n === 1 ? ' is' : ' are') . ' waiting for you' : ($settle->isNotEmpty() ? 'GMU asks you to settle who leads' : 'Nothing is waiting for you');
    $names = [2 => 'both', 3 => 'all three'];
@endphp
@section('title', 'Approvals')
@section('context', 'Donor funding · Approvals')
@section('topbar-colour', 'bg-approve')
@section('content')
<x-donor.band colour="bg-approve" :title="$title" :description="$n ? ($drcp ? 'Sent by the GMU Coordinator.' : 'Approved by the DRCP.') . ' The reviewers’ comments are answered.' : ($settle->isNotEmpty() ? 'They could not agree, so the decision is yours.' : 'You hear by email when the next one comes.')" />
<div class="flex flex-col gap-6">
    @foreach($settle as $call)
        <x-donor.card lift title="Who leads for NIMR?" :description="$call->title . '. The donor accepts ' . $call->applications_allowed . '. Whoever does not lead joins the team.'">
            @foreach($call->leads()->with('lead', 'people')->get() as $a)<div class="flex flex-wrap items-center gap-4 border-b border-gray-100 px-6 py-5 last:border-0"><x-donor.face :user="$a->lead" /><div class="min-w-0 flex-1"><b class="text-[16.5px] font-semibold">{{ $a->lead->name }}</b><p class="text-[14px] text-muted-foreground">{{ collect([$a->lead->designation, $a->lead->research_center, $a->team()->isNotEmpty() ? $a->team()->count() . ' on the team' : 'No team yet'])->filter()->implode('. ') }}</p></div><form method="POST" action="{{ route('donor.approvals.settle', $call) }}" onsubmit="return confirm(@js($a->lead->name . ' leads for NIMR? Everyone is told.'))">@csrf<x-donor.button kind="plain" name="application" :value="$a->id">{{ $a->lead->name }} leads</x-donor.button></form></div>@endforeach
        </x-donor.card>
    @endforeach
    @foreach($calls as $id => $rows)
        @php $first = $rows->first(); $call = $first->call; $many = $rows->count() > 1; $later = $coming[$id] ?? collect(); @endphp
        <div class="grid items-start gap-5 lg:grid-cols-[minmax(0,1fr)_330px]">
            <x-donor.card lift>
                <header class="flex flex-wrap items-center justify-between gap-3.5 px-6 py-5"><h2 class="text-[20px] font-semibold tracking-[-0.015em]">{{ $many ? 'NIMR’s proposals for this call' : 'NIMR’s proposal for this call' }}</h2>@if($many)<form method="POST" action="{{ route('donor.approvals.approve') }}">@csrf @foreach($rows as $a)<input type="hidden" name="applications[]" value="{{ $a->id }}">@endforeach<x-donor.button hue="approve">Approve {{ $names[$rows->count()] ?? 'all ' . $rows->count() }}</x-donor.button></form>@endif</header>
                @foreach($rows as $a)
                    <div class="flex flex-wrap items-center gap-x-5 gap-y-4 border-t border-border px-6 py-5">
                        <div class="min-w-0 flex-[1_1_300px]"><b class="text-balance text-[18px] font-semibold leading-snug tracking-[-0.01em]">{{ $a->name() }}</b><p class="mt-0.5 text-[14px] text-muted-foreground">Led by {{ $a->lead->name }}{{ $a->lead->research_center ? ', ' . $a->lead->research_center : '' }}</p>
                            <p class="mt-2 text-[15px]"><b class="font-semibold">{{ DonorLook::money($a->amount, $a->currency) }}</b> for {{ $a->years }} {{ Str::plural('year', $a->years) }}</p>
                            <p class="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-[14px]">@foreach($a->kinds() as $kind => $name)@if($f = $a->file($kind))<a href="{{ route('donor.applications.files.show', [$a, $f]) }}" class="font-medium text-indigo-700 hover:underline">{{ $name }}</a>@endif @endforeach</p></div>
                        <form method="POST" action="{{ route('donor.approvals.approve') }}">@csrf<input type="hidden" name="applications[]" value="{{ $a->id }}"><x-donor.button :kind="$many ? 'plain' : 'primary'" hue="approve" class="min-w-[150px]">Approve<span class="sr-only"> {{ $a->name() }}</span></x-donor.button></form>
                    </div>
                @endforeach
                <div class="border-t border-border bg-muted px-6 py-4 text-[14.5px]">@if($later->isNotEmpty())<p class="mb-1"><b class="font-semibold">{{ $later->count() }} more may come.</b> {{ $later->map(fn ($a) => $a->lead->name)->join(', ', ' and ') }} {{ $later->count() === 1 ? 'is' : 'are' }} still working with the reviewers’ comments.</p>@endif {{ $drcp ? 'Each one goes to the Director General as soon as you approve it.' : 'GMU then adds the signed letter of support, and the lead applies.' }} If you have a concern, please speak to the GMU Coordinator first.</div>
            </x-donor.card>
            <section class="rounded-[16px] border border-border bg-card px-6 py-5 shadow-lift"><h2 class="mb-2 text-[18px] font-semibold tracking-[-0.015em]">About the call</h2><p class="mb-2.5 text-[14.5px]"><b class="font-medium">{{ $first->call_title }}</b><br>{{ $first->donor_name }}</p>@if($call?->description)<p class="mb-2.5 line-clamp-5 text-[14.5px]">{{ $call->description }}</p>@endif<p class="text-[14.5px]">Closes <b class="font-semibold">{{ $first->closes()->format('j M Y') }}</b><br>@if($call?->applications_allowed)Accepts <b class="font-semibold">{{ $call->applications_allowed }} {{ Str::plural('application', $call->applications_allowed) }}</b> from NIMR<br>@endif Please approve by <b class="font-semibold {{ $first->isLate() ? 'text-danger-ink' : '' }}">{{ $first->due_on?->format('j M Y') }}</b></p></section>
        </div>
    @endforeach
    @if($done->isNotEmpty())<x-donor.card :lift="! $n && $settle->isEmpty()" title="You approved">@foreach($done as $a)<div class="flex flex-wrap justify-between gap-3 border-b border-gray-100 px-[22px] py-3.5 text-[14.5px] last:border-0"><span class="font-medium">{{ $a->name() }}<span class="font-normal text-muted-foreground">, {{ $a->lead->name }}</span></span><span class="text-muted-foreground">{{ $a->{$level . '_at'}->format('j M Y') }}</span></div>@endforeach</x-donor.card>
    @elseif(! $n && $settle->isEmpty())<x-donor.card lift class="px-6 py-12 text-center"><h2 class="text-[20px] font-semibold">Nothing to approve</h2><p class="mt-1 text-[14.5px] text-muted-foreground">Proposals appear here when the GMU Coordinator sends them to you.</p></x-donor.card>@endif
</div>
@endsection
