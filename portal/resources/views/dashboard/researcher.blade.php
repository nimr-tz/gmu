@extends('layouts.app')

{{--
    My grants: a staff member's own work, with the donor funding part switched on. Every seed grant
    application and donor proposal they lead as one card (x-work-card): how far it has come and who
    acts next, those that need them first. Then, once they hold an award, its money and what is due
    on it. Last, the open calls they are not in yet. Data: DashboardController::myGrants().
--}}

@php
    use App\Support\DonorLook;
    $todo = $applications->where('needs', true)->count();
    $running = $applications->where('over', false)->count();
    $tile = ['plain' => 'border-border bg-card', 'warn' => 'border-warn-line bg-warn-soft', 'danger' => 'border-danger-line bg-danger-soft'];
    $figure = ['plain' => 'text-foreground', 'warn' => 'text-warn-ink', 'danger' => 'text-danger-ink'];
@endphp

@section('title', 'My grants')
@section('context', 'Home · My grants')
@section('topbar-colour', 'bg-primary')

@section('content')
<x-staff-band :title="$todo ? $todo . ' ' . ($todo === 1 ? 'needs' : 'need') . ' something from you' : ($late ? $late . ' overdue on your ' . Str::plural('award', $awards->count()) : ($running ? 'Nothing is due from you' : 'My grants'))"
    :eyebrow="collect(['My grants', $user->name, $centre])->filter()->implode(' · ')"
    :description="! $todo && $late ? 'See to what is late first. It is at the top of My deliverables.' : ($applications->isEmpty() && $awards->isEmpty() ? 'What you apply for is kept here, with where it stands and who acts next.' : ($todo ? ($todo < $applications->count() ? 'It comes first below.' : 'Below is what to do, and by when.') : ($running ? 'Each one below says who has it now.' : 'Nothing of yours is running at the moment.')))" />

<div class="flex flex-col gap-6">
    @if($applications->isNotEmpty())
        <div class="flex flex-col gap-4">
            @foreach($applications as $row)<x-work-card :row="$row" />@endforeach
        </div>
    @elseif($awards->isEmpty())
        <x-staff-empty icon="file-text" title="You have not applied for anything yet">
            An internal grant starts with a short concept note. For donor funding, open a call and say you are interested; GMU builds the team.
            <x-slot:action>
                <a href="{{ route('seed.calls.index') }}" class="inline-flex h-11 items-center gap-2 rounded-xl bg-primary px-5 text-[14px] font-semibold text-white hover:bg-blue-700">See the internal grant calls<x-icon name="arrow-right" class="size-4" /></a>
                <a href="{{ route('calls.index') }}" class="inline-flex h-11 items-center rounded-xl border border-input px-5 text-[14px] font-medium hover:bg-muted">See donor calls</a>
            </x-slot:action>
        </x-staff-empty>
    @endif

    @if($tiles)
        <dl class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
            @foreach($tiles as [$label, $value, $note, $tone])
                <div class="flex min-w-0 flex-col gap-1 rounded-[16px] border px-5 py-4 {{ $tile[$tone] }}">
                    <dt class="text-[13px] text-gray-700">{{ $label }}</dt>
                    <dd class="text-[30px] font-semibold leading-none tracking-[-0.03em] tabular-nums {{ $figure[$tone] }}">{{ $value }}</dd>
                    <dd class="mt-1 text-[12.5px] leading-snug text-gray-600">{{ $note }}</dd>
                </div>
            @endforeach
        </dl>
    @endif

    @if($awards->isNotEmpty() || $deliverables->isNotEmpty())
        <div class="grid items-start gap-5 lg:grid-cols-2">
            <section aria-labelledby="awards-title" class="overflow-hidden rounded-[16px] border border-border">
                <header class="border-b border-border bg-muted px-5 py-3.5"><h2 id="awards-title" class="text-[17px] font-semibold tracking-[-0.015em]">{{ $awards->count() === 1 ? 'My active award' : 'My active awards' }}</h2><p class="mt-0.5 text-[13px] text-muted-foreground">How much of the money and the time is used</p></header>
                <div class="bg-card">
                    @forelse($awards as $award)
                        <div class="px-5 py-5 {{ $loop->last ? '' : 'border-b border-border' }}">@include('awards.partials.spent', ['award' => $award])</div>
                    @empty
                        <x-empty icon="award" compact>Awards you lead or work on appear here once GMU records the signed contract.</x-empty>
                    @endforelse
                </div>
            </section>
            <section aria-labelledby="due-title" class="overflow-hidden rounded-[16px] border border-border">
                <header class="border-b border-border bg-muted px-5 py-3.5"><h2 id="due-title" class="text-[17px] font-semibold tracking-[-0.015em]">My deliverables</h2><p class="mt-0.5 text-[13px] text-muted-foreground">For the awards you lead or work on, nearest first</p></header>
                <ul class="bg-card px-3 py-2">
                    @forelse($deliverables as $row)
                        <li class="flex items-center gap-4 rounded-xl px-2 py-2.5">
                            <x-date-block :date="$row['date']" :tone="$row['late'] ? 'danger' : ($row['ethics'] ? 'warn' : 'blue')" />
                            <div class="min-w-0 flex-1 leading-snug">
                                @if($row['url'])<a href="{{ $row['url'] }}" class="text-[14px] font-semibold hover:text-primary">{{ $row['title'] }}</a>@else<span class="text-[14px] font-semibold">{{ $row['title'] }}</span>@endif
                                <span class="mt-0.5 block text-[12.5px] text-muted-foreground">{{ collect([$row['award']->reference(), $row['detail']])->filter()->implode(' · ') }}</span>
                            </div>
                            @if($row['late'])<x-badge tone="danger" dot>Overdue</x-badge>@elseif($row['ethics'])<x-badge tone="warn" dot>Renew</x-badge>@endif
                        </li>
                    @empty
                        <li><x-empty icon="calendar" compact>Reports, deliverables and ethics renewals for your awards appear here.</x-empty></li>
                    @endforelse
                </ul>
            </section>
        </div>
    @endif

    @if($calls->isNotEmpty())
        <section aria-labelledby="calls-title">
            <div class="flex items-end justify-between gap-4">
                <div><h2 id="calls-title" class="text-[17px] font-semibold tracking-[-0.015em]">{{ $applications->isEmpty() ? 'Open calls' : 'Also open to you' }}</h2><p class="mt-0.5 text-[13px] text-muted-foreground">Calls you have not applied to, the first to close first</p></div>
                <a href="{{ route('dashboard') }}" class="shrink-0 text-[13.5px] font-medium text-primary hover:underline">Every open call</a>
            </div>
            <ul class="mt-3 grid gap-3 md:grid-cols-2 xl:grid-cols-3">@foreach($calls as $call)<li><x-call-row :call="$call" /></li>@endforeach</ul>
        </section>
    @endif
</div>
@endsection
