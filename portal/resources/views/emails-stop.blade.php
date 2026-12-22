@extends('layouts.plain')

{{-- "Stop these emails", opened from the foot of one. The page changes nothing until the button is pressed. --}}

@php $stopped = $contact->opted_out_at !== null; @endphp

@section('title', 'Emails from GMU')

@section('content')
    <div class="flex w-full max-w-[480px] flex-col items-center text-center">
        <span class="grid size-[88px] place-items-center rounded-3xl bg-white text-blue-700 shadow-brand ring-[10px] ring-white/10"><x-icon :name="$stopped ? 'check' : 'mail'" class="size-9" /></span>
        <h1 class="mt-8 text-balance text-[34px] font-semibold leading-[1.12] tracking-[-0.03em] text-white">{{ $stopped ? 'We have stopped these emails' : 'Stop emails from GMU?' }}</h1>
        <p class="mt-3.5 max-w-[420px] text-pretty text-base leading-relaxed text-blue-100">
            {{ $stopped ? 'GMU will not send announcements to ' . $contact->email . ' any more.' : 'GMU will no longer send invitations and announcements to ' . $contact->email . '.' }}
            Emails about your own application or review still come.
        </p>
        <form method="POST" action="{{ $action }}" class="mt-10 w-full">
            @csrf
            @if($stopped)
                <input type="hidden" name="again" value="1">
                <button type="submit" class="text-sm font-medium text-white underline-offset-4 hover:underline">That was a mistake. Send them again</button>
            @else
                <button type="submit" class="flex h-14 w-full items-center justify-center rounded-xl bg-white text-base font-semibold text-blue-700 shadow-brand hover:bg-blue-50 hover:text-blue-800">Stop these emails</button>
            @endif
        </form>
    </div>
@endsection
