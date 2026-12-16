@extends('layouts.app')

{{--
    A funding call, from the owner's external grant pages design ("Call"). GMU edits it and
    the coordinator selects the PIs from those interested (one per proposal the call
    allows); staff read it, download the call document and say whether they would lead it as PI or
    join a team, until GMU's interest deadline. A call with a later opening date is held:
    GMU sees a banner saying when staff will be told. Once a call is past, a banner says
    what happens next.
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

@if($call->isNamed() && $seesInterests)
    <div role="status" class="mb-[18px] flex items-start gap-2.5 rounded-[10px] bg-gray-100 px-3.5 py-2.5 text-[13.5px] text-gray-700">
        <x-icon name="info" class="mt-0.5 size-4" />
        <span>The PI was named to GMU by the donor or a partner, so this call is not announced to staff. {{ $places > 0 ? 'Set the PI below; their proposal opens at the team step.' : 'Its PI is set and building the team.' }}</span>
    </div>
@elseif($call->status === 'open' && ! $call->isLive())
    <div role="status" class="mb-[18px] flex items-start gap-2.5 rounded-[10px] bg-gray-100 px-3.5 py-2.5 text-[13.5px] text-gray-700">
        <x-icon name="clock" class="mt-0.5 size-4" />
        <span>Held until {{ DonorLook::date($call->open_date) }}. Staff can't see this call yet; they see it, and are told by email, that morning.</span>
    </div>
@endif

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
            <x-card title="Express interest" :description="$call->interest_deadline ? 'Open until ' . DonorLook::date($call->interest_deadline) . ' (' . App\Support\Days::describe($call->interest_deadline) . '). The GMU coordinator reads every one before she selects the PI.' : 'The GMU coordinator reads every expression of interest before she selects the PI'">
                @if($userInterest)
                    <div class="mb-4 flex flex-wrap items-center gap-2 text-[13.5px] text-gray-700">
                        <x-badge tone="warn" dot>Waiting on GMU</x-badge>
                        You sent your interest on {{ DonorLook::date($userInterest->created_at) }}. You can still change what you wrote.
                    </div>
                @endif
                @php $capacity = old('capacity', $userInterest?->capacity); $brings = old('contributions', $userInterest?->contributions ?? []); @endphp
                <form method="POST" action="{{ route('calls.interest', $call) }}" x-data="{ capacity: {{ Js::from($capacity) }} }">
                    @csrf
                    <div class="grid gap-4">
                        <fieldset>
                            <legend class="label">How you would take part <span class="text-danger" aria-hidden="true">*</span></legend>
                            <div class="mt-1.5 grid gap-2 sm:grid-cols-2" x-on:change="capacity = $event.target.name === 'capacity' ? $event.target.value : capacity">
                                <x-choice name="capacity" value="lead" label="Lead it as PI" :checked="$capacity === 'lead'"
                                          :sub="$call->eligibility ? 'Check the donor\'s rules for the PI under Eligibility above.' : 'The coordinator selects the PI from those who would lead.'" />
                                <x-choice name="capacity" value="join" label="Join a team" :checked="$capacity === 'join'" sub="The PI selected sees you first when choosing their team." />
                            </div>
                            @error('capacity')<p class="error-text">{{ $message }}</p>@enderror
                        </fieldset>
                        <fieldset x-cloak x-show="capacity === 'join'">
                            <legend class="label">What you would bring <span class="text-danger" aria-hidden="true">*</span></legend>
                            <div class="mt-1.5 flex flex-wrap gap-x-5 gap-y-2">
                                @foreach(App\Models\CallInterest::CONTRIBUTIONS as $key => $what)
                                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="contributions[]" value="{{ $key }}" class="checkbox" @checked(in_array($key, (array) $brings, true))>{{ $what }}</label>
                                @endforeach
                            </div>
                            @error('contributions')<p class="error-text">{{ $message }}</p>@enderror
                        </fieldset>
                        <x-field label="Why this call fits your work" name="motivation" required help="At least 50 characters">
                            <textarea id="motivation" name="motivation" rows="3" class="textarea" required minlength="50">{{ old('motivation', $userInterest?->motivation) }}</textarea>
                        </x-field>
                        <x-field label="Relevant experience" name="relevant_experience" required help="Studies, grants or roles that show you can deliver">
                            <textarea id="relevant_experience" name="relevant_experience" rows="2" class="textarea" required minlength="30">{{ old('relevant_experience', $userInterest?->relevant_experience) }}</textarea>
                        </x-field>
                    </div>
                    <div class="flex flex-wrap items-center justify-between gap-3 pt-3.5">
                        <p class="text-[13px] text-muted-foreground">GMU is told by email. You can change what you wrote until interest closes.</p>
                        <button type="submit" class="{{ $action }}">{{ $userInterest ? 'Update my interest' : 'Send my interest' }}</button>
                    </div>
                </form>
            </x-card>
        @elseif(! $seesInterests && ! $userInterest && $user->isResearcher() && $call->isLive() && ! $call->interestOpen())
            <x-card title="Express interest">
                <p class="text-[13.5px] text-muted-foreground">Interest closed on {{ DonorLook::date($call->interest_deadline) }}. The GMU coordinator is selecting the PI from those who said they would lead it.</p>
            </x-card>
        @elseif(! $seesInterests && $userInterest)
            @php $mine = ['selected' => ['Selected to lead a proposal', 'ok'], 'not_selected' => ['Not selected this time', 'neutral']][$userInterest->status] ?? ['Waiting on GMU', 'warn']; $myProposal = $leads->get($user->id); @endphp
            <x-card title="Your interest">
                <div class="flex flex-wrap items-center gap-2 text-[13.5px] text-gray-700">
                    <x-badge :tone="$mine[1]" dot>{{ $mine[0] }}</x-badge>
                    You said you would {{ $userInterest->wouldLead() ? 'lead it as PI' : 'join a team' }}, on {{ DonorLook::date($userInterest->created_at) }}.
                    @if($userInterest->status === 'selected')
                        GMU selected you to lead NIMR's proposal{{ $userInterest->gmu_notes ? ': ' . $userInterest->gmu_notes : '.' }}
                        @if($myProposal)<a href="{{ route('proposals.show', $myProposal) }}" class="font-medium text-primary hover:underline">Open your proposal</a>@endif
                    @elseif(! $userInterest->wouldLead())
                        The PI selected sees you first when choosing their team.
                    @endif
                </div>
            </x-card>
        @endif

        @if($seesInterests && $call->isNamed())
            @php $named = $call->interests->where('status', 'selected'); @endphp
            <x-card title="Set the PI" flush :description="'The person the donor or partner named. The call allows ' . ($call->proposals_allowed ?: 1) . ' ' . Str::plural('proposal', $call->proposals_allowed ?: 1) . '; each PI leads one, builds the team and is told by email.'">
                @foreach($named as $interest)
                    @php $led = $leads->get($interest->user_id); @endphp
                    <div class="flex flex-wrap items-center gap-3 border-b border-gray-100 px-4 py-3">
                        <div class="flex min-w-0 flex-1 flex-col">
                            <span class="font-medium">{{ $interest->user?->name ?? 'Former staff member' }}</span>
                            <span class="text-[12.5px] text-muted-foreground">{{ $interest->pick_reason }} Recorded {{ DonorLook::date($interest->decided_at) }}.</span>
                        </div>
                        @if($led)<a href="{{ route('proposals.show', $led) }}" class="hover:underline"><x-badge tone="ok" dot>Leads {{ $led->reference() }}</x-badge></a>@endif
                    </div>
                @endforeach
                @if($canSelect && $places > 0)
                    <form method="POST" action="{{ route('calls.named-pi', $call) }}" class="grid gap-3 px-4 py-3.5 sm:grid-cols-2">
                        @csrf
                        <x-field label="Who was named" name="user_id" required>
                            <select id="user_id" name="user_id" class="select" required>
                                <option value="">Choose a member of staff</option>
                                @foreach($staff as $person)<option value="{{ $person->id }}" @selected((string) old('user_id') === (string) $person->id)>{{ $person->name }}{{ $person->research_center ? ' · ' . $person->research_center : '' }}</option>@endforeach
                            </select>
                        </x-field>
                        <x-field label="Named by" name="named_by" required help="The donor, or which partner. GMU, the DRCP and the DG read it.">
                            <input id="named_by" name="named_by" class="input" value="{{ old('named_by', $call->isPartner() ? $call->lead_institution : $call->donor?->name) }}" required maxlength="255">
                        </x-field>
                        <x-field label="Note to them" name="note" class="sm:col-span-2" help="Goes in their email">
                            <textarea id="note" name="note" rows="2" class="textarea" maxlength="2000">{{ old('note') }}</textarea>
                        </x-field>
                        <div class="flex justify-end sm:col-span-2"><button type="submit" class="{{ $action }}">Set the PI and tell them</button></div>
                    </form>
                @elseif($named->isEmpty())
                    <x-empty icon="users" compact>The GMU coordinator records the PI the donor or partner named.</x-empty>
                @endif
            </x-card>
        @elseif($seesInterests)
            @php
                $n = $call->interests->count(); $allowed = (int) ($call->proposals_allowed ?: 1);
                // Those who would lead first, then those who would join a team.
                $call->setRelation('interests', $call->interests->sortBy(fn ($i) => $i->wouldLead() ? 0 : 1)->values());
                $leaders = $call->interests->filter(fn ($i) => $i->status === 'pending' && $i->wouldLead())->count();
                $contested = $leaders > $places;
            @endphp
            <x-card title="Select the PI" flush
                :description="$n ? $n . ' ' . Str::plural('person', $n) . ' interested, ' . $call->interests->filter->wouldLead()->count() . ' to lead. The call allows ' . $allowed . ' ' . Str::plural('proposal', $allowed) . '; each PI selected leads one and is told by email. The others are not told and stay available for teams.' : 'Nobody has said they are interested yet.'">
                @if($n)
                    <form method="POST" action="{{ route('calls.select-team', $call) }}"
                          x-data="{ picked: {{ Js::from(array_map('strval', old('selected_user_ids', []))) }}, places: {{ $places }} }">
                        @csrf
                        <ul>
                            @foreach($call->interests as $interest)
                                @php $pending = $interest->status === 'pending'; $led = $leads->get($interest->user_id); @endphp
                                <li class="border-b border-gray-100 px-4 py-2.5" x-data="{ open: false }">
                                    <div class="flex items-center gap-3">
                                        @if($canSelect && $pending && $interest->wouldLead())
                                            <input type="checkbox" name="selected_user_ids[]" value="{{ $interest->user_id }}" x-model="picked"
                                                   x-bind:disabled="! picked.includes('{{ $interest->user_id }}') && picked.length >= places"
                                                   class="checkbox" aria-label="Select {{ $interest->user?->name }} as PI">
                                        @else
                                            <span class="size-4 flex-none" aria-hidden="true"></span>
                                        @endif
                                        <div class="flex min-w-0 flex-1 flex-col">
                                            <span class="font-medium">{{ $interest->user?->name ?? 'Former staff member' }}</span>
                                            <span class="text-[12.5px] text-muted-foreground">{{ $interest->wouldLead() ? 'Would lead it' : 'Would join a team' . ($interest->bringsText() ? ': ' . $interest->bringsText() : '') }}</span>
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
                                        @if($interest->pick_reason)<p><span class="text-muted-foreground">Why the coordinator chose them:</span> {{ $interest->pick_reason }}</p>@endif
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                        @if($canSelect && $places > 0 && $leaders > 0)
                            <div class="flex flex-col gap-3 px-4 py-3.5">
                                @if($contested)
                                    <x-field label="Why you chose them" name="pick_reason" required help="{{ $leaders }} people would lead and the call has {{ $places }} {{ Str::plural('place', $places) }}. GMU, the DRCP and the DG can read this; staff can't.">
                                        <textarea id="pick_reason" name="pick_reason" rows="2" class="textarea" required>{{ old('pick_reason') }}</textarea>
                                    </x-field>
                                @endif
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
                        @elseif($canSelect && $leaders === 0)
                            <p class="px-4 py-3.5 text-[13px] text-muted-foreground">Nobody waiting has said they would lead it. You can select a PI once someone does; those joining a team go to the PI.</p>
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
                <div class="min-w-0"><dt class="text-[12.5px] text-muted-foreground">Donor's deadline</dt><dd class="text-sm font-medium">{{ DonorLook::date($call->deadline) }}</dd></div>
                @if($call->hasLetterOfIntent())<div class="min-w-0"><dt class="text-[12.5px] text-muted-foreground">Letter of intent by</dt><dd class="text-sm font-medium">{{ DonorLook::date($call->loi_deadline) }}</dd></div>@endif
                @unless($call->isNamed())<div class="min-w-0"><dt class="text-[12.5px] text-muted-foreground">Interest closes</dt><dd class="text-sm font-medium">{{ $call->interest_deadline ? DonorLook::date($call->interest_deadline) : 'Not set' }}</dd></div>@endunless
                <div class="min-w-0"><dt class="text-[12.5px] text-muted-foreground">Who leads</dt><dd class="text-sm font-medium">{{ App\Models\FundingCall::PI_ROUTES[$call->pi_route] ?? 'Open to staff' }}</dd></div>
                <div class="min-w-0"><dt class="text-[12.5px] text-muted-foreground">NIMR’s role</dt><dd class="text-sm font-medium">{{ $call->isPartner() ? 'Partner' . ($call->lead_institution ? ' to ' . $call->lead_institution : '') : 'Leads the bid' }}</dd></div>
                <div class="min-w-0"><dt class="text-[12.5px] text-muted-foreground">Checks</dt><dd class="text-sm font-medium">{{ $call->isPartner() ? 'The coordinator’s check' : ($call->hasLetterOfIntent() ? 'Letter: the coordinator’s check; full proposal: reviews, DRCP, DG' : 'Two reviews, the DRCP and the DG') }}</dd></div>
                <div class="min-w-0"><dt class="text-[12.5px] text-muted-foreground">Estimated budget</dt><dd class="font-mono text-sm">{{ $call->estimated_budget !== null ? DonorLook::money($call->estimated_budget, $call->currency) : 'Not given' }}</dd></div>
                <div class="min-w-0"><dt class="text-[12.5px] text-muted-foreground">Donor</dt><dd class="text-sm font-medium">
                    @if($call->donor && $user->can('view', $call->donor))<a href="{{ route('donors.show', $call->donor) }}" class="text-primary hover:underline">{{ $call->donor->name }}</a>@else{{ $call->donor?->name ?? '—' }}@endif
                </dd></div>
                <div class="min-w-0"><dt class="text-[12.5px] text-muted-foreground">Solicitation number</dt><dd class="font-mono text-[13px]">{{ $call->solicitation_number ?: '—' }}</dd></div>
                <div class="min-w-0"><dt class="text-[12.5px] text-muted-foreground">Opens</dt><dd class="text-sm font-medium">{{ DonorLook::date($call->open_date) }}</dd></div>
                <div class="min-w-0"><dt class="text-[12.5px] text-muted-foreground">Origin</dt><dd class="text-sm font-medium">{{ DonorLook::origin($call->initiation_type) }}</dd></div>
                @if($call->link)<div class="col-span-2 min-w-0"><dt class="text-[12.5px] text-muted-foreground">Donor’s page</dt><dd class="truncate text-sm"><a href="{{ $call->link }}" target="_blank" rel="noopener" class="text-primary hover:underline">{{ $call->link }}</a></dd></div>@endif
                @if($seesInterests && $call->shared)<div class="col-span-2 min-w-0"><dt class="text-[12.5px] text-muted-foreground">Shared by {{ $call->shared->sharedBy?->name }} on {{ DonorLook::date($call->shared->created_at) }}</dt><dd class="text-[13.5px] text-gray-700">{{ $call->shared->why }}</dd></div>@endif
                <div class="min-w-0"><dt class="text-[12.5px] text-muted-foreground">Proposals NIMR may send</dt><dd class="font-mono text-sm">{{ $call->proposals_allowed ?: 1 }}</dd></div>
                <div class="col-span-2 min-w-0"><dt class="text-[12.5px] text-muted-foreground">Documents the donor asks for</dt><dd class="text-sm font-medium">{{ collect($call->requiredDocuments())->implode(', ') ?: 'The proposal' }}</dd></div>
                <div class="min-w-0"><dt class="text-[12.5px] text-muted-foreground">Junior member</dt><dd class="text-sm font-medium">{{ $call->junior_max_years ? 'Required: under ' . $call->junior_max_years . ' years at NIMR' : 'Not required' }}</dd></div>
            </dl>
        </x-card>

        {{-- A target date for every step, counted back from the donor's deadline (the owner, 16 Dec 2026). --}}
        <x-card title="Dates" description="Targets for every step, to the end of each day">
            <ol class="flex flex-col">
                @foreach($call->stepDates() as $field => [$label, $date])
                    @php $gone = $date && App\Support\Days::isPast($date); @endphp
                    <li class="flex items-center justify-between gap-3 border-b border-gray-100 py-2 text-[13.5px] last:border-0">
                        <span class="flex items-center gap-2 {{ $gone ? 'text-muted-foreground' : '' }}">
                            <span class="size-1.5 flex-none rounded-full {{ $gone ? 'bg-gray-300' : ($field === 'deadline' ? 'bg-foreground' : 'bg-primary') }}" aria-hidden="true"></span>
                            {{ $label }}
                        </span>
                        <span class="font-mono text-[12.5px] {{ $gone ? 'text-muted-foreground' : '' }}">{{ $date ? DonorLook::date($date) : '—' }}</span>
                    </li>
                @endforeach
            </ol>
        </x-card>

        @unless($call->isNamed())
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
        @endunless
    </div>
</div>
@endsection
