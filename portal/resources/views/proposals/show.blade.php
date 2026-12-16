@extends('layouts.app')

{{--
    A proposal to a donor, from the owner's external grant pages design ("Proposal"), with the
    coordinator-hub flow the owner set on 14 Dec 2026. The lead PI chooses the team, uploads
    versions and sends the proposal to GMU. The GMU coordinator names two reviewers (16 Dec 2026),
    reads their comments first and forwards them to the PI with her note, and sends a fully
    reviewed proposal to the DRCP; the DRCP's clearance goes straight to the Director General;
    a return from either comes back to the coordinator. The team reads only what she forwarded.
    New parts follow the page's existing style until the owner sends a design for them.
--}}

@php
    use App\Support\DonorLook;
    use App\Models\ProposalReviewEntry as Entry;
    $user = auth()->user();
    $call = $proposal->fundingCall;
    [$stLabel, $stTone] = DonorLook::proposalStage($proposal);
    $done = DonorLook::reviewsDone($proposal);
    $awaiting = $awaitingApproval;
    $complete = $done === count(App\Models\Proposal::TRACKS);
    $isLead = $proposal->lead_pi_id === $user->id;
    $isCoordinator = $user->can('coordinate', $proposal);
    $canPrepare = $user->can('prepare', $proposal);
    $canEdit = $user->can('update', $proposal);
    $withTeam = $proposal->isWithTeam();
    $withGmu = $proposal->isWithGmu();
    $unforwarded = $proposal->reviewEntries->whereNull('proposal_forward_id')->sortBy('id');
    $junior = $proposal->juniorRule();
    $round = (int) $proposal->review_round;
    $action = 'inline-flex h-8 items-center justify-center gap-1.5 whitespace-nowrap rounded-md px-3 text-[13px] font-medium text-white shadow-xs disabled:opacity-50 ' . DonorLook::action($user);
    $amount = $proposal->requested_budget !== null ? DonorLook::money($proposal->requested_budget, $proposal->currency) : null;
    $approval = fn ($level) => $proposal->approvals->firstWhere('level', $level);
    $decisions = [
        'approved'       => ['Supports', 'ok'],
        'needs_revision' => ['Asks for changes', 'warn'],
        'rejected'       => ['Does not support', 'danger'],
        'in_progress'    => ['In progress', 'neutral'],
        'pending'        => ['Not started', 'neutral'],
    ];
    $roleOptions = App\Models\ProposalTeamMember::ROLES;
    $outsiders = $proposal->teamMembers->filter->isOutside()->values();
    $myRow = $proposal->teamMembers->firstWhere('user_id', $user->id);
    $checklist = $proposal->checklist();
    $missing = $proposal->missingForGmu();
    $size = fn ($bytes) => $bytes >= 1048576 ? round($bytes / 1048576, 1) . ' MB' : max(1, round($bytes / 1024)) . ' KB';
    $years = fn ($u) => ($s = $u?->serviceLength()) ? $s['years'] . ' ' . Str::plural('year', $s['years']) . ' at NIMR' : 'Years at NIMR not recorded';
    $pi = $proposal->leadPi?->name ?? 'the lead PI';
    $frozen = $proposal->isFrozen();
    $approver = $user->hasAnyRole(['drcp', 'dg']);
    $hasLetter = $proposal->documents->contains('document_type', 'letter_of_support');
    // A letter of intent, or NIMR's part in a partner bid: the coordinator's check only (the owner, 16 Dec 2026).
    $checkOnly = $proposal->checkedByGmuOnly();
    $loi = $proposal->atLetterOfIntent();
    $what = $loi ? 'the letter of intent' : 'NIMR’s part';
    $sendsTo = $call?->sendsTo() ?? 'the donor';
    $sendBy = $loi ? $call?->loi_deadline : $call?->deadline;

    // Whose turn it is, and the line everyone else reads.
    $turn = match (true) {
        $withTeam && $isLead => 'team',
        $isCoordinator && $checkOnly && $withGmu && $unforwarded->isEmpty() => 'check',
        $isCoordinator && ($unforwarded->isNotEmpty() || $withGmu || ($proposal->status === 'internal_review' && $complete)) => 'gmu',
        $awaiting === 'drcp' && $proposal->status === 'approved' && $canApproveDrcp => 'drcp',
        $awaiting === 'dg' && $proposal->status === 'approved' && $canApproveDg => 'dg',
        $frozen && ! $proposal->sent_to_pi_at && $canPrepare => 'handover',
        $canPrepare && $loi && $proposal->loi_sent_at && ! $proposal->loi_outcome => 'loi',
        $proposal->status === 'awarded' && $user->can('create', App\Models\Award::class) => 'awarded',
        default => null,
    };
    $wait = match (true) {
        $withTeam && $proposal->returned_at !== null => 'GMU has sent comments back. Waiting on the lead PI, ' . $pi . ', to revise and send it back to GMU.',
        $withTeam => 'The team is writing' . ($loi ? ' the letter of intent' : '') . '. Waiting on the lead PI, ' . $pi . ', to send it to GMU' . ($checkOnly ? '' : ' for review') . '.',
        $withGmu && $unforwarded->isNotEmpty() => (in_array($unforwarded->last()->source, ['drcp', 'dg'], true) ? 'Taken back from the ' . ($unforwarded->last()->source === 'dg' ? 'Director General' : 'DRCP') . ' with their concerns' : 'Reviews are in') . '. Waiting on the GMU coordinator to forward the comments to the team.',
        $withGmu && $checkOnly => 'With GMU. Waiting on the GMU coordinator to check ' . $what . '; once she clears it, it goes straight to ' . $pi . '.',
        $withGmu => 'With GMU. Waiting on the GMU coordinator to send it to the reviewers.',
        $proposal->status === 'internal_review' && $complete => 'Both reviews support it. Waiting on the GMU coordinator to send it to the DRCP.',
        $proposal->status === 'internal_review' => 'With the internal reviewers (round ' . max(1, $round) . '). ' . $done . ' of 2 support it. Their comments go to the GMU coordinator first.',
        $awaiting === 'drcp' => 'Waiting on the DRCP to approve it.',
        $awaiting === 'dg' => 'Approved by the DRCP. Waiting on the Director General to approve it, which signs NIMR’s letter of support.',
        $proposal->status === 'approved' && $proposal->gmu_checked_at && $proposal->sent_to_pi_at => 'Cleared by GMU and sent to ' . $pi . ' on ' . DonorLook::date($proposal->sent_to_pi_at) . '. The PI sends ' . $what . ' to ' . $sendsTo . ($sendBy ? ' by ' . DonorLook::date($sendBy) : '') . ', outside the portal.' . ($loi ? ' GMU then records the donor’s answer: a full proposal invited, or not.' : ''),
        $proposal->status === 'approved' && $proposal->sent_to_pi_at => 'Sent to ' . $pi . ' on ' . DonorLook::date($proposal->sent_to_pi_at) . ' with everything to apply. The PI applies to ' . ($call?->donor?->name ?? 'the donor') . ($call?->deadline ? ' by ' . DonorLook::date($call->deadline) : '') . ', outside the portal.',
        $proposal->status === 'approved' => 'Approved by the Director General; the versions are final. Waiting on the planning officer to upload the signed letter of support and send everything to ' . $pi . '.',
        $proposal->status === 'submitted' => 'Sent to ' . ($call?->donor?->name ?? 'the donor') . ($proposal->submitted_at ? ' on ' . DonorLook::date($proposal->submitted_at) : '') . '. Waiting on the donor’s decision; GMU records the outcome.',
        $proposal->status === 'awarded' => 'Awarded' . ($proposal->outcome_date ? ' on ' . DonorLook::date($proposal->outcome_date) : '') . '. ' . ($proposal->award ? 'The award is set up.' : 'GMU is setting up the award.'),
        $proposal->status === 'declined' && $proposal->loi_outcome === 'not_invited' => ($call?->donor?->name ?? 'The donor') . ' did not invite a full proposal' . ($proposal->loi_outcome_at ? ' (recorded ' . DonorLook::date($proposal->loi_outcome_at) . ')' : '') . '. The letter of intent stays here for the record.',
        $proposal->status === 'declined' => 'The donor did not fund this proposal' . ($proposal->outcome_date ? ' (decision ' . DonorLook::date($proposal->outcome_date) . ')' : '') . '. Donor feedback is in the outcome notes.',
        $proposal->status === 'withdrawn' => 'This proposal was withdrawn. It stays here for the record.',
        default => '',
    };

    // The steps to the Director General's approval, each done, current or still to come.
    $past = in_array($proposal->status, ['approved', 'submitted', 'awarded', 'declined'], true);
    $steps = [
        ['Team writes and sends to GMU', $withTeam ? ($proposal->returned_at ? 'Revising after comments' : 'Writing now') : ($round > 0 || $past ? 'Sent' : 'Waiting on GMU'), $withTeam ? 'now' : 'done'],
        ['Internal review', $complete ? 'Both reviews support it' : ($round ? 'Round ' . $round . ': ' . $done . ' of 2 support it' : 'The coordinator sends it'), $complete ? 'done' : ($proposal->status === 'internal_review' || $withGmu ? 'now' : 'later')],
        ['DRCP approval', $approval('drcp')?->status === 'approved' ? 'Approved ' . DonorLook::date($approval('drcp')->decided_at) : ($proposal->sent_to_drcp_at ? 'Sent by GMU ' . DonorLook::date($proposal->sent_to_drcp_at) : 'The coordinator sends it after review'), $approval('drcp')?->status === 'approved' ? 'done' : ($awaiting === 'drcp' && $proposal->status === 'approved' ? 'now' : 'later')],
        ['Director General approval and letter of support', $approval('dg')?->status === 'approved' ? 'Approved ' . DonorLook::date($approval('dg')->decided_at) . ($approval('dg')->letter_of_support_issued ? ' · letter signed' : '') : 'Straight after the DRCP approves it', $approval('dg')?->status === 'approved' ? 'done' : ($awaiting === 'dg' && $proposal->status === 'approved' ? 'now' : 'later')],
        ['Sent to the PI', $proposal->sent_to_pi_at ? DonorLook::date($proposal->sent_to_pi_at) . ' · the PI applies to the donor' : 'With the signed letter of support', $proposal->sent_to_pi_at ? 'done' : ($frozen ? 'now' : 'later')],
    ];
    if ($checkOnly) {
        $checked = $proposal->gmu_checked_at !== null;
        $steps = [
            $steps[0],
            ['The coordinator’s check', $checked ? 'Cleared ' . DonorLook::date($proposal->gmu_checked_at) : ($withGmu ? 'With her now' : 'After the PI sends it'), $checked ? 'done' : ($withGmu ? 'now' : 'later')],
            ['Sent to the PI', $proposal->sent_to_pi_at ? DonorLook::date($proposal->sent_to_pi_at) . ' · the PI sends it to ' . $sendsTo : 'As soon as she clears it', $proposal->sent_to_pi_at ? 'done' : 'later'],
        ];
        if ($loi) {
            $steps[] = ['The donor’s answer', match ($proposal->loi_outcome) { 'not_invited' => 'Not invited · ' . DonorLook::date($proposal->loi_outcome_at), default => 'A full proposal invited, or not' }, $proposal->loi_outcome ? 'done' : ($proposal->loi_sent_at ? 'now' : 'later')];
        }
    } elseif ($proposal->loi_outcome === 'invited') {
        array_unshift($steps, ['Letter of intent', 'Full proposal invited · ' . DonorLook::date($proposal->loi_outcome_at), 'done']);
    }
    $dot = ['done' => 'border-primary bg-primary', 'now' => 'border-warn bg-warn', 'later' => 'border-gray-300 bg-card'];
