@extends('layouts.app')

{{--
    Proposals to approve, for the DRCP and the Director General (the owner, 16 Dec 2026).
    They are directors but also researchers, so the call comes first: donor, what it funds,
    the donor's deadline, how many NIMR may send and why these PIs. Each proposal sits under
    its call as the coordinator sends it up, with its team, and the one waiting on you has
    one Approve button. The others show where they are, so the whole call reads at a glance.
    It follows the seed grant approval pages (indigo) until the owner sends a design for it.
--}}

@php
    use App\Support\DonorLook;
    $count = $waiting->count();
    $who = $level === 'dg' ? 'the Director General' : 'the DRCP';
    $dueField = $level === 'dg' ? 'dg_due' : 'drcp_due';
@endphp

@section('title', 'Proposals to approve')
@section('context', 'Donor funding · Proposals to approve')
@section('topbar-colour', 'bg-indigo-700')
@section('own-flash', '1')

@section('content')
<div class="-mx-4 -mt-5 flex flex-col gap-2 bg-indigo-700 px-7 pb-[100px] pt-5 text-white lg:-mx-6 lg:-mt-6">
    <p class="text-[13px] text-indigo-200">{{ now()->format('l, j F Y') }}</p>
    <h1 class="text-balance text-[30px] font-semibold leading-tight tracking-[-0.025em] text-white">
        {{ $count === 0 ? 'Nothing is waiting for your approval' : ($count === 1 ? 'One proposal is' : $count . ' proposals are') . ' waiting for your approval' }}
    </h1>
    <p class="max-w-[820px] text-[15px] text-indigo-100">Each was reviewed by a scientist and a finance officer and sent up by the GMU coordinator. The DRCP approves, then the Director General, whose approval signs NIMR’s letter of support. Concerns go to the coordinator, who can take a proposal back.</p>
</div>

