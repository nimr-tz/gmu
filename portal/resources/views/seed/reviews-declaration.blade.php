@extends('layouts.app')

{{-- The reviewer declaration, to read again once agreed. Agreeing it the first time is seed/reviews-agreement. --}}

@section('title', 'Reviewer declaration')
@section('context', 'Review panel · Reviewer declaration')
@section('topbar-colour', 'bg-emerald-700')

@section('content')
<div class="-mx-4 -mt-5 flex flex-col gap-2 bg-emerald-700 px-7 pb-8 pt-5 text-white lg:-mx-6 lg:-mt-6">
    <h1 class="text-[30px] font-semibold leading-tight tracking-[-0.025em] text-white">Reviewer declaration</h1>
    <p class="text-[15px] text-emerald-100">What you agreed to for every application you review.</p>
    <p class="flex items-center gap-1.5 text-[13px] text-emerald-200"><x-icon name="check" class="size-3.5" />Agreed by {{ $user->name }} on {{ $user->reviewer_agreed_at->format('j M Y H:i') }}</p>
</div>

<ol class="mt-6 grid gap-4 xl:grid-cols-2">
    @foreach($statements as [$icon, $title, $text])
        <li class="flex items-start gap-4 rounded-[18px] border border-border bg-card px-6 py-5">
            <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-emerald-50 text-emerald-700" aria-hidden="true"><x-icon :name="$icon" class="size-5" /></span>
            <span class="leading-snug"><b class="block text-[16px] font-semibold tracking-[-0.01em]">{{ $title }}</b><span class="mt-1 block text-pretty text-[14px] leading-relaxed text-gray-700">{{ $text }}</span></span>
        </li>
    @endforeach
</ol>
<p class="mt-5 text-[13.5px] text-gray-700">If you can’t review a concept note, open it and use “I can’t review this”. GMU will ask someone else.</p>
@endsection
