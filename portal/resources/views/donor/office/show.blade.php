@extends('layouts.app')
{{-- One donor application, for GMU: the one job its step needs, with the dates and documents beside it. --}}
@php
    use App\Models\DonorApplication as A;
    $day = fn ($d) => $d?->format('j M Y');
    $time = $a->time(); $private = $a->isConsortium(); $lead = $a->lead->name;
    $title = match (true) {
        $a->status === A::GMU => 'Choose two reviewers',
        $a->status === A::REVIEWING => $a->reviewers()->count() < 2 ? 'A reviewer cannot do it' : ($a->allCommented() ? 'Both reviewers have commented' : 'The reviewers are reading it'),
        $a->status === A::ANSWERING => $lead . ' is answering the comments', $a->status === A::CHECKING => 'Check the new version',
        $a->status === A::DRCP => 'It is with the DRCP', $a->status === A::DG => 'It is with the Director General', $a->status === A::APPROVED => 'Approved by the Director General',
        $a->status === A::READY => $private ? 'NIMR can take part' : $lead . ' has everything', $a->status === A::APPLIED => 'Sent to the donor',
        $a->status === A::PART_CHECK => 'Check NIMR’s part', $a->status === A::PART => $lead . ' is preparing NIMR’s part', $a->status === A::DRAFT => $lead . ' is writing the draft',
        $a->status === A::CLOSED => 'This application is closed', default => $lead . ' is choosing a team',
    };
    $dates = match (true) {
        $private => ['Answer by' => $day(App\Support\DonorTime::consortium($a->started_on, $a->closes())['answer'])],
        in_array($a->status, [A::TEAM, A::DRAFT], true) => ['Draft to GMU' => $day($time->dates['draft'])],
        $a->status === A::GMU => ['Reviews back' => $day($time->due('reviews'))], $a->status === A::REVIEWING => ['Reviews back' => $day($a->due_on), 'Send to DRCP by' => $day($time->dates['up'])],
        in_array($a->status, [A::ANSWERING, A::CHECKING], true) => array_filter(['New version due' => $a->status === A::ANSWERING ? $day($a->due_on) : null, 'Send to DRCP by' => $day($time->dates['up']), 'Approval by' => $day($time->dates['dg'])]),
        $a->status === A::DRCP => ['DRCP by' => $day($time->dates['drcp']), 'Approval by' => $day($time->dates['dg'])], $a->status === A::DG => ['Approval by' => $day($time->dates['dg'])], default => [],
    } + ['Donor closes' => $day($a->closes())];
    $kinds = $a->kinds() + ($private ? [] : ['letter' => 'Letter of support']);