<div class="-mt-[72px] flex flex-col gap-5">
    <div class="grid gap-4 md:grid-cols-3">
        <div class="flex flex-col gap-2.5 rounded-[14px] border p-5 shadow-lift {{ $count ? 'border-warn bg-warn text-amber-950' : 'border-border bg-card' }}">
            <span class="text-[13.5px] font-semibold">Waiting for you</span>
            <span class="text-[30px] font-semibold leading-tight tracking-[-0.02em] tabular-nums">{{ $count }}</span>
            <span class="text-[13px] {{ $count ? 'text-amber-900' : 'text-muted-foreground' }}">{{ $count ? str('Proposal')->plural($count) . ' to approve now' : 'Nothing to decide right now' }}</span>
        </div>
        <div class="flex flex-col gap-2.5 rounded-[14px] border border-border bg-card p-5 shadow-lift">
            <span class="text-[13.5px] font-medium">Approved by {{ $level === 'dg' ? 'the DG' : 'the DRCP' }}</span>
            <span class="text-[30px] font-semibold leading-tight tracking-[-0.02em] tabular-nums text-indigo-800">{{ $approvedByMe }}</span>
            <span class="text-[13px] text-muted-foreground">{{ str('Proposal')->plural($approvedByMe) }} approved at this step</span>
        </div>
        <div class="flex flex-col gap-2.5 rounded-[14px] border border-border bg-card p-5 shadow-lift">
            <span class="text-[13.5px] font-medium">Calls</span>
            <span class="text-[30px] font-semibold leading-tight tracking-[-0.02em] tabular-nums">{{ $calls->count() }}</span>
            <span class="text-[13px] text-muted-foreground">Open, with proposals sent up to you</span>
        </div>
    </div>

    @if(session('success'))
        <div role="status" x-data="{ shown: true }" x-show="shown" class="flex items-center gap-3 rounded-xl border border-indigo-200 bg-indigo-50 px-4 py-3.5 text-indigo-800">
            <span class="grid size-[22px] shrink-0 place-items-center rounded-full bg-indigo-700 text-white"><x-icon name="check" class="size-3" /></span>
            <span class="flex-1 text-[13.5px] font-medium">{{ session('success') }}</span>
            <button type="button" @click="shown = false" class="text-[13px] font-medium hover:underline">Dismiss</button>
        </div>
    @endif
    @if(session('error'))<x-alert tone="danger">{{ session('error') }}</x-alert>@endif

    @forelse($calls as $call)
        @php
            $due = $call->{$dueField};
            $mine = $call->proposals->filter(fn ($p) => $waiting->contains($p));
            $late = $due && $mine->isNotEmpty() && now()->gt($due->copy()->endOfDay());
            $reasons = $call->interests->pluck('pick_reason')->filter()->unique();
        @endphp
        <section class="overflow-hidden rounded-[14px] border border-border">
            <header class="flex flex-col gap-2 border-b border-border bg-muted px-[18px] py-3.5">
                <div class="flex flex-wrap items-center gap-2">
                    @if($call->theme)<span class="inline-flex h-5 items-center rounded-md px-[7px] text-xs font-semibold {{ DonorLook::theme($call->theme) }}">{{ DonorLook::themeShort($call->theme) }}</span>@endif
                    <span class="text-[13px] text-muted-foreground">{{ $call->donor?->name }}</span>
                </div>
                <h2 class="text-[16px] font-semibold leading-snug"><a href="{{ route('calls.show', $call) }}" class="hover:underline">{{ $call->title }}</a></h2>
                @if($call->description)<p class="line-clamp-2 max-w-[900px] text-[13.5px] text-gray-700">{{ $call->description }}</p>@endif
                <dl class="flex flex-wrap gap-x-6 gap-y-1 text-[13px]">
                    <div class="flex gap-1.5"><dt class="text-muted-foreground">Donor’s deadline</dt><dd class="font-medium">{{ $call->deadline ? DonorLook::date($call->deadline) : '—' }}</dd></div>
                    <div class="flex gap-1.5"><dt class="text-muted-foreground">NIMR may send</dt><dd class="font-medium">{{ $call->proposals_allowed ?: 1 }} {{ str('proposal')->plural($call->proposals_allowed ?: 1) }}</dd></div>
                    @if($due)<div class="flex gap-1.5"><dt class="text-muted-foreground">Your step by</dt><dd class="font-medium {{ $late ? 'text-danger-ink' : '' }}">{{ DonorLook::date($due) }}{{ $late ? ' · late' : '' }}</dd></div>@endif
                </dl>
                @if($reasons->isNotEmpty())
                    <p class="text-[13px]"><span class="text-muted-foreground">Why the coordinator chose these PIs:</span> {{ $reasons->implode(' ') }}</p>
                @endif
            </header>
            <ul class="bg-card">
                @foreach($call->proposals->sortBy(fn ($p) => $waiting->contains($p) ? 0 : 1) as $p)
                    @php
                        $isMine = $waiting->contains($p);
                        $where = DonorLook::whereItIs($p);
                        $team = $p->teamMembers->map(fn ($m) => $m->name() . ' (' . $m->roleLabel() . ')')->implode(', ');
                    @endphp
                    <li class="flex flex-wrap items-center gap-4 border-b border-gray-100 px-[18px] py-4 last:border-b-0 {{ $isMine ? 'bg-indigo-50/40' : '' }}">
                        <div class="flex min-w-0 flex-[1_1_380px] flex-col gap-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="font-mono text-xs text-muted-foreground">{{ $p->reference() }}</span>
                                <x-badge :tone="$isMine ? 'warn' : (in_array($where, ['Approved by the Director General', 'Sent to the PI'], true) ? 'ok' : 'neutral')" dot>{{ $isMine ? 'Waiting for you' : $where }}</x-badge>
                            </div>
                            <a href="{{ route('proposals.show', $p) }}" class="text-[14.5px] font-semibold leading-snug hover:underline">{{ $p->title }}</a>
                            <p class="text-[13px] text-muted-foreground">Lead PI {{ $p->leadPi?->name ?? 'not set' }}{{ $team ? ' · ' . $team : '' }}</p>
                        </div>
                        <div class="flex shrink-0 items-center gap-2">
                            <x-button :href="route('proposals.show', $p)" size="sm">Open</x-button>
                            @if($isMine)
                                <form method="POST" action="{{ route('proposals.approval', $p) }}"
                                      x-data x-on:submit="if (! confirm(@js($level === 'dg' ? 'Approve “' . $p->title . '”? This signs NIMR’s letter of support, and the versions become final.' : 'Approve “' . $p->title . '”? It goes straight to the Director General.'))) $event.preventDefault()">
                                    @csrf
                                    <input type="hidden" name="level" value="{{ $level }}">
                                    <x-button type="submit" variant="pass" size="sm" icon="check">Approve</x-button>
                                </form>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>
        </section>
    @empty
        <div class="rounded-[14px] border border-border bg-card">
            <x-empty icon="check-circle" title="No open call has a proposal for you">When the GMU coordinator sends a proposal up, its call appears here with the proposal under it, and you get an email.</x-empty>
        </div>
    @endforelse

    @if($earlier->isNotEmpty())
        <x-card title="Earlier calls" description="The donor’s deadline has passed." flush>
            <ul>
                @foreach($earlier as $call)
                    @foreach($call->proposals as $p)
                        <li class="flex flex-wrap items-center gap-x-4 gap-y-1 border-b border-gray-100 px-4 py-3 text-[13.5px] last:border-b-0">
                            <span class="font-mono text-xs text-muted-foreground">{{ $p->reference() }}</span>
                            <a href="{{ route('proposals.show', $p) }}" class="min-w-0 flex-1 font-medium hover:underline">{{ $p->title }}</a>
                            <span class="text-muted-foreground">{{ $call->donor?->name }} · {{ DonorLook::date($call->deadline) }}</span>
                            <x-badge tone="neutral">{{ DonorLook::whereItIs($p) }}</x-badge>
                        </li>
                    @endforeach
                @endforeach
            </ul>
        </x-card>
    @endif
</div>
@endsection