@endphp

@section('title', $proposal->title)
@section('context', 'Donor funding · ' . ($user->isGmuStaff() || $user->hasRole('research_scientist') ? 'Proposals' : 'My proposals') . ' · ' . $proposal->reference())
@section('band', DonorLook::band($user))

@section('content')
<header class="mb-[18px] flex flex-col gap-2">
    <div class="flex flex-wrap items-center gap-2">
        @if($call?->theme)<span class="inline-flex h-5 items-center rounded-md px-[7px] text-xs font-semibold {{ DonorLook::theme($call->theme) }}">{{ DonorLook::themeShort($call->theme) }}</span>@endif
        <span class="font-mono text-xs text-muted-foreground">{{ $proposal->reference() }}</span>
        <x-badge :tone="$stTone" dot>{{ $stLabel }}</x-badge>
        @if($round > 0)<span class="text-xs text-muted-foreground">Review round {{ $round }}</span>@endif
    </div>
    <div class="max-w-[820px]">
        <h1 class="text-[22px] font-semibold leading-[30px] tracking-tight">{{ $proposal->title }}</h1>
        <p class="text-[13.5px] text-muted-foreground">{{ collect(['Lead PI ' . ($proposal->leadPi?->name ?? 'not set'), $call?->donor?->name, $amount])->filter()->implode(' · ') }}</p>
    </div>
</header>

