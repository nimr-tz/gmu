@extends('layouts.app')

{{--
    Grant matching, from the owner's external grant pages design ("Grant matching"): the
    open calls on the right; pick one and the researchers who fit it are ranked on the left.
    Matching runs only when a call is picked, since it may call a paid service.
--}}

@php
    use App\Support\DonorLook;
    $interested ??= [];
@endphp

@section('title', $call ? 'Grant matching: ' . $call->title : 'Grant matching')
@section('context', 'Insight · AI tools · Grant matching')
@section('band', DonorLook::band(auth()->user()))

@section('content')
<x-page-header title="Grant matching" description="Pick an open call to see who fits it, ranked" :back="route('ai.hub')" back-label="AI tools" />

@include('ai._notice')

<div class="flex flex-wrap items-start gap-4">
    <div class="flex min-w-0 flex-[999_1_560px] flex-col gap-4">
        @if($call)
            <x-card :title="$call->title" :description="collect([$call->donor?->name, 'ranked from ' . count($matches) . ' researcher ' . Str::plural('profile', count($matches)), 'run ' . DonorLook::date(now(), true)])->filter()->implode(' · ')" flush>
                <x-slot:actions>
                    <x-button variant="primary" :href="route('calls.show', $call)">Select team on the call</x-button>
                </x-slot:actions>
                @if($matches)
                    <ol>
                        @foreach($matches as $match)
                            <li class="flex gap-3.5 border-b border-gray-100 px-4 py-3.5 last:border-b-0">
                                <span class="grid size-[26px] shrink-0 place-items-center rounded-lg bg-gray-100 text-[12.5px] font-semibold">{{ $loop->iteration }}</span>
                                <div class="flex min-w-0 flex-1 flex-col gap-1">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <a href="{{ route('researchers.show', $match['user_id']) }}" class="font-semibold text-foreground hover:text-primary">{{ $match['researcher'] }}</a>
                                        @if($match['centre'])<span class="text-[12.5px] text-muted-foreground">{{ $match['centre'] }}</span>@endif
                                        @if(in_array($match['user_id'], $interested))<x-badge tone="ok" dot>Said interested</x-badge>@endif
                                    </div>
                                    <span class="text-[13.5px] leading-5 text-gray-700">
                                        {{ $match['ai_summary'] ?? (collect($match['reasons'])->pluck('detail')->implode('; ') ?: 'Nothing on their profile matched this call yet.') }}
                                    </span>
                                </div>
                                <div class="flex w-[110px] shrink-0 flex-col gap-1">
                                    <span class="text-[12.5px] text-muted-foreground">Fit · <span class="font-mono">{{ $match['score'] }}</span></span>
                                    <div class="flex h-1.5 min-w-[60px] rounded-[3px] bg-gray-100" role="img" aria-label="Fit {{ $match['score'] }} of 100">
                                        <span class="rounded-[3px] bg-pink-500" style="width: {{ $match['score'] }}%"></span>
                                    </div>
                                </div>
                            </li>
                        @endforeach
                    </ol>
                @else
                    <x-empty icon="users" title="Nobody to rank">
                        Matching reads staff researcher profiles. Researchers appear here once they fill in their expertise and qualifications.
                    </x-empty>
                @endif
            </x-card>
        @else
            <x-card>
                <x-empty icon="sparkles" title="Pick an open call">
                    Choose a call from the list to rank researchers by how well their profile fits it.
                </x-empty>
            </x-card>
        @endif
    </div>

    <div class="flex min-w-0 flex-[1_1_380px] flex-col gap-4">
        <x-card title="Open calls" :description="$calls->count() . ' open'" flush>
            @if($calls->isNotEmpty())
                <div class="overflow-x-auto">
                    <table class="data-table min-w-[360px]">
                        <thead><tr><th class="w-[64%]">Open call</th><th class="w-[36%]">Deadline</th></tr></thead>
                        <tbody>
                            @foreach($calls as $open)
                                <tr @class(['bg-blue-50' => $call?->is($open)])>
                                    <td>
                                        <div class="flex min-w-0 flex-col">
                                            <a href="{{ route('ai.match-call', $open) }}" class="font-medium text-foreground hover:text-primary" @if($call?->is($open)) aria-current="true" @endif>{{ $open->title }}</a>
                                            <span class="text-[12.5px] text-muted-foreground">{{ $open->donor?->name }}</span>
                                        </div>
                                    </td>
                                    <td class="whitespace-nowrap">{{ DonorLook::date($open->deadline) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <x-empty icon="megaphone" compact>Open calls appear here once GMU posts one.</x-empty>
            @endif
        </x-card>
    </div>
</div>
@endsection
