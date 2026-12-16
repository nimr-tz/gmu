@extends('layouts.app')

{{--
    A funding call, from the owner's external grant pages design ("Call"). GMU edits it and
    the coordinator selects the PIs from those interested (one per proposal the call
    allows); staff read it, download the call document and say they are interested. Once a
    call is past, a banner says what happens next.
--}}

@php
    use App\Support\DonorLook;
    $user = auth()->user();
    [$stLabel, $stTone] = DonorLook::callStatus($call);
    $past = in_array($call->status, ['closed', 'archived'], true);
    $canSelect = $user->can('selectTeam', $call);
    $canInterest = $user->can('expressInterest', $call);
    $action = 'inline-flex h-8 items-center justify-center gap-1.5 whitespace-nowrap rounded-md px-3 text-[13px] font-medium text-white shadow-xs disabled:opacity-50 ' . DonorLook::action($user);
    $file = $call->call_document ? basename($call->call_document) : null;
    $seesInterests = $user->can('viewInterests', $call);
    $places = $call->placesLeft();
    $leads = $call->proposals->keyBy('lead_pi_id');
@endphp

@section('title', $call->title)
@section('context', 'Donor funding · Funding calls · ' . $call->reference())
@section('band', DonorLook::band($user))

@section('content')
<header class="mb-[18px] flex flex-col gap-2">
    <div class="flex flex-wrap items-center gap-2">
        @if($call->theme)<span class="inline-flex h-5 items-center rounded-md px-[7px] text-xs font-semibold {{ DonorLook::theme($call->theme) }}">{{ DonorLook::themeShort($call->theme) }}</span>@endif
        <span class="font-mono text-xs text-muted-foreground">{{ $call->reference() }}</span>
        <x-badge :tone="$stTone" dot>{{ $stLabel }}</x-badge>
    </div>
    <div class="max-w-[820px]">
        <h1 class="text-[22px] font-semibold leading-[30px] tracking-tight">{{ $call->title }}</h1>
        <p class="text-[13.5px] text-muted-foreground">{{ $call->donor?->name ?? 'No donor recorded' }} · {{ $call->postedBy ? 'posted by GMU' : 'recorded' }} on {{ DonorLook::date($call->created_at) }}</p>
    </div>
</header>

@if($past)
    <div role="status" class="mb-[18px] flex items-start gap-2.5 rounded-[10px] bg-gray-100 px-3.5 py-2.5 text-[13.5px] text-gray-700">
        <x-icon name="info" class="mt-0.5 size-4" />
        <span>
            @if($call->status === 'closed')
                This call closed on {{ DonorLook::date($call->deadline) }}. The GMU coordinator selects the PI from those interested. Each PI selected hears by email and chooses their team.
            @else
                This call is archived. Nothing more can be done on it; it stays here for the record.
            @endif
        </span>
    </div>
@elseif($user->can('update', $call) || $call->call_document)
    <div class="mb-[18px] flex flex-wrap gap-2">
        @can('update', $call)
            <x-button :href="route('calls.edit', $call)" icon="pencil">Edit call</x-button>
        @elseif($call->call_document)
            <x-button :href="route('calls.document', $call)" icon="download">Download call document</x-button>
        @endcan
    </div>
@endif

