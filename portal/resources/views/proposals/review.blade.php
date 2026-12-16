@extends('layouts.app')

{{--
    A donor proposal review, for the person the GMU coordinator named (the owner, 16 Dec 2026):
    the call in a few lines, the proposal, its team and the latest version of each document
    (the budget first for the budget review), what changed since the last round with your own
    earlier comments, then your decision. Supports, Needs changes or Doesn't support, with
    comments (required unless it supports). You see only your own review; it goes to the
    coordinator, who forwards it to the team by review, never by name. It follows the seed
    grant reviewer pages (emerald) until the owner sends a design for it.
--}}

@php
    use App\Support\DonorLook;
    use App\Models\ProposalReviewEntry as Entry;
    $call = $proposal->fundingCall;
    $trackName = App\Models\Proposal::TRACKS[$track] ?? 'Review';
    $open = $review?->isOpen() && $proposal->status === 'internal_review';
    $late = (bool) $review?->isLate();
    $size = fn ($bytes) => $bytes >= 1048576 ? round($bytes / 1048576, 1) . ' MB' : max(1, round($bytes / 1024)) . ' KB';
    $types = App\Http\Controllers\ProposalDocumentsController::TYPES;
    $choices = [
        'approved'       => ['Supports it', 'Ready to go up as it is.', 'border-pass bg-pass-soft'],
        'needs_revision' => ['Needs changes', 'The team should revise it first. Say what to change.', 'border-warn bg-warn-soft'],
        'rejected'       => ['Doesn’t support it', 'Say why. The coordinator decides what happens next.', 'border-danger bg-danger-soft'],
    ];
    $chosen = old('decision', $current?->decision);
    $changes = $latest->filter(fn ($d) => $d->change_note && $d->version > 1);
@endphp

@section('title', $trackName . ' · ' . $proposal->reference())
@section('context', 'Donor funding · Reviews for you · ' . $proposal->reference())
@section('topbar-colour', 'bg-emerald-700')

@section('content')
<div class="-mx-4 -mt-5 bg-emerald-700 px-7 pb-7 pt-[18px] text-white lg:-mx-6 lg:-mt-6">
    <div class="flex flex-wrap items-end justify-between gap-5">
        <div class="flex min-w-0 flex-[1_1_480px] flex-col gap-2.5">
            <a href="{{ route('proposal-reviews.index') }}" class="inline-flex items-center gap-1.5 self-start text-[13px] font-medium text-emerald-100 hover:text-white"><x-icon name="arrow-left" class="size-3.5" />Reviews for you</a>
            <h1 class="max-w-[900px] text-balance text-[28px] font-semibold leading-tight tracking-[-0.025em] text-white">{{ $proposal->title }}</h1>
            <div class="flex flex-wrap items-center gap-2 text-[13px] text-emerald-100">
                <span class="inline-flex h-[22px] items-center whitespace-nowrap rounded-md bg-white px-2 text-xs font-semibold text-foreground">{{ $trackName }} · round {{ $round }}</span>
                <span class="font-mono text-[12.5px]">{{ $proposal->reference() }}</span>
                <span>·</span><span>Lead PI {{ $proposal->leadPi?->name ?? 'not set' }}</span>
                @if($current)<span>·</span><span>Filed {{ $current->created_at->format('j M Y H:i') }}{{ $locked ? ' · forwarded to the team' : '' }}</span>@endif
            </div>
        </div>
        @if($open && $review->due_on)
            <div x-data="{ late: @js($late) }" x-on:countdown-done="late = true"
                 class="flex min-w-[240px] flex-col items-end gap-1 rounded-2xl px-5 py-3.5 text-right ring-1 ring-inset" :class="late ? 'bg-danger ring-danger' : 'bg-white/10 ring-white/20'">
                <span class="text-[12.5px] font-medium uppercase tracking-[0.06em]" :class="late ? 'text-white' : 'text-emerald-100'" x-text="late ? 'Late' : 'Left'">{{ $late ? 'Late' : 'Left' }}</span>
                <x-countdown :to="$review->due_on->copy()->endOfDay()" class="text-[40px] font-semibold leading-none tracking-[-0.02em] text-white" />
                <span class="text-[12.5px]" :class="late ? 'text-white' : 'text-emerald-100'">Due {{ DonorLook::date($review->due_on) }}, end of day EAT</span>
            </div>
        @endif
    </div>
</div>