@if($turn)
    <div class="mb-[18px] flex flex-col gap-2.5">
        <div class="flex flex-wrap items-center gap-2">
            @switch($turn)
                @case('team')
                    <form method="POST" action="{{ route('proposals.ready', $proposal) }}" x-data x-on:submit="if (! confirm('Send this proposal to GMU? You can no longer change it until GMU hands it back.')) $event.preventDefault()">
                        @csrf
                        <button type="submit" class="{{ $action }}"><x-icon name="send" />Send to GMU for review</button>
                    </form>
                    @if($proposal->returned_at)<x-button href="#documents" icon="upload">Upload revised version</x-button>@endif
                    <x-button :href="route('proposals.edit', $proposal)" icon="pencil">Edit proposal</x-button>
                    @break
                @case('gmu')
                    @if($unforwarded->isNotEmpty())
                        <a href="#forward" class="{{ $action }}"><x-icon name="message-square" />Forward comments to the PI</a>
                    @endif
                    @if($withGmu && $unforwarded->isEmpty())
                        <a href="#reviewers" class="{{ $action }}"><x-icon name="users" />Name the reviewers</a>
                    @endif
                    @if($complete && ($proposal->status === 'internal_review' || $withGmu))
                        <form method="POST" action="{{ route('proposals.send-to-drcp', $proposal) }}">
                            @csrf
                            @if($unforwarded->isEmpty() && ! $withGmu)
                                <button type="submit" class="{{ $action }}"><x-icon name="send" />Send to the DRCP</button>
                            @else
                                <x-button type="submit" icon="send">Send to the DRCP</x-button>
                            @endif
                        </form>
                    @endif
                    @if($withGmu && $unforwarded->isEmpty())
                        <x-button href="#forward" icon="rotate-ccw">Send back to the PI</x-button>
                    @endif
                    @break
                @case('drcp')
                @case('dg')
                    <form method="POST" action="{{ route('proposals.approval', $proposal) }}" x-data x-on:submit="if (! confirm(@js($turn === 'dg' ? 'Approve this proposal? This signs NIMR’s letter of support, and the versions become final.' : 'Approve this proposal? It goes straight to the Director General.'))) $event.preventDefault()">
                        @csrf
                        <input type="hidden" name="level" value="{{ $turn }}">
                        <x-button type="submit" variant="pass" icon="check">Approve</x-button>
                    </form>
                    <x-button :href="route('proposal-approvals.index')" icon="layers">The whole call</x-button>
                    @break
                @case('check')
                    <form method="POST" action="{{ route('proposals.clear', $proposal) }}" x-data x-on:submit="if (! confirm(@js('Clear ' . $what . ' and send it to ' . $pi . '? The versions become final, and they get the pack by email.'))) $event.preventDefault()">
                        @csrf
                        <button type="submit" class="{{ $action }}"><x-icon name="check" />Clear and send to the PI</button>
                    </form>
                    <x-button href="#forward" icon="message-square">Send it back with a note</x-button>
                    @break
                @case('loi')
                    <form method="POST" action="{{ route('proposals.loi-answer', $proposal) }}" x-data x-on:submit="if (! confirm('Record that the donor invited a full proposal? The team is told to write it.')) $event.preventDefault()">
                        @csrf
                        <input type="hidden" name="answer" value="invited">
                        <x-button type="submit" variant="pass" icon="check">Full proposal invited</x-button>
                    </form>
                    <form method="POST" action="{{ route('proposals.loi-answer', $proposal) }}" x-data x-on:submit="if (! confirm('Record that the donor did not invite a full proposal? The team is told, and it ends here.')) $event.preventDefault()">
                        @csrf
                        <input type="hidden" name="answer" value="not_invited">
                        <x-button type="submit" variant="stop">Not invited</x-button>
                    </form>
                    @break
                @case('handover')
                    @if($hasLetter)
                        <form method="POST" action="{{ route('proposals.send-to-pi', $proposal) }}" x-data x-on:submit="if (! confirm(@js('Send ' . $pi . ' everything to apply with? They get an email with the pack.'))) $event.preventDefault()">
                            @csrf
                            <button type="submit" class="{{ $action }}"><x-icon name="send" />Send to the PI</button>
                        </form>
                    @else
                        <a href="#documents" class="{{ $action }}"><x-icon name="upload" />Upload the signed letter of support</a>
                    @endif
                    <x-button :href="route('proposals.pack', $proposal)" icon="download">Download the pack</x-button>
                    @break
                @case('awarded')
                    @if($proposal->award)
                        <x-button :href="route('awards.show', $proposal->award)" icon="award">Open the award</x-button>
                    @else
                        <a href="{{ route('awards.create', ['proposal_id' => $proposal->id]) }}" class="{{ $action }}">Set up the award</a>
                    @endif
                    @break
            @endswitch
        </div>
        @if($turn === 'team')
            <p class="text-[13px] text-muted-foreground">
                The GMU coordinator is told by email and names two reviewers: a scientist for the science and a finance officer for the budget. You can't change it while GMU and the reviewers have it.
                @if($junior['required'] && ! $junior['met']) <span class="font-medium text-warn-ink">First add a junior member: the call needs one with fewer than {{ $junior['years'] }} years at NIMR.</span>@endif
                @if($missing) <span class="font-medium text-warn-ink">First upload {{ strtolower(collect($missing)->join(', ', ' and ')) }}.</span>@endif
            </p>
        @elseif(in_array($turn, ['drcp', 'dg'], true))
            <p class="text-[13px] text-muted-foreground">{{ $turn === 'dg' ? 'Approving signs NIMR’s letter of support. The versions become final, and GMU sends the PI everything to apply with.' : 'Approving sends it straight to the Director General, who is told by email.' }} If you have concerns, raise them with the GMU coordinator: she can take it back and pass them to the team.</p>
        @elseif($turn === 'check')
            <p class="text-[13px] text-muted-foreground">{{ ucfirst($what) }} needs your check only: no reviews, DRCP or DG. Clearing makes the versions final and tells {{ $pi }} by email, with the pack to send to {{ $sendsTo }}{{ $sendBy ? ' by ' . DonorLook::date($sendBy) : '' }}. To ask for changes, send it back with a note.</p>
        @elseif($turn === 'loi')
            <p class="text-[13px] text-muted-foreground">When {{ $call?->donor?->name ?? 'the donor' }} answers the letter of intent, record it. Invited: the same PI and team write the full proposal{{ $call?->deadline ? ', due ' . DonorLook::date($call->deadline) : '' }}, through two reviews, the DRCP and the DG. Not invited: it ends here. The team is told either way.</p>
        @elseif($turn === 'handover')
            <p class="text-[13px] text-muted-foreground">{{ $hasLetter ? 'The signed letter of support is uploaded.' : 'First upload the signed letter of support under Proposal documents.' }} Sending tells {{ $pi }} by email that it is approved, with the pack to download: the final version of each document and the letter. Pre-award ends there; the PI applies to the donor outside the portal.</p>
        @elseif($turn === 'gmu')
            <p class="text-[13px] text-muted-foreground">
                {{ $wait }}
                @if($withGmu && $unforwarded->isEmpty()) Name a reviewer for each review still to support it, below. @endif
                @if($complete) Sending it to the DRCP asks them by email to clear it; their clearance goes straight to the Director General. @endif
            </p>
        @endif
    </div>
@else
    <div role="status" class="mb-[18px] flex flex-wrap items-start gap-2.5 rounded-[10px] bg-gray-100 px-3.5 py-2.5 text-[13.5px] text-gray-700">
        <x-icon name="info" class="mt-0.5 size-4" />
        <span class="min-w-0 flex-1">{{ $wait }}</span>
        @if($canEdit && $proposal->status === 'submitted')
            <a href="{{ route('proposals.edit', $proposal) }}" class="text-[13px] font-medium text-primary hover:underline">Record the outcome</a>
        @elseif($canEdit && ! $isLead)
            <a href="{{ route('proposals.edit', $proposal) }}" class="text-[13px] font-medium text-primary hover:underline">Edit proposal</a>
        @endif
    </div>
@endif