<div class="flex flex-wrap items-start gap-4">
    <div class="flex min-w-0 flex-[999_1_560px] flex-col gap-4">
        <x-card title="About the call">
            @if($call->description)
                <p class="whitespace-pre-line text-sm leading-[22px] text-gray-700">{{ $call->description }}</p>
            @else
                <p class="text-sm text-muted-foreground">GMU has not added a description. The call document has the full text.</p>
            @endif
            @if($call->eligibility || $call->theme)
                <dl class="mt-3.5 grid gap-x-4 gap-y-3.5 sm:grid-cols-3">
                    @if($call->eligibility)
                        <div class="min-w-0 sm:col-span-2"><dt class="text-[12.5px] text-muted-foreground">Eligibility</dt><dd class="whitespace-pre-line text-sm font-medium">{{ $call->eligibility }}</dd></div>
                    @endif
                    @if($call->theme)
                        <div class="min-w-0"><dt class="text-[12.5px] text-muted-foreground">Theme</dt><dd class="text-sm font-medium">{{ $call->theme }}</dd></div>
                    @endif
                </dl>
            @endif
        </x-card>

        <x-card title="Call document">
            @if($file)
                <div class="flex items-center gap-3">
                    <x-icon name="file-text" class="text-muted-foreground" />
                    <div class="flex min-w-0 flex-1 flex-col">
                        <span class="truncate font-medium">{{ $file }}</span>
                        <span class="text-[12.5px] text-muted-foreground">{{ strtoupper(pathinfo($file, PATHINFO_EXTENSION)) }}</span>
                    </div>
                    <x-button :href="route('calls.document', $call)" icon="download">Download</x-button>
                </div>
            @else
                <p class="text-[13.5px] text-muted-foreground">No call document yet. {{ $user->can('update', $call) ? 'Add it from Edit call so staff can read the full call.' : 'GMU adds it when the donor publishes one.' }}</p>
            @endif
        </x-card>

        @if($canInterest && (! $userInterest || $userInterest->status === 'pending'))
            <x-card title="Express interest" description="The GMU coordinator reads every expression of interest before she selects the PI">
                @if($userInterest)
                    <div class="mb-4 flex flex-wrap items-center gap-2 text-[13.5px] text-gray-700">
                        <x-badge tone="warn" dot>Waiting on GMU</x-badge>
                        You sent your interest on {{ DonorLook::date($userInterest->created_at) }}. You can still change what you wrote.
                    </div>
                @endif
                <form method="POST" action="{{ route('calls.interest', $call) }}">
                    @csrf
                    <div class="grid gap-4">
                        <x-field label="Why this call fits your work" name="motivation" required help="At least 50 characters">
                            <textarea id="motivation" name="motivation" rows="3" class="textarea" required minlength="50">{{ old('motivation', $userInterest?->motivation) }}</textarea>
                        </x-field>
                        <x-field label="Relevant experience" name="relevant_experience" required help="Studies, grants or roles that show you can deliver">
                            <textarea id="relevant_experience" name="relevant_experience" rows="2" class="textarea" required minlength="30">{{ old('relevant_experience', $userInterest?->relevant_experience) }}</textarea>
                        </x-field>
                    </div>
                    <div class="flex flex-wrap items-center justify-between gap-3 pt-3.5">
                        <p class="text-[13px] text-muted-foreground">GMU is told by email. If you are not selected as PI, a PI may still choose you for their team.</p>
                        <button type="submit" class="{{ $action }}">{{ $userInterest ? 'Update my interest' : 'Send my interest' }}</button>
                    </div>
                </form>
            </x-card>
        @elseif(! $seesInterests && $userInterest)
            @php $mine = ['selected' => ['Selected to lead a proposal', 'ok'], 'not_selected' => ['Not selected this time', 'neutral']][$userInterest->status] ?? ['Waiting on GMU', 'warn']; $myProposal = $leads->get($user->id); @endphp
            <x-card title="Your interest">
                <div class="flex flex-wrap items-center gap-2 text-[13.5px] text-gray-700">
                    <x-badge :tone="$mine[1]" dot>{{ $mine[0] }}</x-badge>
                    You sent your interest on {{ DonorLook::date($userInterest->created_at) }}.
                    @if($userInterest->status === 'selected')
                        GMU selected you to lead NIMR's proposal{{ $userInterest->gmu_notes ? ': ' . $userInterest->gmu_notes : '.' }}
                        @if($myProposal)<a href="{{ route('proposals.show', $myProposal) }}" class="font-medium text-primary hover:underline">Open your proposal</a>@endif
                    @else
                        GMU has not selected you as PI.
                    @endif
                </div>
            </x-card>
        @endif

        @if($seesInterests)
            @php $n = $call->interests->count(); $allowed = (int) ($call->proposals_allowed ?: 1); @endphp
            <x-card title="Select the PI" flush
                :description="$n ? $n . ' ' . Str::plural('person', $n) . ' interested. The call allows ' . $allowed . ' ' . Str::plural('proposal', $allowed) . '; each PI selected leads one and is told by email. The others are not told and stay available for teams.' : 'Nobody has said they are interested yet.'">
                @if($n)
                    <form method="POST" action="{{ route('calls.select-team', $call) }}"
                          x-data="{ picked: {{ Js::from(array_map('strval', old('selected_user_ids', []))) }}, places: {{ $places }} }">
                        @csrf
                        <ul>
                            @foreach($call->interests as $interest)
                                @php $pending = $interest->status === 'pending'; $led = $leads->get($interest->user_id); @endphp
                                <li class="border-b border-gray-100 px-4 py-2.5" x-data="{ open: false }">
                                    <div class="flex items-center gap-3">
                                        @if($canSelect && $pending)
                                            <input type="checkbox" name="selected_user_ids[]" value="{{ $interest->user_id }}" x-model="picked"
                                                   x-bind:disabled="! picked.includes('{{ $interest->user_id }}') && picked.length >= places"
                                                   class="checkbox" aria-label="Select {{ $interest->user?->name }} as PI">
                                        @else
                                            <span class="size-4 flex-none" aria-hidden="true"></span>
                                        @endif
                                        <div class="flex min-w-0 flex-1 flex-col">
                                            <span class="font-medium">{{ $interest->user?->name ?? 'Former staff member' }}</span>
                                            <span class="text-[12.5px] text-muted-foreground">{{ collect([$interest->user?->designation, $interest->user?->research_center, ($s = $interest->user?->serviceLength()) ? $s['years'] . ' ' . Str::plural('year', $s['years']) . ' at NIMR' : null])->filter()->implode(' · ') ?: 'No profile details' }}</span>
                                        </div>
                                        @if($interest->status === 'selected')
                                            @if($led)
                                                <a href="{{ route('proposals.show', $led) }}" class="hover:underline"><x-badge tone="ok" dot>Leads {{ $led->reference() }}</x-badge></a>
                                            @else
                                                <x-badge tone="ok" dot>Selected</x-badge>
                                            @endif
                                        @elseif($interest->status === 'not_selected')
                                            <x-badge tone="neutral">Not selected</x-badge>
                                        @endif
                                        <button type="button" class="text-[13px] text-primary hover:underline" x-on:click="open = ! open" x-bind:aria-expanded="open" x-text="open ? 'Hide interest' : 'Read interest'">Read interest</button>
                                    </div>
                                    <div x-cloak x-show="open" class="mt-2.5 space-y-2 rounded-lg bg-muted px-3 py-2.5 pl-10 text-[13px]">
                                        <p><span class="text-muted-foreground">Why it fits:</span> {{ $interest->motivation }}</p>
                                        <p><span class="text-muted-foreground">Experience:</span> {{ $interest->relevant_experience }}</p>
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                        @if($canSelect && $places > 0 && $call->interests->where('status', 'pending')->isNotEmpty())
                            <div class="flex flex-col gap-3 px-4 py-3.5">
                                <x-field label="Note to those selected" name="gmu_notes" help="Goes in their email, for example when GMU will meet them">
                                    <textarea id="gmu_notes" name="gmu_notes" rows="2" class="textarea">{{ old('gmu_notes') }}</textarea>
                                </x-field>
                                <div class="flex flex-wrap items-center justify-between gap-3">
                                    <span class="text-[13px] text-muted-foreground"><span x-text="picked.length">0</span> selected, {{ $places }} {{ Str::plural('place', $places) }} left. Each PI gets their own proposal, open at once.</span>
                                    <button type="submit" class="{{ $action }}" x-bind:disabled="picked.length === 0"
                                            x-text="picked.length === 1 ? 'Select 1 PI and notify them' : 'Select ' + picked.length + ' PIs and notify them'">Select and notify them</button>
                                </div>
                            </div>
                        @elseif($canSelect && $places === 0)
                            <p class="px-4 py-3.5 text-[13px] text-muted-foreground">All {{ $allowed }} {{ Str::plural('place', $allowed) }} on this call are taken. To select another PI, raise "Proposals NIMR may send" in Edit call.</p>
                        @elseif(! $canSelect)
                            <p class="px-4 py-3.5 text-[13px] text-muted-foreground">The GMU coordinator selects the PI. You can read what each person wrote.</p>
                        @endif
                    </form>
                @else
                    <x-empty icon="users" compact>Staff who say they are interested appear here, with what they wrote. The coordinator then selects the PI.</x-empty>
                @endif
            </x-card>
        @endif
    </div>

    <div class="flex min-w-0 flex-[1_1_340px] flex-col gap-4">
        <x-card title="Key facts">
            <dl class="grid grid-cols-2 gap-x-4 gap-y-3.5">
                <div class="min-w-0"><dt class="text-[12.5px] text-muted-foreground">Deadline</dt><dd class="text-sm font-medium">{{ DonorLook::date($call->deadline) }}</dd></div>
                <div class="min-w-0"><dt class="text-[12.5px] text-muted-foreground">Estimated budget</dt><dd class="font-mono text-sm">{{ $call->estimated_budget !== null ? DonorLook::money($call->estimated_budget, $call->currency) : 'Not given' }}</dd></div>
                <div class="min-w-0"><dt class="text-[12.5px] text-muted-foreground">Donor</dt><dd class="text-sm font-medium">
                    @if($call->donor && $user->can('view', $call->donor))<a href="{{ route('donors.show', $call->donor) }}" class="text-primary hover:underline">{{ $call->donor->name }}</a>@else{{ $call->donor?->name ?? '—' }}@endif
                </dd></div>
                <div class="min-w-0"><dt class="text-[12.5px] text-muted-foreground">Solicitation number</dt><dd class="font-mono text-[13px]">{{ $call->solicitation_number ?: '—' }}</dd></div>
                <div class="min-w-0"><dt class="text-[12.5px] text-muted-foreground">Opens</dt><dd class="text-sm font-medium">{{ DonorLook::date($call->open_date) }}</dd></div>
                <div class="min-w-0"><dt class="text-[12.5px] text-muted-foreground">Origin</dt><dd class="text-sm font-medium">{{ DonorLook::origin($call->initiation_type) }}</dd></div>
                <div class="min-w-0"><dt class="text-[12.5px] text-muted-foreground">Proposals NIMR may send</dt><dd class="font-mono text-sm">{{ $call->proposals_allowed ?: 1 }}</dd></div>
                <div class="min-w-0"><dt class="text-[12.5px] text-muted-foreground">Junior member</dt><dd class="text-sm font-medium">{{ $call->junior_max_years ? 'Required: under ' . $call->junior_max_years . ' years at NIMR' : 'Not required' }}</dd></div>
            </dl>
        </x-card>

        <x-card title="Interest so far">
            <div class="grid grid-cols-2 gap-3">
                <div class="flex flex-col gap-1 rounded-xl border border-review-line bg-violet-50 px-4 py-3.5">
                    <span class="text-[12.5px] text-muted-foreground">Interested</span>
                    <span class="text-xl font-semibold tabular-nums">{{ $seesInterests ? $call->interests->count() : $call->interests()->count() }}</span>
                </div>
                <div class="flex flex-col gap-1 rounded-xl border border-review-line bg-violet-50 px-4 py-3.5">
                    <span class="text-[12.5px] text-muted-foreground">Proposals</span>
                    <span class="text-xl font-semibold tabular-nums">{{ $call->proposals->count() }}</span>
                </div>
            </div>
            @if($call->proposals->isNotEmpty())
                <a href="{{ route('proposals.index', ['funding_call_id' => $call->id]) }}" class="mt-3 inline-block text-[13px] text-primary hover:underline">See the {{ $call->proposals->count() }} {{ Str::plural('proposal', $call->proposals->count()) }}</a>
            @endif
        </x-card>
    </div>
</div>
@endsection
