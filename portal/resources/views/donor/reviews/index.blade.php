@extends('layouts.app')
{{-- The donor proposals GMU asked this person to comment on. --}}
@php $n = $open->count(); @endphp
@section('title', 'Donor proposals')
@section('context', 'Reviews · Donor proposals')
@section('topbar-colour', 'bg-emerald-700')
@section('content')
<x-donor.band colour="bg-emerald-700" :title="$n ? $n . ' ' . Str::plural('proposal', $n) . ($n === 1 ? ' needs' : ' need') . ' your comments' : 'No proposal is waiting for you'" description="You say what needs improving. GMU decides, and the team never sees your name." />
<div class="flex flex-col gap-5">
    @forelse($open as $r)
        <section class="flex flex-wrap items-center justify-between gap-5 rounded-[16px] border border-border bg-card p-6 {{ $loop->first ? 'shadow-lift' : '' }}"><div class="min-w-0 flex-[1_1_320px]"><p class="text-[13.5px] text-muted-foreground">{{ $r->kindName() }}</p><h2 class="mt-0.5 text-balance text-[20px] font-semibold leading-snug tracking-[-0.015em]">{{ $r->application->name() }}</h2><p class="mt-1 text-[14px] {{ $r->isLate() ? 'font-semibold text-danger-ink' : 'text-muted-foreground' }}">{{ $r->isLate() ? 'Late, was due' : 'Due' }} {{ $r->due_on->format('j M Y') }}@if($r->comments->count()) · {{ $r->comments->count() }} {{ Str::plural('comment', $r->comments->count()) }} saved, not sent @endif</p></div><x-donor.button hue="reviewer" :href="route('donor.reviews.show', $r)" arrow>{{ $r->comments->count() ? 'Carry on' : 'Read and comment' }}</x-donor.button></section>
    @empty<x-donor.card lift class="px-6 py-12 text-center"><h2 class="text-[20px] font-semibold">Nothing to read</h2><p class="mt-1 text-[14.5px] text-muted-foreground">When GMU asks you to comment on a donor proposal, it appears here.</p></x-donor.card>@endforelse
    @if($done->isNotEmpty())<x-donor.card title="Comments you sent">@foreach($done as $r)<a href="{{ route('donor.reviews.show', $r) }}" class="flex flex-wrap justify-between gap-3 border-b border-gray-100 px-[22px] py-3.5 text-[14.5px] last:border-0 hover:bg-muted"><span class="font-medium">{{ $r->application->name() }}</span><span class="text-muted-foreground">{{ $r->comments->count() }} {{ Str::plural('comment', $r->comments->count()) }}, sent {{ $r->sent_at->format('j M Y') }}</span></a>@endforeach</x-donor.card>@endif
</div>
@endsection
