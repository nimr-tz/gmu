@extends('layouts.app')

{{--
    Where GMU lands after each screening (the screening design's state 5):
    what was just decided, in its outcome's colour, then the call's concept
    notes still waiting, oldest submission first, or "all screened".
--}}

@php
    $banner = $screened ? match ($screened['result']) {
        'eligible'   => ['ok', $screened['reference'] . ' is marked eligible', $screened['name'] . ' has been told. The note now waits for reviewers.'],
        'return'     => ['warn', $screened['reference'] . ' is returned to ' . $screened['name'], 'GMU asked for changes to ' . $screened['sections'] . '. The note comes back here when it is sent again.'],
        default      => ['danger', $screened['reference'] . ' is closed as not eligible', $screened['name'] . ' has been told the reason.'],
    } : null;
    $first = $waiting->first();
@endphp

@section('title', 'Screening · ' . $call->code)
@section('context', 'Grants · Submissions · Screening ' . $call->code)
@section('topbar-colour', 'bg-foreground')
@section('own-flash', '1')

@section('content')
<div class="flex flex-col gap-4">
    @if($banner)
        <x-alert :tone="$banner[0]" :title="$banner[1]" :icon="['ok' => 'check-circle', 'warn' => 'rotate-ccw', 'danger' => 'x-circle'][$banner[0]]">{{ $banner[2] }}</x-alert>
    @endif

    @if($first)
        <x-card :title="'Still to screen in call ' . $call->code" :description="$waiting->count() . ' ' . \Illuminate\Support\Str::plural('concept note', $waiting->count()) . ', oldest submission first'" icon="list" icon-tone="blue" flush>
            <x-slot:actions>
                <x-button variant="primary" iconRight="chevron-right" :href="route('seed.submissions.screening', $first)">Screen {{ $first->reference }}</x-button>
            </x-slot:actions>
            <div class="{{ $call->tintClass() }} flex flex-wrap items-center gap-2.5 border-b border-tint-line bg-tint px-4 py-2.5 text-[13px]">
                @include('seed.partials.call-tag', ['call' => $call])
                <x-badge tone="neutral" dot>{{ \App\Support\SeedGrant::statusLabel(\App\Support\SeedGrant::SUBMITTED) }}</x-badge>
            </div>
            <div class="overflow-x-auto">
                <table class="data-table">
                    <thead><tr><th>Reference</th><th>Concept note</th><th>Submitted</th></tr></thead>
                    <tbody>
                        @foreach($waiting as $a)
                            <tr class="relative">
                                <td class="whitespace-nowrap font-mono text-xs text-gray-700">{{ $a->reference }}</td>
                                <td><a href="{{ route('seed.submissions.screening', $a) }}" class="block font-medium leading-snug after:absolute after:inset-0 hover:text-ok-ink">{{ $a->title ?: 'Untitled' }}</a><span class="text-[12.5px] text-muted-foreground">{{ $a->pi->name }}</span></td>
                                <td class="whitespace-nowrap text-[13px] text-gray-700">{{ $a->concept_submitted_at?->format('j M Y') }} <span class="text-muted-foreground">· {{ $a->concept_submitted_at?->diffForHumans() }}</span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-card>
    @else
        <x-empty icon="check-check" class="rounded-xl border border-dashed border-gray-300" :title="'Every concept note in call ' . $call->code . ' is screened'">
            Notes marked eligible now wait for reviewers. A returned note comes back here when the applicant sends it again.
            <x-slot:action>
                <div class="flex justify-center gap-2">
                    <x-button variant="outline" :href="route('seed.submissions.index', ['call' => $call->id])">Back to Submissions</x-button>
                    <x-button variant="primary" :href="route('seed.submissions.index', ['call' => $call->id, 'filter' => 'action'])">Assign reviewers</x-button>
                </div>
            </x-slot:action>
        </x-empty>
    @endif
</div>
@endsection
