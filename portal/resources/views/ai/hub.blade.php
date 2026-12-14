@extends('layouts.app')

{{-- AI tools, from the owner's external grant pages design ("AI hub"): the four tools, each a tile. --}}

@php
    use App\Support\DonorLook;
    $tiles = [
        ['Grant matching', 'For an open funding call, ranks researchers by how well their profile fits it.', route('ai.matching'), $openCalls . ' open ' . Str::plural('call', $openCalls)],
        ['Compliance risk analysis', 'Reads an award’s budget, reports and deadlines and flags what could break donor rules.', route('ai.risk'), $awards . ' active ' . Str::plural('award', $awards)],
        ['Report quality check', 'Checks a draft report against what donors expect: results, numbers, challenges and next steps.', null, 'From a report page'],
        ['Proposal drafting', 'Drafts standard sections for a team to edit.', null, $llmActive ? 'While writing a proposal' : 'Needs an outside AI service connected'],
    ];
@endphp

@section('title', 'AI tools')
@section('context', 'Insight · AI tools')
@section('band', DonorLook::band(auth()->user()))

@section('content')
<x-page-header title="AI tools" description="Help for GMU, planning and finance with matching, risk and drafting" />

@include('ai._notice')

<div class="grid gap-4 grid-cols-[repeat(auto-fit,minmax(min(280px,100%),1fr))]">
    @foreach($tiles as [$name, $about, $href, $note])
        @php $tag = $href ? 'a' : 'div'; @endphp
        <{{ $tag }} @if($href) href="{{ $href }}" @endif class="flex flex-col gap-2.5 rounded-xl border border-border bg-card p-[18px] {{ $href ? 'transition-shadow hover:shadow-sm' : '' }}">
            <span class="grid size-9 place-items-center rounded-[10px] bg-pink-50 text-pink-700"><x-icon name="sparkles" class="size-4" /></span>
            <span class="text-[15px] font-semibold">{{ $name }}</span>
            <span class="text-[13.5px] leading-5 text-gray-700">{{ $about }}</span>
            <span class="mt-auto text-[12.5px] text-muted-foreground">{{ $note }}</span>
        </{{ $tag }}>
    @endforeach
</div>
@endsection
