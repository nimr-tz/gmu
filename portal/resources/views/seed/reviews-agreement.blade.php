@extends('layouts.app')

{{--
    The reviewer declaration (owner, 21 Dec 2026): a dialog over My reviews the first time a
    person works as a Reviewer. Until they agree, every review page sends them here
    (ReviewsController::middleware), so nothing about any application is on this page.
    "Not now" goes back to their own role.
--}}

@section('title', 'Reviewer declaration')
@section('context', 'Review panel · Reviewer declaration')
@section('topbar-colour', 'bg-emerald-700')

@section('content')
<div class="-mx-4 -mt-5 flex flex-col gap-2 bg-emerald-700 px-7 pb-[100px] pt-5 text-white lg:-mx-6 lg:-mt-6" aria-hidden="true">
    <p class="text-[30px] font-semibold leading-tight tracking-[-0.025em]">My reviews</p>
    <p class="text-[15px] text-emerald-100">Your reviews open once you agree the reviewer declaration.</p>
</div>
<div class="-mt-[72px] grid gap-4 md:grid-cols-3" aria-hidden="true">
    @for($i = 0; $i < 3; $i++)<div class="h-[130px] rounded-[14px] border border-border bg-card shadow-lift"></div>@endfor
</div>

<div class="fixed inset-0 z-[60] overflow-y-auto bg-foreground/60" role="dialog" aria-modal="true" aria-labelledby="agreement-title">
    <div class="flex min-h-full items-center justify-center p-4 sm:p-6">
        <form method="POST" action="{{ route('seed.reviews.agree') }}" class="w-full max-w-[600px] overflow-hidden rounded-[18px] bg-card shadow-pop"
              x-data="{ agreed: false, tried: @js($errors->has('agree')) }" x-init="$nextTick(() => $refs.title.focus())" x-on:submit="tried = true; if (! agreed) $event.preventDefault()">
            @csrf
            <div class="flex flex-col gap-1.5 bg-emerald-700 px-6 py-5 text-white">
                <span class="text-[12.5px] font-medium text-emerald-100">Before your first review</span>
                <h1 id="agreement-title" x-ref="title" tabindex="-1" class="text-[24px] font-semibold leading-tight tracking-[-0.02em] text-white outline-none">Reviewer declaration</h1>
                <p class="text-[14px] leading-relaxed text-emerald-100">GMU asks every reviewer to agree to this once. It keeps the review fair to everyone who applies.</p>
            </div>
            <ol class="flex flex-col gap-4 px-6 py-5">
                @foreach($statements as [$icon, $title, $text])
                    <li class="flex items-start gap-3.5">
                        <span class="grid size-9 shrink-0 place-items-center rounded-[10px] bg-emerald-50 text-emerald-700" aria-hidden="true"><x-icon :name="$icon" class="size-[18px]" /></span>
                        <span class="leading-snug"><b class="block text-[14.5px] font-semibold">{{ $title }}</b><span class="mt-0.5 block text-pretty text-[13.5px] leading-relaxed text-gray-700">{{ $text }}</span></span>
                    </li>
                @endforeach
            </ol>
            <div class="border-t border-border px-6 py-4">
                <label class="flex cursor-pointer items-start gap-3 rounded-xl border-[1.5px] px-4 py-3.5 transition-colors" :class="agreed ? 'border-emerald-700 bg-emerald-50' : (tried ? 'border-danger' : 'border-input hover:bg-gray-50')">
                    <input type="checkbox" name="agree" value="1" x-model="agreed" class="checkbox mt-0.5 text-emerald-700 focus:ring-emerald-700/20">
                    <span class="text-[14px] font-medium leading-snug">I, {{ $user->name }}, have read this declaration and agree to it for every application I review.</span>
                </label>
                <p class="mt-2 text-[13px] text-danger-ink" role="alert" x-show="tried && ! agreed" x-cloak>Tick the box to agree before you continue.</p>
            </div>
            <footer class="flex flex-wrap items-center justify-between gap-3 border-t border-border bg-gray-50 px-6 py-3.5">
                <span class="text-[12.5px] text-muted-foreground">Recorded with your name and the time.</span>
                <span class="flex gap-2">
                    <a href="{{ route('dashboard') }}" class="inline-flex h-10 items-center rounded-lg border border-input bg-card px-4 text-sm font-medium hover:bg-muted">Not now</a>
                    <button type="submit" class="h-10 rounded-lg bg-emerald-700 px-4 text-sm font-semibold text-white hover:bg-emerald-800">Agree and continue</button>
                </span>
            </footer>
        </form>
    </div>
</div>
@endsection