@endphp
@section('title', $title)
@section('context', 'Donor funding · Proposals · ' . $lead)
@section('topbar-colour', 'bg-office')
@section('content')
<x-donor.band colour="bg-office" :title="$title" :description="$a->name() . '. ' . ($private ? $lead . ' is in a consortium led by ' . $a->consortium_lead . '.' : 'Led by ' . $lead . '.')" :steps="$a->status === A::CLOSED ? [] : ($private ? ['NIMR’s part', 'GMU checks it', 'The consortium applies'] : ['Team', 'Draft', 'Reviews', 'Approval', 'Lead applies'])" :step="$a->step()" :done="$a->status === A::APPLIED" />
<div class="grid items-start gap-5 lg:grid-cols-[minmax(0,1fr)_330px]">
    <div class="flex min-w-0 flex-col gap-5">
        @if($a->isLate())<x-alert tone="danger" title="This step is late">It was due on {{ $day($a->due_on) }}. The donor closes on {{ $day($a->closes()) }}.</x-alert>@endif
        @include('donor.office.jobs.lead')
        @if($a->status === A::GMU)
            @include('donor.office.jobs.reviewers')
        @elseif($a->status === A::REVIEWING)
            @include('donor.office.jobs.comments')
        @elseif($a->status === A::CHECKING)
            @include('donor.office.jobs.check')
        @elseif($a->status === A::APPROVED)
            @include('donor.office.jobs.letter')
        @elseif($a->status === A::PART_CHECK)
            @include('donor.office.jobs.part')
        @else
            @php $text = match ($a->status) {
                A::TEAM => 'GMU has nothing to do yet.' . ($a->request ? ' They asked for ' . $a->request->needs . ', reply by ' . $day($a->request->reply_by) . '.' : ''), A::DRAFT => 'It comes to you when the draft is ready, by ' . $day($a->due_on) . '.', A::ANSWERING => 'The new version comes to you to check, by ' . $day($a->due_on) . '.',
                A::DRCP => 'When they approve, it goes straight to the Director General. You hear at each step.', A::DG => 'The DRCP approved it on ' . $day($a->drcp_at) . '. You add the signed letter as soon as it is approved.', A::READY => $private ? 'The consortium applies to the donor by ' . $day($a->closes()) . '.' : 'They can now apply on the donor’s site, by ' . $day($a->closes()) . '.',
                A::APPLIED => 'Sent on ' . $day($a->applied_at) . '. When the donor answers, record the award.', A::PART => 'It comes to you when they send what NIMR will do and what it costs.', default => '' }; @endphp
            <x-donor.card lift class="p-[26px]"><h2 class="text-[21px] font-semibold tracking-[-0.015em]">{{ $a->isRunning() ? 'Nothing for GMU to do' : ($a->status === A::APPLIED ? 'The donor decides now' : 'Someone else leads for NIMR') }}</h2><p class="mt-1.5 max-w-[640px] text-[15px] leading-relaxed">{{ $text }}</p></x-donor.card>
            @if($a->status === A::TEAM)
                <x-donor.card title="Suggest someone" :description="'Nobody offering? ' . $lead . ' chooses who to ask.'" class="!overflow-visible"><form method="POST" action="{{ route('donor.proposals.suggest', $a) }}" class="flex flex-col gap-4 p-[22px]">@csrf<input type="hidden" name="as" value="team"><x-donor.people-picker :people="$scientists->map(fn ($u) => ['id' => $u->id, 'name' => $u->name, 'centre' => (string) $u->research_center])" label="Colleague" /><x-donor.input name="why" label="What they bring" /><div><x-donor.button kind="plain">Suggest them</x-donor.button></div></form></x-donor.card>
            @endif
        @endif
    </div>
    <div class="flex flex-col gap-4">
        @if($private)<section class="rounded-[16px] border border-border bg-card px-6 py-5 shadow-lift"><h2 class="mb-1.5 flex items-center gap-2 text-[18px] font-semibold"><x-icon name="lock" class="size-4" />Private</h2><p class="text-[14.5px]">Please don’t share this with other staff. It is never posted as a call.</p></section>@endif
        <x-donor.facts :lift="! $private" title="Dates" :items="$dates" />
        <section class="rounded-[16px] border border-border bg-card px-6 py-5"><h2 class="mb-2 text-[18px] font-semibold tracking-[-0.015em]">Documents</h2><ul>@foreach($kinds as $kind => $name)@if($f = $a->file($kind))<li class="flex justify-between gap-3 py-1.5 text-[14.5px]"><a href="{{ route('donor.applications.files.show', [$a, $f]) }}" class="font-medium text-office hover:underline">{{ $name }}</a><span class="text-muted-foreground">{{ $kind === 'letter' ? 'Signed' : 'Version ' . $f->version }}</span></li>@endif @endforeach @if($a->files->isEmpty())<li class="text-[14.5px] text-muted-foreground">None yet.</li>@endif</ul></section>
        <section class="rounded-[16px] border border-border bg-card px-6 py-5"><h2 class="mb-2 text-[18px] font-semibold tracking-[-0.015em]">The team</h2><ul class="text-[14.5px]"><li class="flex justify-between gap-3 py-1.5"><span>{{ $lead }}</span><span class="text-muted-foreground">Lead</span></li>@foreach($a->team() as $p)<li class="flex justify-between gap-3 py-1.5"><span>{{ $p->user->name }}</span><span class="text-muted-foreground">{{ $p->part ?: 'Team' }}</span></li>@endforeach</ul></section>
    </div>
</div>
@endsection