<div class="flex flex-wrap items-start gap-4">
    <div class="flex min-w-0 flex-[999_1_560px] flex-col gap-4">
        <x-card title="Abstract">
            @if($proposal->abstract)
                <p class="whitespace-pre-line text-sm leading-[22px] text-gray-700">{{ $proposal->abstract }}</p>
            @else
                <p class="text-sm text-muted-foreground">No abstract yet. {{ $canEdit ? 'Add it from Edit proposal.' : '' }}</p>
            @endif
            <dl class="mt-3.5 grid gap-x-4 gap-y-3.5 sm:grid-cols-3">
                <div class="min-w-0"><dt class="text-[12.5px] text-muted-foreground">Call</dt><dd class="text-sm font-medium">
                    @if($call)<a href="{{ route('calls.show', $call) }}" class="text-primary hover:underline">{{ $call->title }}</a>@else — @endif
                </dd></div>
                <div class="min-w-0"><dt class="text-[12.5px] text-muted-foreground">Donor</dt><dd class="text-sm font-medium">{{ $call?->donor?->name ?? '—' }}</dd></div>
                <div class="min-w-0"><dt class="text-[12.5px] text-muted-foreground">Amount requested</dt><dd class="font-mono text-sm">{{ $amount ?? '—' }}</dd></div>
                <div class="min-w-0"><dt class="text-[12.5px] text-muted-foreground">GMU officer</dt><dd class="text-sm font-medium">{{ $proposal->assignedOfficer?->name ?? 'Not assigned' }}</dd></div>
                <div class="min-w-0"><dt class="text-[12.5px] text-muted-foreground">Target submission</dt><dd class="text-sm font-medium">{{ DonorLook::date($proposal->target_submission_date) }}</dd></div>
                @if($proposal->submitted_at)
                    <div class="min-w-0"><dt class="text-[12.5px] text-muted-foreground">Submitted to donor</dt><dd class="text-sm font-medium">{{ DonorLook::date($proposal->submitted_at) }}</dd></div>
                @else
                    {{-- Pre-award ends when GMU sends the PI everything; the PI applies outside the portal. --}}
                    <div class="min-w-0"><dt class="text-[12.5px] text-muted-foreground">Sent to the PI</dt><dd class="text-sm font-medium">{!! $proposal->sent_to_pi_at ? e(DonorLook::date($proposal->sent_to_pi_at)) : '<span class="text-muted-foreground">Not yet</span>' !!}</dd></div>
                @endif
            </dl>
            @if($proposal->outcome_notes)
                <div class="mt-3.5 rounded-lg bg-muted px-3 py-2.5 text-[13.5px]"><span class="text-muted-foreground">Outcome notes:</span> {{ $proposal->outcome_notes }}</div>
            @endif
        </x-card>

        {{-- The team: the lead PI chooses freely; those interested in the call come first. --}}
        <x-card title="Research team" flush id="team"
            :description="$canTeam ? 'Choose your team from all staff. Those interested in this call are listed first, with what they wrote.' : null">
            @if($canTeam)
                <x-slot:actions>
                    <x-button variant="ghost" icon="user-plus" x-data x-on:click="$dispatch('toggle-add-team')">Add colleagues</x-button>
                </x-slot:actions>
            @endif

            @if(($isLead || $user->isGmuStaff()) && ($proposal->team_note || $isCoordinator))
                <div class="border-b border-border px-4 py-3" x-data="{ editing: false }">
                    @if($proposal->team_note)
                        <div class="flex items-start gap-2.5 rounded-lg bg-sky-50 px-3 py-2.5 text-[13.5px] text-gray-700">
                            <x-icon name="message-square" class="mt-0.5 size-4 text-sky-700" />
                            <div class="min-w-0 flex-1">
                                <p class="text-[12.5px] text-muted-foreground">Note from GMU on the team · {{ $proposal->teamNoteBy?->name ?? 'GMU' }} · {{ DonorLook::date($proposal->team_note_at) }}</p>
                                <p class="whitespace-pre-line">{{ $proposal->team_note }}</p>
                            </div>
                            @if($isCoordinator && ! $frozen)<button type="button" class="text-[13px] text-primary hover:underline" x-on:click="editing = ! editing">Change</button>@endif
                        </div>
                    @elseif($isCoordinator && ! $frozen)
                        <button type="button" class="text-[13px] font-medium text-primary hover:underline" x-on:click="editing = ! editing">Write a note to the PI about the team</button>
                    @endif
                    @if($isCoordinator)
                        <form x-cloak x-show="editing" method="POST" action="{{ route('proposals.team-note', $proposal) }}" class="mt-3 space-y-3">
                            @csrf
                            <x-field label="Note to {{ $pi }}" name="team_note" help="A suggestion, for example someone already stretched across proposals. Only the PI and GMU read it; the PI is told by email. Leave it empty to remove the note.">
                                <textarea id="team_note" name="team_note" rows="2" class="textarea" maxlength="2000">{{ old('team_note', $proposal->team_note) }}</textarea>
                            </x-field>
                            <div class="flex justify-end"><x-button type="submit" variant="primary" icon="send">Send note to the PI</x-button></div>
                        </form>
                    @endif
                </div>
            @endif

            @if($junior['required'])
                <div class="flex flex-wrap items-center gap-2 border-b border-border px-4 py-2.5 text-[13px]">
                    @if($junior['met'])
                        <x-badge tone="ok" dot>Junior member on the team</x-badge>
                        <span class="text-gray-700">{{ $junior['juniors']->map(fn ($m) => $m->user->name . ' (' . $years($m->user) . ')')->implode(', ') }}</span>
                    @else
                        <x-badge tone="warn" dot>Junior member needed</x-badge>
                        <span class="text-gray-700">The call needs a team member with fewer than {{ $junior['years'] }} years at NIMR. The proposal can't go to GMU until one is on the team.</span>
                    @endif
                </div>
            @endif

            <div class="overflow-x-auto">
                <table class="data-table min-w-[560px]">
                    <thead><tr><th class="w-[44%]">Member</th><th class="w-[20%]">Role</th><th class="w-[30%]">At NIMR</th>@if($canTeam)<th class="w-10"><span class="sr-only">Remove</span></th>@endif</tr></thead>
                    <tbody>
                        @if($proposal->leadPi)
                            <tr>
                                <td><div class="flex min-w-0 flex-col"><span class="font-medium">{{ $proposal->leadPi->name }}</span><span class="text-[12.5px] text-muted-foreground">{{ collect([$proposal->leadPi->designation, $proposal->leadPi->research_center])->filter()->implode(' · ') ?: $proposal->leadPi->email }}</span></div></td>
                                <td>Lead PI</td>
                                <td class="text-[13px] text-gray-700">{{ $years($proposal->leadPi) }}</td>
                                @if($canTeam)<td></td>@endif
                            </tr>
                        @endif
                        @foreach($proposal->teamMembers->sortBy(fn ($m) => [array_search($m->role, array_keys($roleOptions)), $m->isOutside() ? 1 : 0]) as $member)
                            @php $isJunior = $junior['juniors']->contains('id', $member->id); $papers = $proposal->documents->where('proposal_team_member_id', $member->id); @endphp
                            <tr>
                                <td><div class="flex min-w-0 flex-col">
                                    <span class="font-medium">{{ $member->name() }}</span>
                                    @if($member->isOutside())
                                        <span class="text-[12.5px] text-muted-foreground">{{ collect([$member->outside_institution, $member->outside_country, $member->outside_email])->filter()->implode(' · ') }}</span>
                                        <span class="text-[12.5px] {{ $papers->isEmpty() ? 'text-muted-foreground' : 'text-gray-700' }}">{{ $papers->isEmpty() ? 'No papers yet: the PI uploads their CV and letter of commitment' : $papers->unique('document_type')->map(fn ($d) => $documentTypes[$d->document_type] ?? 'Document')->implode(', ') . ' on file' }}</span>
                                    @else
                                        <span class="text-[12.5px] text-muted-foreground">{{ collect([$member->user?->designation, $member->user?->research_center])->filter()->implode(' · ') ?: $member->user?->email }}</span>
                                    @endif
                                </div></td>
                                <td>{{ $member->roleLabel() }}</td>
                                <td class="text-[13px] text-gray-700">
                                    @if($member->isOutside())<x-badge tone="neutral">Outside NIMR</x-badge>@else{{ $years($member->user) }}@if($isJunior) <x-badge tone="neutral">Junior</x-badge>@endif @endif
                                </td>
                                @if($canTeam)
                                    <td class="text-right">
                                        <form method="POST" action="{{ route('proposals.team.destroy', [$proposal, $member]) }}" x-data x-on:submit="if (! confirm('Remove {{ e($member->name()) }} from the team?')) $event.preventDefault()">
                                            @csrf @method('DELETE')
                                            <x-button type="submit" variant="ghost" size="icon-sm" icon="x" aria-label="Remove {{ $member->name() }}" />
                                        </form>
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            {{-- A member can step off while the team is writing; the PI and the coordinator are told. --}}
            @if($myRow && $withTeam && ! $canTeam)
                <div class="border-t border-border px-4 py-3" x-data="{ open: false }">
                    <button type="button" class="text-[13px] font-medium text-primary hover:underline" x-on:click="open = ! open">I can't take part: step off this team</button>
                    <form x-cloak x-show="open" method="POST" action="{{ route('proposals.team.leave', $proposal) }}" class="mt-3 space-y-3">
                        @csrf
                        <x-field label="Why (optional)" name="reason" help="Goes to {{ $pi }} and the GMU coordinator">
                            <textarea id="reason" name="reason" rows="2" class="textarea" maxlength="1000"></textarea>
                        </x-field>
                        <div class="flex justify-end"><x-button type="submit" icon="x">Step off the team</x-button></div>
                    </form>
                </div>
            @endif

            @if($canTeam)
                @php $interested = $candidates->filter(fn ($c) => $c['interest']); $others = $candidates->reject(fn ($c) => $c['interest']); @endphp
                <div x-data="{ open: {{ $errors->has('user_id') || $errors->has('role') || $errors->has('outside_name') || $proposal->teamMembers->isEmpty() ? 'true' : 'false' }} }" x-on:toggle-add-team.window="open = ! open" x-show="open" x-cloak class="border-t border-border bg-muted">
                    <p class="px-4 pt-3 text-[13px] font-semibold">Interested in this call</p>
                    @forelse($interested as $c)
                        <form method="POST" action="{{ route('proposals.team.store', $proposal) }}" class="flex flex-wrap items-start gap-3 border-b border-gray-100 px-4 py-2.5">
                            @csrf
                            <input type="hidden" name="user_id" value="{{ $c['user']->id }}">
                            <div class="flex min-w-0 flex-[1_1_320px] flex-col">
                                <span class="font-medium">{{ $c['user']->name }}@if($c['junior'] === true) <x-badge tone="neutral">Junior</x-badge>@endif</span>
                                <span class="text-[12.5px] text-muted-foreground">{{ collect([$c['user']->designation, $c['user']->research_center, $years($c['user']), $c['load'] ? 'on ' . $c['load'] . ' other live ' . Str::plural('proposal', $c['load']) : 'on no other live proposal'])->filter()->implode(' · ') }}</span>
                                <span class="mt-1 text-[13px] text-gray-700"><span class="text-muted-foreground">{{ $c['interest']->wouldLead() ? 'Wanted to lead it.' : 'Would join a team' . ($c['interest']->bringsText() ? ', bringing ' . strtolower($c['interest']->bringsText()) : '') . '.' }}</span> {{ $c['interest']->motivation }}</span>
                            </div>
                            <select name="role" class="select h-8 w-40 text-[13px]" aria-label="Role for {{ $c['user']->name }}">
                                @foreach($roleOptions as $key => $label)<option value="{{ $key }}" @selected($key === 'co_investigator')>{{ $label }}</option>@endforeach
                            </select>
                            <x-button type="submit" icon="plus">Add</x-button>
                        </form>
                    @empty
                        <p class="px-4 pb-3 pt-1 text-[13px] text-muted-foreground">Nobody else has said they are interested in this call yet.</p>
                    @endforelse
                    @if($others->isNotEmpty())
                        <form method="POST" action="{{ route('proposals.team.store', $proposal) }}" class="flex flex-wrap items-end gap-3 px-4 py-3">
                            @csrf
                            <x-field label="Any other staff" name="user_id" class="min-w-0 flex-[1_1_320px]" help="Finance and other office staff can join too">
                                <select id="user_id" name="user_id" class="select" required>
                                    @foreach($others as $c)
                                        <option value="{{ $c['user']->id }}">{{ collect([$c['user']->name, $c['user']->designation ?: $c['user']->role?->display_name, $c['junior'] === true ? 'junior' : null, $c['load'] ? 'on ' . $c['load'] . ' other ' . Str::plural('proposal', $c['load']) : null])->filter()->implode(' · ') }}</option>
                                    @endforeach
                                </select>
                            </x-field>
                            <x-field label="Role" name="role" class="w-44">
                                <select id="role" name="role" class="select" required>
                                    @foreach($roleOptions as $key => $label)<option value="{{ $key }}" @selected($key === 'co_investigator')>{{ $label }}</option>@endforeach
                                </select>
                            </x-field>
                            <x-button type="submit" icon="plus">Add to the team</x-button>
                        </form>
                    @endif
                    <p class="px-4 pb-3 text-[12.5px] text-muted-foreground">Each colleague you add is told by email and can step off; the GMU coordinator sees the change. A Co-PI leads with you: nobody can be PI or Co-PI on two proposals for the same call.</p>

                    {{-- Outside NIMR: listed only, no sign-in for now (the owner, 16 Dec 2026). --}}
                    <form method="POST" action="{{ route('proposals.team.outside', $proposal) }}" class="border-t border-border px-4 py-3" x-data="{ open: {{ $errors->has('outside_name') || $errors->has('outside_institution') || $errors->has('outside_country') ? 'true' : 'false' }} }">
                        @csrf
                        <button type="button" class="text-[13px] font-semibold" x-on:click="open = ! open" x-bind:aria-expanded="open">Someone outside NIMR <span class="font-normal text-primary" x-text="open ? 'Hide' : 'List them'">List them</span></button>
                        <div x-cloak x-show="open" class="mt-3 grid gap-3 sm:grid-cols-2">
                            <x-field label="Name" name="outside_name" required><input id="outside_name" name="outside_name" class="input" maxlength="255" value="{{ old('outside_name') }}"></x-field>
                            <x-field label="Institution" name="outside_institution" required><input id="outside_institution" name="outside_institution" class="input" maxlength="255" value="{{ old('outside_institution') }}"></x-field>
                            <x-field label="Country" name="outside_country" required><input id="outside_country" name="outside_country" class="input" maxlength="100" value="{{ old('outside_country') }}"></x-field>
                            <x-field label="Email" name="outside_email"><input id="outside_email" type="email" name="outside_email" class="input" maxlength="255" value="{{ old('outside_email') }}"></x-field>
                            <x-field label="Role" name="role">
                                <select name="role" class="select">
                                    @foreach(collect($roleOptions)->except('co_pi') as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach
                                </select>
                            </x-field>
                            <div class="flex flex-wrap items-center justify-between gap-3 sm:col-span-2">
                                <p class="text-[12.5px] text-muted-foreground">They don't sign in. You upload their CV and letter of commitment under Proposal documents.</p>
                                <x-button type="submit" icon="plus">List on the team</x-button>
                            </div>
                        </div>
                    </form>
                </div>
            @endif
        </x-card>

        {{-- Versions: numbered per document type; a version sent to review is kept for good. --}}
        <x-card title="Proposal documents" description="Every upload is a numbered version. A version sent to review stays for the record." flush id="documents">
            @if($canManage)
                <x-slot:actions>
                    <div x-data="{ open: {{ $errors->has('file') || $errors->has('title') || $errors->has('document_type') || $errors->has('change_note') ? 'true' : 'false' }} }" class="relative">
                        <x-button variant="ghost" icon="upload" x-on:click="open = ! open">Upload a version</x-button>
                        <form x-cloak x-show="open" x-on:click.outside="open = false" method="POST" action="{{ route('proposals.documents.store', $proposal) }}" enctype="multipart/form-data"
                              class="absolute right-0 top-9 z-20 w-80 space-y-3 rounded-lg border border-border bg-card p-3 shadow-pop">
                            @csrf
                            <x-field label="Title" name="title"><input id="title" name="title" class="input" required maxlength="255" value="{{ old('title') }}"></x-field>
                            <x-field label="Type" name="document_type" help="A file of the same type becomes its next version">
                                <select id="document_type" name="document_type" class="select" required>
                                    @foreach($frozen ? ['letter_of_support' => $documentTypes['letter_of_support']] : $documentTypes as $key => $label)<option value="{{ $key }}" @selected(old('document_type') === $key)>{{ $label }}</option>@endforeach
                                </select>
                            </x-field>
                            @if($outsiders->isNotEmpty())
                                <x-field label="Whose paper" name="proposal_team_member_id" help="For someone outside NIMR: their CV, letter of commitment or budget part">
                                    <select id="proposal_team_member_id" name="proposal_team_member_id" class="select">
                                        <option value="">The proposal itself</option>
                                        @foreach($outsiders as $o)<option value="{{ $o->id }}" @selected((string) old('proposal_team_member_id') === (string) $o->id)>{{ $o->outside_name }}, {{ $o->outside_institution }}</option>@endforeach
                                    </select>
                                </x-field>
                            @endif
                            <x-field label="What changed" name="change_note" help="Needed from version 2: what you changed, and in answer to which comments">
                                <textarea id="change_note" name="change_note" rows="2" class="textarea" maxlength="2000">{{ old('change_note') }}</textarea>
                            </x-field>
                            <x-field label="File" name="file"><input id="file" type="file" name="file" class="input py-1.5 text-[13px]" required></x-field>
                            <x-button type="submit" variant="primary" class="w-full">Upload</x-button>
                        </form>
                    </div>
                </x-slot:actions>
            @endif
            @if($frozen)
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-border px-4 py-2.5 text-[13px]">
                    <span class="inline-flex items-center gap-1.5 text-gray-700"><x-icon name="lock" class="size-3.5" />Final: the versions {{ $proposal->gmu_checked_at ? 'the GMU coordinator cleared' : 'the Director General approved' }}{{ $proposal->sent_to_pi_at ? ', sent to the PI' : '' }}.</span>
                    <a href="{{ route('proposals.pack', $proposal) }}" class="inline-flex items-center gap-1.5 font-medium text-primary hover:underline"><x-icon name="download" class="size-3.5" />Download the pack</a>
                </div>
            @elseif($approver)
                <p class="border-b border-border px-4 py-2.5 text-[13px] text-muted-foreground">The latest version of each document.</p>
            @endif
            {{-- The documents the donor asks for (the owner, 16 Dec 2026): all are needed before the PI sends it to GMU. --}}
            @if($checklist && ! $frozen)
                <div class="flex flex-wrap items-center gap-x-4 gap-y-2 border-b border-border px-4 py-2.5 text-[13px]">
                    <span class="text-muted-foreground">The donor asks for</span>
                    @foreach($checklist as [$label, $have])
                        <span class="inline-flex items-center gap-1.5 {{ $have ? 'text-gray-700' : 'text-muted-foreground' }}">
                            <x-icon :name="$have ? 'check-circle' : 'circle'" class="size-3.5 {{ $have ? 'text-pass' : '' }}" />{{ $label }}
                        </span>
                    @endforeach
                </div>
            @endif
            @if($proposal->documents->isEmpty())
                <x-empty icon="file" compact>The proposal narrative, budget and letters appear here as the team uploads them, each with its version. Anyone on the team can upload.</x-empty>
            @else
                <div class="overflow-x-auto">
                    <table class="data-table min-w-[640px]">
                        <thead><tr><th class="w-[44%]">Document</th><th class="w-[10%]">Version</th><th class="w-[20%]">Uploaded</th><th class="w-[20%]">Review</th>@if($canManage)<th class="w-10"><span class="sr-only">Delete</span></th>@endif</tr></thead>
                        <tbody>
                            @foreach(($approver || $frozen ? $proposal->finalDocuments() : $proposal->documents)->sortBy([['document_type', 'asc'], ['version', 'desc']]) as $document)
                                <tr>
                                    <td><div class="flex min-w-0 flex-col">
                                        <a href="{{ route('proposals.documents.download', [$proposal, $document]) }}" class="font-medium text-foreground hover:text-primary">{{ $document->title }}</a>
                                        <span class="text-[12.5px] text-muted-foreground">{{ $documentTypes[$document->document_type] ?? 'Document' }}{{ $document->teamMember ? ' for ' . $document->teamMember->name() : '' }} · {{ strtoupper(pathinfo((string) $document->file_name, PATHINFO_EXTENSION)) }}{{ $document->file_size ? ' · ' . $size($document->file_size) : '' }}</span>
                                        @if($document->change_note)<span class="mt-1 text-[13px] text-gray-700"><span class="text-muted-foreground">What changed:</span> {{ $document->change_note }}</span>@endif
                                    </div></td>
                                    <td class="font-mono text-[12.5px]">v{{ $document->version }}</td>
                                    <td><div class="flex flex-col"><span>{{ $document->uploadedBy?->name ?? '—' }}</span><span class="text-[12.5px] text-muted-foreground">{{ DonorLook::date($document->created_at) }}</span></div></td>
                                    <td>@if($document->review_round === 0)<x-badge tone="neutral">Checked by GMU</x-badge>@elseif($document->wentToReview())<x-badge tone="review">Round {{ $document->review_round }}</x-badge>@else<x-badge tone="neutral">Draft, not sent</x-badge>@endif</td>
                                    @if($canManage)
                                        <td class="text-right">
                                            @can('deleteDocument', [$proposal, $document])
                                                <form method="POST" action="{{ route('proposals.documents.destroy', [$proposal, $document]) }}" x-data x-on:submit="if (! confirm('Delete this draft version?')) $event.preventDefault()">
                                                    @csrf @method('DELETE')
                                                    <x-button type="submit" variant="ghost" size="icon-sm" icon="trash" aria-label="Delete {{ $document->title }} v{{ $document->version }}" />
                                                </form>
                                            @endcan
                                        </td>
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-card>

        @if($seesReviews && ($round > 0 || $withGmu) && ! $checkOnly)
            <x-card title="Internal review" id="reviewers" flush
                :description="$withGmu && $unforwarded->isEmpty() ? 'Name one reviewer for each review still to support it: a scientist for the technical review, a finance officer for the budget. Nobody on the team.' : 'Two reviews' . ($round ? ', round ' . $round : '') . '. Each reviewer sees only their own; their comments reach the GMU coordinator first.'">
                @if($isCoordinator && $withGmu && $unforwarded->isEmpty())
                    @php $toAsk = collect(App\Models\Proposal::TRACKS)->reject(fn ($l, $t) => $proposal->reviews->firstWhere('review_type', $t)?->status === 'approved'); @endphp
                    <form method="POST" action="{{ route('proposals.send-to-reviewers', $proposal) }}" class="space-y-4 p-4">
                        @csrf
                        <div class="grid gap-4 sm:grid-cols-2">
                            @foreach(App\Models\Proposal::TRACKS as $t => $label)
                                @php $was = $proposal->reviews->firstWhere('review_type', $t); @endphp
                                @if($toAsk->has($t))
                                    <x-field :label="$label" :name="'reviewers.' . $t" required :help="$t === 'budget' ? 'Finance officers' : 'Staff and research scientists'">
                                        <select id="reviewers-{{ $t }}" name="reviewers[{{ $t }}]" class="select" required>
                                            <option value="">Choose a reviewer</option>
                                            @foreach($reviewerChoices[$t] ?? [] as $person)
                                                <option value="{{ $person->id }}" @selected((int) old('reviewers.' . $t, $was?->reviewer_id) === $person->id)>{{ collect([$person->name, $person->research_center])->filter()->implode(' · ') }}</option>
                                            @endforeach
                                        </select>
                                    </x-field>
                                @else
                                    <div class="flex flex-col gap-1">
                                        <span class="label">{{ $label }}</span>
                                        <p class="flex items-center gap-1.5 text-[13.5px]"><x-icon name="check-circle" class="size-4 text-pass" />Supports it{{ $was?->reviewer ? ': ' . $was->reviewer->name : '' }}. Not asked again.</p>
                                    </div>
                                @endif
                            @endforeach
                        </div>
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <p class="text-[13px] text-muted-foreground">Due by the end of <span class="font-medium text-foreground">{{ \Illuminate\Support\Carbon::parse($reviewDue)->format('j M Y') }}</span>: the first 60% of the time to the call's review date, the rest for the team's revision. Each reviewer is told by email. This starts round {{ $round + 1 }}, and every version uploaded so far is kept for the record.</p>
                            <button type="submit" class="{{ $action }}"><x-icon name="send" />Send to the reviewers</button>
                        </div>
                    </form>
                @endif
                @if($round > 0)
                    <div class="overflow-x-auto {{ $isCoordinator && $withGmu && $unforwarded->isEmpty() ? 'border-t border-border' : '' }}">
                        <table class="data-table min-w-[640px]">
                            <thead><tr><th class="w-[18%]">Review</th><th class="w-[24%]">Reviewer</th><th class="w-[16%]">Due</th><th class="w-[16%]">Decision</th><th>Comments</th></tr></thead>
                            <tbody>
                                @foreach(App\Models\Proposal::TRACKS as $t => $label)
                                    @php $review = $proposal->reviews->firstWhere('review_type', $t); [$dLabel, $dTone] = $decisions[$review?->status ?? 'pending'] ?? $decisions['pending']; $late = $review?->isLate(); @endphp
                                    <tr>
                                        <td>{{ $label }}</td>
                                        <td>
                                            @if($review?->reviewer)
                                                {{ $review->reviewer->name }}
                                            @else
                                                <span class="font-medium text-warn-ink">No reviewer</span>
                                                @if($review?->declined_reason)<span class="block text-[12.5px] text-muted-foreground">Can't review · {{ $review->declined_reason }}</span>@endif
                                            @endif
                                            @if($isCoordinator && $proposal->status === 'internal_review' && $review && $review->status !== 'approved')
                                                <form method="POST" action="{{ route('proposals.assign-reviewer', $proposal) }}" x-data="{ open: {{ $review->reviewer ? 'false' : 'true' }} }" class="mt-1.5">
                                                    @csrf
                                                    <input type="hidden" name="track" value="{{ $t }}">
                                                    <button type="button" x-show="! open" x-on:click="open = true" class="text-[12.5px] text-primary hover:underline">Change</button>
                                                    <div x-show="open" x-cloak class="flex items-center gap-1.5">
                                                        <select name="reviewer_id" class="select h-8 text-[13px]" required aria-label="Reviewer for the {{ strtolower($label) }}">
                                                            <option value="">Choose</option>
                                                            @foreach($reviewerChoices[$t] ?? [] as $person)
                                                                @continue($person->id === $review->reviewer_id)
                                                                <option value="{{ $person->id }}">{{ collect([$person->name, $person->research_center])->filter()->implode(' · ') }}</option>
                                                            @endforeach
                                                        </select>
                                                        <x-button type="submit" size="sm">Name</x-button>
                                                    </div>
                                                </form>
                                            @endif
                                        </td>
                                        <td class="{{ $late ? 'font-medium text-danger-ink' : '' }}">{{ $review?->due_on ? DonorLook::date($review->due_on) . ($late ? ' · late' : '') : '—' }}</td>
                                        <td><x-badge :tone="$dTone" dot>{{ $dLabel }}</x-badge></td>
                                        <td class="whitespace-pre-line text-gray-700">{{ $review?->comments ?: '—' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-card>
        @endif

        @if($seesReviews)
            {{-- The coordinator forwards comments, as written, with her cover note. --}}
            @if(($isCoordinator || $canPrepare) && ($unforwarded->isNotEmpty() || $withGmu))
                <x-card title="Forward to the PI" id="forward"
                    :description="! $isCoordinator ? 'The coordinator decides what goes to the PI. You can draft her cover note.' : ($unforwarded->isEmpty() ? 'If it is not ready for review, send it back to ' . $pi . ' with a note saying what to do.' : 'Tick the comments to send to ' . $pi . '. They go exactly as written, with your note. Hold any back by leaving it unticked.')">
                    @if($isCoordinator)
                        <form method="POST" action="{{ route('proposals.forward', $proposal) }}" class="space-y-3.5">
                            @csrf
                            @if($unforwarded->isNotEmpty())
                                <ul class="space-y-2">
                                    @foreach($unforwarded as $entry)
                                        @php [$eLabel, $eTone] = $entry->decisionLook(); @endphp
                                        <li class="flex items-start gap-3 rounded-lg border border-border px-3 py-2.5">
                                            <input type="checkbox" name="entries[]" value="{{ $entry->id }}" class="checkbox mt-0.5" checked aria-label="Forward the {{ strtolower($entry->sourceName()) }} comments">
                                            <div class="min-w-0 flex-1">
                                                <div class="flex flex-wrap items-center gap-2 text-[13px]">
                                                    <span class="font-medium">{{ $entry->sourceName() }}</span>
                                                    <x-badge :tone="$eTone" dot>{{ $eLabel }}</x-badge>
                                                    <span class="text-muted-foreground">{{ $entry->author?->name }} · round {{ $entry->round }} · {{ DonorLook::date($entry->created_at) }}</span>
                                                </div>
                                                <p class="mt-1 whitespace-pre-line text-[13.5px] text-gray-700">{{ $entry->comments ?: 'No comments written.' }}</p>
                                            </div>
                                        </li>
                                    @endforeach
                                </ul>
                            @endif
                            <x-field label="Your note to {{ $pi }}" name="note" :help="$proposal->forward_draft ? 'Drafted by ' . ($proposal->forwardDraftBy?->name ?? 'GMU') . '. Change it as you wish.' : 'What you want the team to do, and by when'">
                                <textarea id="note" name="note" rows="3" class="textarea" maxlength="3000">{{ old('note', $proposal->forward_draft) }}</textarea>
                            </x-field>
                            <div class="flex flex-wrap items-center justify-between gap-3">
                                <p class="text-[13px] text-muted-foreground">
                                    {{ $withGmu ? 'Sending hands the proposal back to the team to revise.' : 'If a comment you send asks for changes, the proposal goes back to the team to revise; comments that only support it leave the review running.' }}
                                    The PI is told by email.
                                </p>
                                <button type="submit" class="{{ $action }}"><x-icon name="send" />Send to the PI</button>
                            </div>
                        </form>
                    @else
                        @if($unforwarded->isNotEmpty())
                            <ul class="mb-3.5 space-y-2">
                                @foreach($unforwarded as $entry)
                                    @php [$eLabel, $eTone] = $entry->decisionLook(); @endphp
                                    <li class="rounded-lg border border-border px-3 py-2.5">
                                        <div class="flex flex-wrap items-center gap-2 text-[13px]"><span class="font-medium">{{ $entry->sourceName() }}</span><x-badge :tone="$eTone" dot>{{ $eLabel }}</x-badge></div>
                                        <p class="mt-1 whitespace-pre-line text-[13.5px] text-gray-700">{{ $entry->comments ?: 'No comments written.' }}</p>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                        <form method="POST" action="{{ route('proposals.forward-draft', $proposal) }}" class="space-y-3">
                            @csrf
                            <x-field label="Draft cover note for the coordinator" name="note">
                                <textarea id="note" name="note" rows="3" class="textarea" maxlength="3000">{{ old('note', $proposal->forward_draft) }}</textarea>
                            </x-field>
                            <div class="flex justify-end"><x-button type="submit" variant="primary" icon="save">Save draft for the coordinator</x-button></div>
                        </form>
                    @endif
                </x-card>
            @endif

            @php $history = $proposal->reviewEntries->sortByDesc('id')->groupBy('round'); @endphp
            @if($history->isNotEmpty())
                <x-card title="Review history" description="Every review and return, by round, and whether the team has it" flush>
                    @foreach($history as $r => $entries)
                        <div class="border-b border-gray-100 px-4 py-3 last:border-b-0">
                            <p class="mb-2 text-[12.5px] font-semibold uppercase tracking-wide text-muted-foreground">Round {{ $r }}</p>
                            <ul class="space-y-2.5">
                                @foreach($entries as $entry)
                                    @php [$eLabel, $eTone] = $entry->decisionLook(); @endphp
                                    <li>
                                        <div class="flex flex-wrap items-center gap-2 text-[13px]">
                                            <span class="font-medium">{{ $entry->sourceName() }}</span>
                                            <x-badge :tone="$eTone" dot>{{ $eLabel }}</x-badge>
                                            <span class="text-muted-foreground">{{ $entry->author?->name }} · {{ DonorLook::date($entry->created_at) }}</span>
                                            <span class="text-muted-foreground">·</span>
                                            <span class="{{ $entry->proposal_forward_id ? 'text-muted-foreground' : 'font-medium text-warn-ink' }}">{{ $entry->proposal_forward_id ? 'Forwarded to the PI ' . DonorLook::date($entry->forward?->created_at) : 'Not forwarded yet' }}</span>
                                        </div>
                                        @if($entry->comments)<p class="mt-0.5 whitespace-pre-line text-[13.5px] text-gray-700">{{ $entry->comments }}</p>@endif
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endforeach
                </x-card>
            @endif
        @endif

        {{-- What the coordinator sent the team: the only way comments reach them. --}}
        @if($onTeam || $user->isGmuStaff())
            <x-card :title="$onTeam && ! $user->isGmuStaff() ? 'Comments from GMU' : 'Comments sent to the PI'" flush
                description="Comments from the reviewers, the DRCP and the Director General reach the team through the GMU coordinator">
                @forelse($proposal->forwards->sortByDesc('id') as $forward)
                    <div class="border-b border-gray-100 px-4 py-3.5 last:border-b-0">
                        <div class="flex flex-wrap items-center gap-2 text-[13px]">
                            <span class="font-medium">{{ $forward->sentBy?->name ?? 'GMU' }}</span>
                            <span class="text-muted-foreground">{{ DonorLook::date($forward->created_at, true) }}</span>
                            @if($forward->sends_back)<x-badge tone="warn" dot>Changes requested</x-badge>@endif
                        </div>
                        @if($forward->note)<p class="mt-1.5 whitespace-pre-line text-[13.5px] text-gray-700">{{ $forward->note }}</p>@endif
                        @if($forward->entries->isNotEmpty())
                            <ul class="mt-2.5 space-y-2">
                                @foreach($forward->entries as $entry)
                                    @php [$eLabel, $eTone] = $entry->decisionLook(); @endphp
                                    <li class="rounded-lg bg-muted px-3 py-2.5">
                                        <div class="flex flex-wrap items-center gap-2 text-[13px]"><span class="font-medium">{{ $entry->sourceName() }}, round {{ $entry->round }}</span><x-badge :tone="$eTone" dot>{{ $eLabel }}</x-badge></div>
                                        @if($entry->comments)<p class="mt-1 whitespace-pre-line text-[13.5px] text-gray-700">{{ $entry->comments }}</p>@endif
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                @empty
                    <x-empty icon="message-square" compact>When the coordinator forwards comments from review, they appear here with her note, and the lead PI is told by email.</x-empty>
                @endforelse
            </x-card>
        @endif
    </div>

    <div class="flex min-w-0 flex-[1_1_340px] flex-col gap-4">
        <x-card title="Institutional approval">
            <ol>
                @foreach($steps as $i => [$name, $note, $state])
                    <li class="relative flex gap-3 pb-3.5">
                        @unless($loop->last)<span class="absolute bottom-[-6px] left-1.5 top-[18px] w-0.5 bg-gray-200" aria-hidden="true"></span>@endunless
                        <span class="mt-[3px] size-3.5 flex-none rounded-full border-2 {{ $dot[$state] }}" aria-hidden="true"></span>
                        <div class="flex flex-col"><span class="text-[13.5px] font-medium">{{ $name }}<span class="sr-only">: {{ ['done' => 'done', 'now' => 'current step', 'later' => 'to come'][$state] }}</span></span><span class="text-[12.5px] text-muted-foreground">{{ $note }}</span></div>
                    </li>
                @endforeach
            </ol>
            @if($seesReviews)
                @foreach(['drcp', 'dg'] as $level)
                    @if($approval($level)?->comments)
                        <p class="mt-1 rounded-lg bg-muted px-3 py-2 text-[13px]"><span class="text-muted-foreground">{{ $level === 'drcp' ? 'DRCP' : 'Director General' }}:</span> {{ $approval($level)->comments }}</p>
                    @endif
                @endforeach
            @endif
            @if($isCoordinator && $proposal->status === 'approved' && $awaiting)
                {{-- The DRCP and the DG raise concerns with her directly; she takes it back and forwards their words. --}}
                <div class="mt-2 border-t border-border pt-3" x-data="{ open: @js($errors->has('concerns')) }">
                    <button type="button" class="flex w-full items-center justify-between gap-2 text-left text-[13px] font-medium text-muted-foreground hover:text-foreground" x-on:click="open = ! open" :aria-expanded="open">
                        <span>Take it back from the {{ $awaiting === 'dg' ? 'Director General' : 'DRCP' }}</span><x-icon name="chevron-down" class="size-4 transition-transform" ::class="open && 'rotate-180'" />
                    </button>
                    <form method="POST" action="{{ route('proposals.take-back', $proposal) }}" class="mt-2.5 space-y-2.5" x-show="open" x-cloak>
                        @csrf
                        <x-field label="Their concerns" name="concerns" help="In their words. You forward them to the PI next, like a review.">
                            <textarea id="concerns" name="concerns" rows="3" class="textarea" required>{{ old('concerns') }}</textarea>
                        </x-field>
                        <div class="flex justify-end"><x-button type="submit" variant="caution" icon="rotate-ccw">Take it back</x-button></div>
                    </form>
                </div>
            @elseif($checkOnly)
                <p class="pt-1.5 text-[13px] text-muted-foreground">{{ ucfirst($what) }} needs the GMU coordinator’s check only. Once she clears it, it goes straight to the PI, who sends it to {{ $sendsTo }}.</p>
            @else
                <p class="pt-1.5 text-[13px] text-muted-foreground">The GMU coordinator sends it to the DRCP once both reviews support it. The DG’s approval signs NIMR’s letter of support; then GMU sends the PI everything to apply with.</p>
            @endif
        </x-card>

        <x-card title="Key dates">
            <dl class="grid gap-y-3.5">
                <div><dt class="text-[12.5px] text-muted-foreground">Registered</dt><dd class="text-sm font-medium">{{ DonorLook::date($proposal->created_at) }}</dd></div>
                {{-- The call's targets for the team's steps; a late first draft turns red. --}}
                @if($call?->team_due)<div><dt class="text-[12.5px] text-muted-foreground">Team chosen by</dt><dd class="text-sm font-medium">{{ DonorLook::date($call->team_due) }}</dd></div>@endif
                @if($call?->draft_due && (! $call->hasLetterOfIntent() || $loi))
                    <div><dt class="text-[12.5px] text-muted-foreground">{{ $loi ? 'Letter of intent with GMU by' : 'Draft with GMU by' }}</dt>
                        <dd class="text-sm font-medium {{ $proposal->draftIsLate() ? 'text-danger' : '' }}">{{ DonorLook::date($call->draft_due) }}@if($proposal->draftIsLate()) · late @elseif($withTeam && $proposal->review_round == 0) <span class="font-normal text-muted-foreground">({{ App\Support\Days::describe($call->draft_due) }})</span>@endif</dd></div>
                @endif
                @if($call?->loi_deadline)<div><dt class="text-[12.5px] text-muted-foreground">Donor's letter of intent deadline</dt><dd class="text-sm font-medium">{{ DonorLook::date($call->loi_deadline) }}</dd></div>@endif
                <div><dt class="text-[12.5px] text-muted-foreground">Donor's deadline</dt><dd class="text-sm font-medium">{{ DonorLook::date($call?->deadline) }}</dd></div>
                @if($proposal->sent_to_drcp_at)<div><dt class="text-[12.5px] text-muted-foreground">Sent to the DRCP</dt><dd class="text-sm font-medium">{{ DonorLook::date($proposal->sent_to_drcp_at) }}</dd></div>@endif
                @foreach(['drcp' => [$call?->drcp_due, 'DRCP approves by'], 'dg' => [$call?->dg_due, 'DG approves by']] as $lvl => [$when, $label])
                    @if($when)
                        @php $stepLate = $awaiting === $lvl && $proposal->status === 'approved' && now()->gt($when->copy()->endOfDay()); @endphp
                        <div><dt class="text-[12.5px] text-muted-foreground">{{ $label }}</dt><dd class="text-sm font-medium {{ $stepLate ? 'text-danger' : '' }}">{{ DonorLook::date($when) }}{{ $stepLate ? ' · late' : '' }}</dd></div>
                    @endif
                @endforeach
                @if($proposal->sent_to_pi_at)<div><dt class="text-[12.5px] text-muted-foreground">Sent to the PI</dt><dd class="text-sm font-medium">{{ DonorLook::date($proposal->sent_to_pi_at) }}{{ $proposal->sentToPiBy ? ' by ' . $proposal->sentToPiBy->name : '' }}</dd></div>@endif
                <div><dt class="text-[12.5px] text-muted-foreground">Last activity</dt><dd class="text-sm font-medium">{{ DonorLook::date($proposal->updated_at, true) }}</dd></div>
            </dl>
        </x-card>
    </div>
</div>
@endsection
