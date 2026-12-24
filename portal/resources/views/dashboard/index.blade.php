@extends('layouts.app')

{{--
    GMU's desk: the home page of the Coordinator and the other office roles (the owner asked for
    it to match the reviewer pages, 21 Dec 2026). It is built around the work, not around totals:
      the band says how much waits on GMU, and in which stage;
      the desk sorts that work into piles of the same task, and opens one beside them;
      then where every application stands, who is still reviewing, the dates ahead and the awards.
    The seed grant half shows to those who run it, the donor half while that part is switched on.
    Data: DashboardController::office() and App\Support\GmuDesk.
--}}

@php
    use App\Support\DonorLook;
    $band = DonorLook::band($user);
    $total = $counts->sum();
    // How many tasks are in each stage, and the stage's hue on the band.
    $shape = $piles->groupBy('stage')->map(fn ($mine) => $mine->sum('total'));
    $onBand = ['concept' => 'bg-blue-300', 'proposal' => 'bg-pink-300', 'approval' => 'bg-sky-300', 'donor' => 'bg-violet-300'];
    $ghost = 'inline-flex h-10 items-center gap-1.5 rounded-xl px-4 text-[13.5px] font-semibold transition-colors focus-visible:ring-white';
@endphp

@section('title', 'Dashboard')
@section('context', 'Home · Dashboard')
@section('topbar-colour', $band)
{{-- What was just done is said in the desk, beside what comes next. --}}
@if($piles->isNotEmpty())@section('own-flash', 'desk')@endif

@section('content')
<div class="-mx-4 -mt-5 px-7 pb-[96px] pt-6 text-white lg:-mx-6 lg:-mt-6 {{ $band }}">
    <div class="flex flex-wrap items-end justify-between gap-x-8 gap-y-5">
        <div class="min-w-0">
            <p class="text-[13px] text-white/70">{{ now()->format('l, j F Y') }}</p>
            <h1 class="mt-1.5 text-[34px] font-semibold leading-[1.1] tracking-[-0.03em] text-white">
                {{ $total ? $total . ' ' . str('task')->plural($total) . ($total === 1 ? ' waits' : ' wait') . ' on GMU' : 'Nothing waits on GMU' }}
            </h1>
            <p class="mt-2 text-[15px] text-white/80">
                @if($late){{ $late }} {{ $late === 1 ? 'is' : 'are' }} late.@elseif($total)Nothing is late.@elseif($runsSeed)New concept notes and finished reviews appear here as they come in.@endif
            </p>
        </div>
        <div class="flex flex-wrap gap-2">
            @if($canUpload) @include('calls.partials.upload-found', ['class' => $ghost . ' bg-white/15 text-white hover:bg-white/25']) @endif
            @if($donor)
                @can('create', App\Models\FundingCall::class)
                    <a href="{{ route('calls.create') }}" class="{{ $ghost }} bg-white/15 text-white hover:bg-white/25"><x-icon name="plus" class="size-4" />Post a funding call</a>
                @endcan
            @endif
            @if($runsSeed)
                <a href="{{ route('seed.calls.create') }}" class="{{ $ghost }} bg-white text-office hover:bg-office-soft"><x-icon name="plus" class="size-4" />New internal grant call</a>
            @endif
        </div>
    </div>
    {{-- Where the work lies: one bar, each stage as long as its share, in the hue its piles carry below --}}
    @if($shape->count() > 1)
        <div class="mt-6 flex h-3 gap-1" aria-hidden="true">
            @foreach($shape as $stage => $n)<span class="rounded-full {{ $onBand[$stage] }}" style="width: {{ $n / $total * 100 }}%"></span>@endforeach
        </div>
        <dl class="mt-3 flex flex-wrap gap-x-8 gap-y-1.5 text-[14px]">
            @foreach($shape as $stage => $n)
                <div class="flex items-center gap-2"><span class="size-2.5 rounded-full {{ $onBand[$stage] }}" aria-hidden="true"></span><dt class="text-white/85">{{ App\Support\GmuDesk::STAGES[$stage] }}</dt><dd class="font-semibold tabular-nums">{{ $n }}</dd></div>
            @endforeach
        </dl>
    @endif
</div>

<div class="-mt-[68px] flex flex-col gap-5">
    @include('dashboard.partials.desk')
    @if($standing !== null && $standing->isNotEmpty())
        @include('dashboard.partials.standing')
    @endif
    <div class="grid items-start gap-5 {{ $reviewers !== null || $glance !== null ? 'lg:grid-cols-2' : '' }}">
        @if($reviewers !== null || $glance !== null)
            <div class="flex flex-col gap-5">
                @if($reviewers !== null) @include('dashboard.partials.reviewers') @endif
                @if($glance !== null) @include('dashboard.partials.awards') @endif
            </div>
        @endif
        @include('dashboard.partials.ahead')
    </div>
</div>
@endsection
