@extends('layouts.app')

{{-- One email that was sent: how far it has got, who has signed in since, and each person's copy. --}}

@php
    $gone = $counts['sent'] ?? 0;
    $failed = $counts['failed'] ?? 0;
    $still = $newcomers - $cameIn;
    $tabs = [[null, 'Everyone', $total], ['not-in', 'Still not signed in', $still], ['failed', 'Failed', $failed], ['waiting', 'Waiting', $waiting]];
    $tile = 'rounded-[14px] border border-border bg-card px-5 py-4 shadow-lift';
@endphp

@section('title', $email->subject)
@section('context', 'Administration · Emails · Sent')
@section('topbar-colour', 'bg-office')
@if($waiting)@push('head')<meta http-equiv="refresh" content="20">@endpush @endif

@section('content')
<div class="-mx-4 -mt-5 bg-office px-7 pb-[96px] pt-6 text-white lg:-mx-6 lg:-mt-6">
    <a href="{{ route('admin.emails.index') }}" class="inline-flex items-center gap-1.5 text-[13px] text-office-bright hover:text-white"><x-icon name="arrow-left" class="size-3.5" />Emails</a>
    <div class="mt-3 flex flex-wrap items-end justify-between gap-x-8 gap-y-4">
        <div class="min-w-0">
            <h1 class="text-[34px] font-semibold leading-[1.12] tracking-[-0.03em] text-white">{{ $email->subject }}</h1>
            <p class="mt-2 text-[15px] text-office-bright">Sent {{ $email->sent_at?->format('j M Y H:i') }}{{ $email->sender ? ' by ' . $email->sender->name : '' }}{{ $waiting ? '. ' . $waiting . ' still to go' : '' }}</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <form method="POST" action="{{ route('admin.emails.again', $email) }}">@csrf<button class="inline-flex h-11 items-center rounded-xl border border-office-line px-4 text-[13.5px] font-medium text-white hover:bg-office-deep focus-visible:ring-white">Use it again</button></form>
            @if($waiting)
                <form method="POST" action="{{ route('admin.emails.stop', $email) }}" onsubmit="return confirm('Stop sending? Those still waiting will not get it.')">@csrf<button class="inline-flex h-11 items-center rounded-xl bg-white px-5 text-[14px] font-semibold text-danger-ink hover:bg-danger-soft focus-visible:ring-white">Stop sending</button></form>
            @elseif($still)
                <form method="POST" action="{{ route('admin.emails.again', $email) }}">@csrf<input type="hidden" name="to" value="not-in"><button class="inline-flex h-11 items-center gap-2 rounded-xl bg-white px-5 text-[14px] font-semibold text-office hover:bg-office-soft focus-visible:ring-white"><x-icon name="send" class="size-4" />Remind the {{ $still }} not signed in</button></form>
            @endif
        </div>
    </div>
</div>

<div class="-mt-[68px] space-y-5">
    <dl class="grid gap-4 sm:grid-cols-3">
        <div class="{{ $tile }}"><dt class="text-[13px] text-muted-foreground">Sent</dt><dd class="mt-1 text-2xl font-semibold tabular-nums">{{ $gone }} of {{ $total }}</dd></div>
        <div class="{{ $tile }}"><dt class="text-[13px] text-muted-foreground">New people who have signed in since</dt><dd class="mt-1 text-2xl font-semibold tabular-nums">{{ $newcomers ? $cameIn . ' of ' . $newcomers : 'None were new' }}</dd></div>
        <div class="{{ $tile }}"><dt class="text-[13px] text-muted-foreground">Could not be sent</dt><dd class="mt-1 flex items-center justify-between gap-3 text-2xl font-semibold tabular-nums {{ $failed ? 'text-danger-ink' : '' }}">{{ $failed }}
            @if($failed)<form method="POST" action="{{ route('admin.emails.retry', $email) }}">@csrf<x-button type="submit" icon="rotate-ccw">Try again</x-button></form>@endif</dd></div>
    </dl>

    <div class="grid items-start gap-5 xl:grid-cols-[minmax(0,1fr)_minmax(0,560px)]">
        <section class="min-w-0 overflow-hidden rounded-[18px] border border-border bg-card shadow-lift" aria-label="Who got it">
            <header class="flex flex-wrap gap-1 border-b border-border bg-muted px-4 py-3">
                @foreach($tabs as [$key, $label, $n])
                    @continue($key && ! $n && $show !== $key)
                    <a href="{{ route('admin.emails.show', array_filter(['email' => $email->id, 'show' => $key])) }}" @if($show === $key) aria-current="page" @endif class="inline-flex h-8 items-center gap-1.5 rounded-lg px-3 text-[13px] font-medium {{ $show === $key ? 'bg-office text-white' : 'hover:bg-gray-200/60' }}">{{ $label }}<span class="tabular-nums opacity-70">{{ $n }}</span></a>
                @endforeach
            </header>
            <ul>
                @forelse($recipients as $r)
                    <li class="flex flex-wrap items-center gap-x-4 gap-y-1.5 border-b border-gray-100 px-5 py-3 last:border-0">
                        <span class="min-w-0 flex-[1_1_220px] leading-snug"><span class="block truncate text-[14px] font-medium">{{ $r->name ?: $r->email }}</span>@if($r->name)<span class="block truncate text-[13px] text-muted-foreground">{{ $r->email }}</span>@endif</span>
                        <span class="text-[13px] text-muted-foreground">
                            @if($r->contact?->opted_out_at)Asked us to stop
                            @elseif($r->was_new && $r->status === 'sent'){{ $r->contact?->signedIn() ? 'Has signed in since' : 'Not signed in yet' }}@endif
                        </span>
                        @switch($r->status)
                            @case('sent')<x-badge tone="ok">Sent {{ $r->sent_at?->format('j M H:i') }}</x-badge>@break
                            @case('failed')<x-badge tone="danger">Failed</x-badge>@break
                            @case('stopped')<x-badge tone="neutral">Not sent</x-badge>@break
                            @default<x-badge tone="neutral">Waiting</x-badge>
                        @endswitch
                        @if($r->status === 'failed' && $r->error)<p class="w-full break-words text-[12.5px] text-danger-ink">{{ Str::limit($r->error, 240) }}</p>@endif
                    </li>
                @empty
                    <li><x-empty compact title="Nobody here">Nobody matches what you chose.</x-empty></li>
                @endforelse
            </ul>
            @if($recipients->hasPages())<div class="border-t border-border bg-muted px-5 py-3">{{ $recipients->links() }}</div>@endif
        </section>
        <section class="overflow-hidden rounded-[18px] border border-border bg-card shadow-lift" aria-labelledby="look-title">
            <header class="border-b border-border bg-muted px-5 py-3.5"><h2 id="look-title" class="text-[16px] font-semibold tracking-[-0.015em]">What they got</h2></header>
            <iframe title="The email as it was sent" sandbox="allow-same-origin" class="h-[640px] w-full bg-gray-200" srcdoc="{{ (new \App\Mail\OfficeMessage($email, $recipients->first()?->name))->render() }}"></iframe>
        </section>
    </div>
</div>
@endsection
