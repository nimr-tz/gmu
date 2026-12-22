@extends('layouts.app')

{{-- The email manager: the lists to write to, the drafts, and what was sent. --}}

@php
    $card = 'overflow-hidden rounded-[18px] border border-border bg-card shadow-lift';
    $head = 'border-b border-border bg-muted px-5 py-3.5';
@endphp

@section('title', 'Emails')
@section('context', 'Administration · Emails')
@section('topbar-colour', 'bg-office')

@section('content')
<div class="-mx-4 -mt-5 bg-office px-7 pb-[96px] pt-6 text-white lg:-mx-6 lg:-mt-6">
    <div class="flex flex-wrap items-end justify-between gap-x-8 gap-y-4">
        <div class="min-w-0">
            <h1 class="text-[34px] font-semibold leading-[1.12] tracking-[-0.03em] text-white">Emails</h1>
            <p class="mt-2 text-[15px] text-office-bright">{{ number_format($people) }} {{ Str::plural('person', $people) }} in the address book, on {{ $lists->count() }} {{ Str::plural('list', $lists->count()) }}.</p>
        </div>
        <div class="flex flex-wrap gap-2">
        <a href="{{ route('admin.emails.people.create') }}" class="inline-flex h-11 items-center gap-2 rounded-xl border border-office-line px-4 text-[13.5px] font-medium text-white hover:bg-office-deep focus-visible:ring-white"><x-icon name="upload" class="size-4" />Bring in a list</a>
        <a href="{{ route('admin.emails.create') }}" class="inline-flex h-11 shrink-0 items-center gap-2 rounded-xl bg-white px-5 text-[14px] font-semibold text-office hover:bg-office-soft focus-visible:ring-white"><x-icon name="pen-line" class="size-4" />Write an email</a>
        </div>
    </div>
    @include('admin.emails.partials.tabs', ['on' => 'messages'])
</div>

<div class="-mt-[68px] space-y-5">
    <section class="{{ $card }}" aria-labelledby="lists-title">
        <header class="{{ $head }}"><h2 id="lists-title" class="text-[16px] font-semibold tracking-[-0.015em]">Your lists</h2></header>
        @if($lists->isEmpty())
            <x-empty icon="users" title="No lists yet">Bring in names and email addresses from Excel, a CSV file or a paste, and write to them all at once.
                <x-slot:action><x-button variant="primary" icon="upload" :href="route('admin.emails.people.create')">Bring in a list</x-button></x-slot:action></x-empty>
        @else
            <ul class="grid gap-3 p-4 md:grid-cols-2 xl:grid-cols-3">
                @foreach($lists as $l)
                    <li class="flex items-center gap-3 rounded-[14px] border border-border p-3.5">
                        <a href="{{ route('admin.emails.people', ['list' => $l->id]) }}" class="min-w-0 flex-1 hover:underline"><span class="block truncate text-[14.5px] font-semibold">{{ $l->name }}</span><span class="block text-[13px] tabular-nums text-muted-foreground">{{ number_format($l->contacts_count) }} {{ Str::plural('person', $l->contacts_count) }}</span></a>
                        <x-button icon="pen-line" :href="route('admin.emails.create', ['list' => $l->id])" aria-label="Write to {{ $l->name }}">Write</x-button>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    @if($drafts->isNotEmpty())
        <section class="{{ $card }}" aria-labelledby="drafts-title">
            <header class="{{ $head }}"><h2 id="drafts-title" class="text-[16px] font-semibold tracking-[-0.015em]">Drafts</h2></header>
            <ul>
                @foreach($drafts as $draft)
                    <li class="flex flex-wrap items-center gap-x-5 gap-y-2 border-b border-gray-100 px-5 py-3 last:border-0">
                        <a href="{{ route('admin.emails.show', $draft) }}" class="min-w-0 flex-1 truncate text-[14.5px] font-medium hover:underline">{{ $draft->subject ?: 'No subject yet' }}</a>
                        <span class="text-[13px] text-muted-foreground">Saved {{ $draft->updated_at->format('j M Y H:i') }}{{ $draft->author ? ' by ' . $draft->author->name : '' }}</span>
                        <form method="POST" action="{{ route('admin.emails.destroy', $draft) }}" onsubmit="return confirm('Delete this draft? This cannot be undone.')">@csrf @method('DELETE')
                            <x-button type="submit" variant="ghost" size="sm" icon="trash" aria-label="Delete the draft {{ $draft->subject }}">Delete</x-button></form>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    <section class="{{ $card }}" aria-labelledby="sent-title">
        <header class="{{ $head }}"><h2 id="sent-title" class="text-[16px] font-semibold tracking-[-0.015em]">Sent</h2></header>
        @if($messages->isEmpty())
            <x-empty icon="send" title="Nothing sent yet">Each email you send shows here, with who got it.</x-empty>
        @else
            <ul>
                @foreach($messages as $m)
                    <li class="border-b border-gray-100 last:border-0">
                        <a href="{{ route('admin.emails.show', $m) }}" class="flex flex-wrap items-center gap-x-6 gap-y-2 px-5 py-4 hover:bg-muted">
                            <span class="min-w-0 flex-[1_1_280px]">
                                <span class="block truncate text-[14.5px] font-semibold tracking-[-0.01em]">{{ $m->subject }}</span>
                                <span class="block truncate text-[13px] text-muted-foreground">{{ $m->sent_at?->format('j M Y H:i') }}{{ $m->sender ? ' by ' . $m->sender->name : '' }}</span>
                            </span>
                            <span class="w-[130px] text-[13px] text-muted-foreground"><b class="block text-[15px] font-semibold tabular-nums text-foreground">{{ $m->gone_count }} of {{ $m->recipients_count }}</b>sent</span>
                            <span class="w-[110px] text-right">
                                @if($m->waiting_count)<x-badge tone="neutral" dot>Sending</x-badge>
                                @elseif($m->failed_count)<x-badge tone="danger">{{ $m->failed_count }} failed</x-badge>
                                @else<x-badge tone="ok">Sent</x-badge>@endif
                            </span>
                        </a>
                    </li>
                @endforeach
            </ul>
            @if($messages->hasPages())<div class="border-t border-border bg-muted px-5 py-3">{{ $messages->links() }}</div>@endif
        @endif
    </section>
</div>
@endsection