<div class="flex flex-col gap-5 pt-6">
    @if($late)
        <x-alert tone="danger" title="This review is past its due date">The GMU coordinator has been told. File it as soon as you can, or say you can’t review it so she can name someone else.</x-alert>
    @elseif(! $review && ! $locked)
        <x-alert tone="neutral" title="You are no longer named for this review">The GMU coordinator has named someone else. Your earlier review stays on the record.</x-alert>
    @endif

    <div class="flex flex-wrap items-start gap-5">
        <div class="flex min-w-0 flex-[1_1_560px] flex-col gap-5">
            @if($earlier || $changes->isNotEmpty())
                <section class="overflow-hidden rounded-[14px] border border-warn-line bg-warn-soft/50">
                    <header class="flex items-center gap-2.5 border-b border-warn-line bg-warn-soft px-[18px] py-3"><x-icon name="history" class="size-4 text-warn-ink" /><h2 class="text-sm font-semibold text-amber-900">Since round {{ $earlier?->round ?? $round - 1 }}</h2></header>
                    <div class="grid gap-[18px] px-[18px] py-4 md:grid-cols-2">
                        @if($earlier)
                            @php [$was] = $earlier->decisionLook(); @endphp
                            <div><p class="text-[13px] text-muted-foreground">You said <strong class="text-foreground">{{ strtolower($was) }}</strong> and wrote:</p><p class="mt-1 whitespace-pre-line text-[13.5px] leading-relaxed text-gray-800">{{ $earlier->comments ?: '—' }}</p></div>
                        @endif
                        <div>
                            <p class="text-[13px] text-muted-foreground">What the team says changed:</p>
                            @forelse($changes as $doc)
                                <p class="mt-1.5 text-[13.5px] leading-relaxed text-gray-800"><span class="font-medium">{{ $doc->title ?: ($types[$doc->document_type] ?? 'Document') }} v{{ $doc->version }}:</span> {{ $doc->change_note }}</p>
                            @empty
                                <p class="mt-1 text-[13.5px] text-gray-800">No new version since then.</p>
                            @endforelse
                        </div>
                    </div>
                </section>
            @endif

            <x-card title="The call" :description="$call?->donor?->name">
                <dl class="grid gap-x-6 gap-y-3 sm:grid-cols-2">
                    <div class="sm:col-span-2"><dt class="text-xs text-muted-foreground">Call</dt><dd class="mt-0.5 text-sm font-medium">{{ $call?->title ?? '—' }}</dd></div>
                    @if($call?->description)<div class="sm:col-span-2"><dt class="text-xs text-muted-foreground">What it funds</dt><dd class="mt-0.5 line-clamp-4 whitespace-pre-line text-[13.5px] text-gray-700">{{ $call->description }}</dd></div>@endif
                    <div><dt class="text-xs text-muted-foreground">Donor’s deadline</dt><dd class="mt-0.5 text-sm font-medium">{{ $call?->deadline ? DonorLook::date($call->deadline) : '—' }}</dd></div>
                    <div><dt class="text-xs text-muted-foreground">Amount asked</dt><dd class="mt-0.5 font-mono text-sm">{{ $proposal->requested_budget !== null ? DonorLook::money($proposal->requested_budget, $proposal->currency) : '—' }}</dd></div>
                </dl>
            </x-card>

            <x-card title="Documents" :description="$track === 'budget' ? 'The latest version of each, the budget first' : 'The latest version of each'" flush>
                @if($latest->isEmpty())
                    <x-empty icon="file-text" title="No documents yet">The team’s documents appear here.</x-empty>
                @else
                    <ul>
                        @foreach($latest as $doc)
                            <li class="flex flex-wrap items-center gap-3 border-b border-gray-100 px-4 py-3 last:border-b-0">
                                <span class="grid size-9 shrink-0 place-items-center rounded-lg bg-muted text-muted-foreground"><x-icon name="file-text" class="size-4" /></span>
                                <span class="min-w-0 flex-1 leading-snug">
                                    <span class="block text-sm font-medium">{{ $doc->title ?: ($types[$doc->document_type] ?? 'Document') }}</span>
                                    <span class="block text-[12.5px] text-muted-foreground">{{ collect([$types[$doc->document_type] ?? null, $doc->teamMember ? 'for ' . $doc->teamMember->name() : null, 'v' . $doc->version, $size($doc->file_size), DonorLook::date($doc->created_at)])->filter()->implode(' · ') }}</span>
                                </span>
                                <x-button :href="route('proposals.documents.download', [$proposal, $doc])" icon="download" size="sm">Download</x-button>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-card>

            @if($proposal->abstract)
                <x-card title="Abstract"><p class="prose-text whitespace-pre-line">{{ $proposal->abstract }}</p></x-card>
            @endif

            <x-card title="Team" description="Feasibility depends on who does the work" flush>
                <ul>
                    <li class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-100 px-4 py-2.5">
                        <span class="text-sm font-medium">{{ $proposal->leadPi?->name ?? 'Not set' }}</span><span class="text-[13px] text-muted-foreground">Lead PI</span>
                    </li>
                    @foreach($proposal->teamMembers as $member)
                        <li class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-100 px-4 py-2.5 last:border-b-0">
                            <span class="text-sm font-medium">{{ $member->name() }}@if($member->isOutside())<span class="font-normal text-muted-foreground"> · {{ collect([$member->outside_institution, $member->outside_country])->filter()->implode(', ') }}</span>@endif</span>
                            <span class="text-[13px] text-muted-foreground">{{ $member->roleLabel() }}</span>
                        </li>
                    @endforeach
                </ul>
            </x-card>
        </div>

        <aside class="flex min-w-[300px] flex-[0_1_400px] flex-col gap-3 xl:sticky xl:top-20">
            <section class="overflow-hidden rounded-[14px] border border-border bg-card">
                <header class="border-b border-border bg-muted px-4 py-3"><h2 class="text-sm font-semibold">Your {{ strtolower($trackName) }}</h2><p class="text-[13px] text-muted-foreground">Only you and the GMU coordinator see it as written</p></header>
                @if($canFile)
                    <form method="POST" action="{{ route('proposal-reviews.store', $proposal) }}" class="flex flex-col gap-4 p-4" x-data="{ decision: @js($chosen) }">
                        @csrf
                        <fieldset class="flex flex-col gap-2">
                            <legend class="mb-1 text-[13.5px] font-semibold">Your decision</legend>
                            @foreach($choices as $value => [$label, $sub, $on])
                                <label class="flex cursor-pointer items-start gap-3 rounded-xl border-[1.5px] px-3.5 py-3 transition-colors"
                                       :class="decision === '{{ $value }}' ? '{{ $on }}' : 'border-input hover:bg-gray-50'">
                                    <input type="radio" class="radio mt-0.5" name="decision" value="{{ $value }}" x-model="decision" required>
                                    <span class="leading-snug"><span class="block text-[14px] font-semibold">{{ $label }}</span><span class="block text-[12.5px] text-muted-foreground">{{ $sub }}</span></span>
                                </label>
                            @endforeach
                            @error('decision')<span class="error-text">{{ $message }}</span>@enderror
                        </fieldset>
                        <x-field label="Comments for the team" name="comments" help="Required unless it supports it. The team reads them as the {{ strtolower($trackName) }}, never with your name.">
                            <textarea id="comments" name="comments" rows="7" class="textarea" :required="decision && decision !== 'approved'">{{ old('comments', $current?->comments) }}</textarea>
                        </x-field>
                        <p class="text-[13px] text-muted-foreground">Filing sends it to the GMU coordinator by email. She decides when the team reads it. You can change it until she forwards it.</p>
                        <button type="submit" class="h-10 rounded-lg bg-emerald-700 text-sm font-semibold text-white hover:bg-emerald-800">{{ $current ? 'Update your review' : 'File your review' }}</button>
                    </form>
                @elseif($current)
                    @php [$said, $tone] = $current->decisionLook(); @endphp
                    <div class="flex flex-col gap-2 p-4">
                        <x-badge :tone="$tone" dot>{{ $said }}</x-badge>
                        <p class="whitespace-pre-line text-[13.5px] text-gray-800">{{ $current->comments ?: 'No comments.' }}</p>
                        <p class="text-[12.5px] text-muted-foreground">{{ $locked ? 'The coordinator forwarded it to the team on ' . DonorLook::date($current->forward?->created_at) . '. It can no longer be changed.' : 'With the GMU coordinator.' }}</p>
                    </div>
                @else
                    <p class="p-4 text-[13.5px] text-muted-foreground">Nothing to file in this round.</p>
                @endif
            </section>

            @if($open)
                <div class="flex flex-col gap-2 rounded-xl border border-border bg-card px-4 py-3" x-data="{ open: @js($errors->has('reason')) }">
                    <button type="button" class="flex items-center justify-between gap-2 text-left text-[13px] font-medium text-muted-foreground hover:text-foreground" x-on:click="open = ! open" :aria-expanded="open">
                        <span>I can’t review this</span><x-icon name="chevron-down" class="size-4 transition-transform" ::class="open && 'rotate-180'" />
                    </button>
                    <form method="POST" action="{{ route('proposal-reviews.decline', $proposal) }}" class="flex flex-col gap-2 border-t border-gray-100 pt-2.5" x-show="open" x-cloak>
                        @csrf
                        <label class="flex flex-col gap-1"><span class="text-[13px]">Tell the coordinator why</span>
                            <textarea name="reason" rows="2" class="textarea text-[13px]" required placeholder="For example: I helped write it, or it is outside my field">{{ old('reason') }}</textarea></label>
                        @error('reason')<span class="error-text">{{ $message }}</span>@enderror
                        <span class="text-xs text-muted-foreground">She is told at once and names someone else.</span>
                        <div class="flex justify-end gap-2">
                            <x-button variant="ghost" x-on:click="open = false">Cancel</x-button>
                            <x-button type="submit" variant="primary">Tell GMU I can’t review it</x-button>
                        </div>
                    </form>
                </div>
            @endif
        </aside>
    </div>
</div>
@endsection
