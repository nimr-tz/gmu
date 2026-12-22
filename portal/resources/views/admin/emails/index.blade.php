@extends('layouts.app')

{{--
    The email manager: what to send next (the invitation, a call), the drafts, and what was sent
    with how many of those new to the portal have signed in since.
--}}

@php
    $start = 'group flex items-start gap-3.5 rounded-[14px] border border-border bg-card p-4 hover:border-office-edge hover:bg-office-soft';
    $mark = 'grid size-10 shrink-0 place-items-center rounded-[10px] bg-office text-white';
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
            <p class="mt-2 text-[15px] text-office-bright">{{ $people }} {{ Str::plural('person', $people) }} in the address book, {{ $notIn }} not signed in to the portal yet.</p>
        </div>
        <a href="{{ route('admin.emails.create') }}" class="inline-flex h-11 shrink-0 items-center gap-2 rounded-xl bg-white px-5 text-[14px] font-semibold text-office hover:bg-office-soft focus-visible:ring-white"><x-icon name="pen-line" class="size-4" />Write an email</a>
    </div>
    @include('admin.emails.partials.tabs', ['on' => 'messages'])
</div>

<div class="-mt-[68px] space-y-5">
    <section class="{{ $card }}" aria-labelledby="start-title">
        <header class="{{ $head }}"><h2 id="start-title" class="text-[16px] font-semibold tracking-[-0.015em]">Start from words already written</h2></header>
        <div class="grid gap-3 p-4 md:grid-cols-2 xl:grid-cols-3">
            <a href="{{ route('admin.emails.create', ['start' => 'invitation']) }}" class="{{ $start }}">
                <span class="{{ $mark }}"><x-icon name="user-plus" class="size-[18px]" /></span>
                <span class="min-w-0"><span class="block text-[14.5px] font-semibold">Invite people to sign in</span><span class="mt-0.5 block text-[13px] text-muted-foreground">How to get in with NREIMS. {{ $notIn ? 'Set to go to the ' . $notIn . ' not signed in yet.' : 'Everyone you have has signed in.' }}</span></span>
            </a>
            @foreach($calls as $call)
                <a href="{{ route('admin.emails.create', ['start' => 'call', 'call' => $call->id]) }}" class="{{ $start }}">
                    <span class="{{ $mark }}"><x-icon name="megaphone" class="size-[18px]" /></span>
                    <span class="min-w-0"><span class="block text-[14.5px] font-semibold">Announce {{ $call->title }}</span><span class="mt-0.5 block text-[13px] text-muted-foreground">{{ $call->concept_deadline ? 'Concept notes close ' . $call->concept_deadline->format('j M Y') . '.' : 'Open for concept notes.' }}</span></span>
                </a>
            @endforeach
            <a href="{{ route('admin.emails.people.create') }}" class="{{ $start }}">
                <span class="{{ $mark }}"><x-icon name="users" class="size-[18px]" /></span>
                <span class="min-w-0"><span class="block text-[14.5px] font-semibold">Add people first</span><span class="mt-0.5 block text-[13px] text-muted-foreground">Paste addresses from Excel, or upload a file.</span></span>
            </a>
        </div>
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
            <x-empty icon="send" title="Nothing sent yet">Each email you send shows here, with who got it and who has signed in since.</x-empty>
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
                            <span class="w-[170px] text-[13px] text-muted-foreground">
                                @if($m->new_count)<b class="block text-[15px] font-semibold tabular-nums text-foreground">{{ $m->came_count }} of {{ $m->new_count }}</b>new people signed in
                                @else<span class="block">All had signed in before</span>@endif
                            </span>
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
