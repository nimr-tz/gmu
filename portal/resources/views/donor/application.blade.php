@extends('layouts.app')
{{--
    One donor application, as its lead and team see it: the step it is on, the one thing to do, and
    only what that step needs (donor/steps). Beside it the dates and the team.
--}}
@php
    use App\Models\DonorApplication as A;
    $day = fn ($date) => $date?->format('j M Y');
    $private = $a->isConsortium();
    $view = match ($a->status) {
        A::TEAM => 'team', A::DRAFT => 'draft', A::ANSWERING => 'comments', A::READY, A::APPLIED => $private ? 'part' : 'apply',
        A::PART, A::PART_CHECK => 'part', A::CLOSED => 'closed', default => 'waiting',
    };
    $dueWords = [A::TEAM => 'Team chosen by', A::DRAFT => 'Draft to GMU', A::REVIEWING => 'Comments expected', A::ANSWERING => 'New version to GMU', A::DRCP => 'Approval expected', A::DG => 'Approval expected', A::PART => 'NIMR’s part to GMU', A::PART_CHECK => 'GMU answers by'];
    $due = in_array($a->status, [A::DRCP, A::DG], true) ? $a->time()->dates['dg'] : $a->due_on;
    $dates = array_filter([$dueWords[$a->status] ?? '' => isset($dueWords[$a->status]) ? $day($due) : null, 'Donor closes' => $day($a->closes())]);
    $documents = collect($a->kinds())->mapWithKeys(fn ($name, $kind) => [$name => ($f = $a->file($kind)) ? 'Version ' . $f->version : 'Not yet'])->all();
@endphp
@section('title', $a->name())
@section('context', 'My grants · My application')
@section('topbar-colour', 'tint-4 bg-tint-ink')
@section('content')
<x-donor.band class="tint-4" colour="bg-tint-ink" :title="$a->name()" :description="$private ? 'You are in a consortium led by ' . $a->consortium_lead . '. GMU does not show this to other staff.' : $a->donor_name . '. ' . ($leads ? 'You are the lead.' : 'Led by ' . $a->lead->name . '.')" :steps="$a->status === A::CLOSED ? [] : $a->steps()" :step="$a->step()" :done="$a->status === A::APPLIED" />
<div class="grid items-start gap-5 lg:grid-cols-[minmax(0,1fr)_330px]">
    <div class="flex min-w-0 flex-col gap-5">
        @if($a->isLate())<x-alert tone="danger" title="This step is late">It was due on {{ $day($a->due_on) }}. Please finish it as soon as you can, so there is still time before the donor closes.</x-alert>@endif
        @if($leads && $a->nextLead)<x-alert tone="info">You asked {{ $a->nextLead->name }} to take over as lead. You lead until they agree.</x-alert>@endif
        @if($leads && $a->needs_lead_at)<x-alert tone="info">GMU is looking for a new lead with you.</x-alert>@endif
        @if($leads && $a->call?->leads_invited_at && $a->isRunning())<x-alert tone="info" title="GMU would like to bring you together">More than one person would like to lead, and the donor accepts {{ $a->call->applications_allowed }} from NIMR. GMU will meet you together, so you can agree on one lead. The other joins the team.</x-alert>@endif
        @include('donor.steps.' . $view)
    </div>
    <div class="flex flex-col gap-4">
        @if($view === 'apply' && $a->status === A::READY)
            <section class="rounded-[16px] border border-border bg-card px-6 py-5 shadow-lift"><p class="text-[14px] text-muted-foreground">The donor closes in</p><x-countdown :to="$a->closes()->copy()->endOfDay()" class="my-1 block text-[27px] font-medium" /><p class="text-[14px]">{{ $day($a->closes()) }}</p></section>
        @elseif($a->isRunning())
            <x-donor.facts lift title="Dates" :items="$dates">@unless($private)<a href="{{ route('donor.applications.time', $a) }}" class="mt-2.5 inline-block text-[14.5px] font-medium text-primary hover:underline">See all your dates</a>@endunless</x-donor.facts>
        @endif
        @if(in_array($view, ['waiting', 'comments'], true))<x-donor.facts title="Your documents" :items="$documents" />@endif
        <section class="rounded-[16px] border border-border bg-card px-6 py-5">
            <h2 class="mb-2 text-[18px] font-semibold tracking-[-0.015em]">{{ $private ? 'From NIMR' : 'Your team' }}</h2>
            <ul>
                <li class="flex justify-between gap-3 py-1.5 text-[14.5px]"><span>{{ $a->lead->name }}</span><span class="text-muted-foreground">Lead</span></li>
                @foreach($a->people->whereIn('state', ['on', 'asked']) as $p)<li class="flex justify-between gap-3 py-1.5 text-[14.5px]"><span>{{ $p->user->name }}</span><span class="text-right text-muted-foreground">{{ $p->state === 'asked' ? 'Asked to join' : ($p->part ?: 'Team') }}</span></li>@endforeach
            </ul>
        </section>
        @if($leads && ! $private && in_array($a->status, [A::TEAM, A::DRAFT, A::ANSWERING, A::GMU, A::REVIEWING, A::CHECKING], true) && ! $a->nextLead && ! $a->needs_lead_at)
            <div x-data="{ open: false }" class="px-6">
                <button type="button" x-on:click="open = ! open" :aria-expanded="open" class="min-h-[44px] text-[14px] font-medium text-muted-foreground underline underline-offset-4 hover:text-foreground">I can’t continue as lead</button>
                <form x-show="open" x-cloak method="POST" action="{{ route('donor.applications.hand-over', $a) }}" class="flex flex-col gap-2 pb-2">@csrf
                    <p class="mb-1 text-[14px]">Who should take over? They lead as soon as they agree, and GMU then checks they qualify.</p>
                    @foreach($a->team() as $p)<x-donor.button kind="plain" name="to" :value="$p->user_id">Ask {{ $p->user->name }} to lead</x-donor.button>@endforeach
                    <x-donor.button kind="plain">{{ $a->team()->isEmpty() ? 'Ask GMU to help' : 'Nobody can. Ask GMU to help' }}</x-donor.button>
                </form>
            </div>
        @endif
    </div>
</div>
@endsection
