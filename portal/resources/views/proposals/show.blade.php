@extends('layouts.app')

{{--
    A proposal to a donor, from the owner's external grant pages design ("Proposal"). Who acts
    next depends on the stage: the team while it is written or revised, the three internal
    review tracks, then the DRCP and the Director General, then GMU, which records the
    submission to the donor and the outcome. Everyone else sees a banner saying whose turn it is.
--}}

@php
    use App\Support\DonorLook;
    $user = auth()->user();
    $call = $proposal->fundingCall;
    [$stLabel, $stTone] = DonorLook::proposalStage($proposal);
    $done = DonorLook::reviewsDone($proposal);
    $awaiting = DonorLook::awaiting($proposal);
    $sentBack = $stLabel === 'Revision requested';
    $canEdit = $user->can('update', $proposal);
    $action = 'inline-flex h-8 items-center justify-center gap-1.5 whitespace-nowrap rounded-md px-3 text-[13px] font-medium text-white shadow-xs ' . DonorLook::action($user);
    $amount = $proposal->requested_budget !== null ? DonorLook::money($proposal->requested_budget, $proposal->currency) : null;
    $approval = fn ($level) => $proposal->approvals->firstWhere('level', $level);
    $tracks = ['technical' => 'Technical', 'budget' => 'Budget', 'compliance' => 'Compliance'];
    $decisions = [
        'approved'       => ['Supports', 'ok'],
        'needs_revision' => ['Revise', 'warn'],
        'rejected'       => ['Does not support', 'danger'],
        'in_progress'    => ['In progress', 'neutral'],
        'pending'        => ['Not started', 'neutral'],
    ];
    $roles = ['lead_pi' => 'Lead PI', 'co_investigator' => 'Co-investigator', 'collaborator' => 'Collaborator'];
    $size = fn ($bytes) => $bytes >= 1048576 ? round($bytes / 1048576, 1) . ' MB' : max(1, round($bytes / 1024)) . ' KB';

    // Whose turn it is, and the line everyone else reads.
    $turn = match (true) {
        in_array($proposal->status, ['concept', 'under_development'], true) && $canEdit => 'team',
        $proposal->status === 'internal_review' && $canReview && $userReview?->status !== 'approved' => 'review',
        $awaiting === 'drcp' && $canApproveDrcp => 'drcp',
        $awaiting === 'dg' && $canApproveDg => 'dg',
        $proposal->status === 'approved' && $awaiting === null && $canEdit => 'cleared',
        $proposal->status === 'awarded' && $user->can('create', App\Models\Award::class) => 'awarded',
        default => null,
    };
    $wait = match (true) {
        $proposal->status === 'concept', $proposal->status === 'under_development' && ! $sentBack
            => 'The team is still writing. Reviewers, the DRCP and the DG can read it; actions open when it reaches them.',
        $sentBack => 'Changes were asked for. Waiting on the lead PI, ' . ($proposal->leadPi?->name ?? 'not set') . ', to upload a revised version.',
        $proposal->status === 'internal_review' => 'With internal reviewers. ' . $done . ' of 3 tracks are done.',
        $awaiting === 'drcp' => 'Waiting on the DRCP to clear it.',
        $awaiting === 'dg' => 'Waiting on the Director General to approve it and sign the letter of support.',
        $proposal->status === 'approved' => 'Cleared by the Director General. GMU records the date it goes to the donor.',
        $proposal->status === 'submitted' => 'Sent to ' . ($call?->donor?->name ?? 'the donor') . ($proposal->submitted_at ? ' on ' . DonorLook::date($proposal->submitted_at) : '') . '. Waiting on the donor’s decision; GMU records the outcome.',
        $proposal->status === 'awarded' => 'Awarded' . ($proposal->outcome_date ? ' on ' . DonorLook::date($proposal->outcome_date) : '') . '. ' . ($proposal->award ? 'The award is set up.' : 'GMU is setting up the award.'),
        $proposal->status === 'declined' => 'The donor did not fund this proposal' . ($proposal->outcome_date ? ' (decision ' . DonorLook::date($proposal->outcome_date) . ')' : '') . '. Donor feedback is in the outcome notes.',
        $proposal->status === 'withdrawn' => 'This proposal was withdrawn. It stays here for the record.',
        default => '',
    };

    // The four steps to the donor, each done, current or still to come.
    $steps = [
        ['Internal review', $done === 3 ? 'All 3 tracks support it' : $done . ' of 3 tracks done', $done === 3 ? 'done' : ($proposal->status === 'internal_review' ? 'now' : 'later')],
        ['DRCP clearance', $approval('drcp')?->status === 'approved' ? 'Cleared ' . DonorLook::date($approval('drcp')->decided_at) : 'After internal review', $approval('drcp')?->status === 'approved' ? 'done' : ($awaiting === 'drcp' ? 'now' : 'later')],
        ['Director General approval and letter of support', $approval('dg')?->status === 'approved' ? 'Approved ' . DonorLook::date($approval('dg')->decided_at) . ($approval('dg')->letter_of_support_issued ? ' · letter signed' : '') : 'After DRCP clearance', $approval('dg')?->status === 'approved' ? 'done' : ($awaiting === 'dg' ? 'now' : 'later')],
        ['Submit to donor', $proposal->submitted_at ? 'Sent ' . DonorLook::date($proposal->submitted_at) : (collect(['Target ' . DonorLook::date($proposal->target_submission_date) => $proposal->target_submission_date, 'deadline ' . DonorLook::date($call?->deadline) => $call?->deadline])->filter()->keys()->implode(' · ') ?: 'After DG approval'), ($proposal->submitted_at || in_array($proposal->status, ['submitted', 'awarded', 'declined'], true)) ? 'done' : (($proposal->status === 'approved' && $awaiting === null) ? 'now' : 'later')],
    ];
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
    </div>
    <div class="max-w-[820px]">
        <h1 class="text-[22px] font-semibold leading-[30px] tracking-tight">{{ $proposal->title }}</h1>
        <p class="text-[13.5px] text-muted-foreground">{{ collect(['Lead PI ' . ($proposal->leadPi?->name ?? 'not set'), $call?->donor?->name, $amount])->filter()->implode(' · ') }}</p>
    </div>
</header>

@if($turn)
    <div class="mb-[18px] flex flex-wrap gap-2">
        @switch($turn)
            @case('team')
                @if($sentBack && $canManage)<a href="#documents" class="{{ $action }}"><x-icon name="upload" />Upload revised version</a>@endif
                <x-button :href="route('proposals.edit', $proposal)" icon="pencil">Edit proposal</x-button>
                @break
            @case('review')
                <a href="#my-review" class="{{ $action }}">Submit my review</a>
                @break
            @case('drcp')
                <button type="submit" form="approval-form" name="status" value="approved" class="{{ $action }}">Clear for the Director General</button>
                <x-button type="submit" form="approval-form" name="status" value="returned">Return to the team</x-button>
                @break
            @case('dg')
                <button type="submit" form="approval-form" name="status" value="approved" class="{{ $action }}">Approve and sign letter of support</button>
                <x-button type="submit" form="approval-form" name="status" value="returned">Return to the team</x-button>
                @break
            @case('cleared')
                <a href="{{ route('proposals.edit', $proposal) }}" class="{{ $action }}">Record submission to donor</a>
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
@else
    <div role="status" class="mb-[18px] flex flex-wrap items-start gap-2.5 rounded-[10px] bg-gray-100 px-3.5 py-2.5 text-[13.5px] text-gray-700">
        <x-icon name="info" class="mt-0.5 size-4" />
        <span class="min-w-0 flex-1">{{ $wait }}</span>
        @if($canEdit && in_array($proposal->status, ['submitted', 'internal_review'], true))
            <a href="{{ route('proposals.edit', $proposal) }}" class="text-[13px] font-medium text-primary hover:underline">{{ $proposal->status === 'submitted' ? 'Record the outcome' : 'Edit proposal' }}</a>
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
                <div class="min-w-0"><dt class="text-[12.5px] text-muted-foreground">Submitted to donor</dt><dd class="text-sm font-medium">{!! $proposal->submitted_at ? e(DonorLook::date($proposal->submitted_at)) : '<span class="text-muted-foreground">Not yet</span>' !!}</dd></div>
            </dl>
            @if($proposal->outcome_notes)
                <div class="mt-3.5 rounded-lg bg-muted px-3 py-2.5 text-[13.5px]"><span class="text-muted-foreground">Outcome notes:</span> {{ $proposal->outcome_notes }}</div>
            @endif
        </x-card>

        <x-card title="Research team" flush>
            @if($canManage && $availableMembers->isNotEmpty())
                <x-slot:actions>
                    <div x-data="{ open: {{ $errors->has('user_id') || $errors->has('role') ? 'true' : 'false' }} }" class="relative">
                        <x-button variant="ghost" icon="plus" x-on:click="open = ! open">Add colleague</x-button>
                        <form x-cloak x-show="open" x-on:click.outside="open = false" method="POST" action="{{ route('proposals.team.store', $proposal) }}"
                              class="absolute right-0 top-9 z-20 w-72 space-y-3 rounded-lg border border-border bg-card p-3 shadow-pop">
                            @csrf
                            <x-field label="Colleague" name="user_id">
                                <select id="user_id" name="user_id" class="select" required>
                                    @foreach($availableMembers as $member)<option value="{{ $member->id }}">{{ $member->name }}</option>@endforeach
                                </select>
                            </x-field>
                            <x-field label="Role" name="role">
                                <select id="role" name="role" class="select" required>
                                    <option value="co_investigator">Co-investigator</option>
                                    <option value="collaborator">Collaborator</option>
                                </select>
                            </x-field>
                            <x-button type="submit" variant="primary" class="w-full">Add to the team</x-button>
                        </form>
                    </div>
                </x-slot:actions>
            @endif
            <div class="overflow-x-auto">
                <table class="data-table min-w-[560px]">
                    <thead><tr><th class="w-1/2">Colleague</th><th class="w-1/4">Role</th><th class="w-1/4">Centre</th>@if($canManage)<th class="w-10"><span class="sr-only">Remove</span></th>@endif</tr></thead>
                    <tbody>
                        @if($proposal->leadPi)
                            <tr>
                                <td><div class="flex min-w-0 flex-col"><span class="font-medium">{{ $proposal->leadPi->name }}</span><span class="text-[12.5px] text-muted-foreground">{{ $proposal->leadPi->email }}</span></div></td>
                                <td>Lead PI</td>
                                <td>{{ $proposal->leadPi->research_center ?? '—' }}</td>
                                @if($canManage)<td></td>@endif
                            </tr>
                        @endif
                        @foreach($proposal->teamMembers as $member)
                            <tr>
                                <td><div class="flex min-w-0 flex-col"><span class="font-medium">{{ $member->user?->name ?? 'Former staff member' }}</span><span class="text-[12.5px] text-muted-foreground">{{ $member->user?->designation ?? $member->user?->email }}</span></div></td>
                                <td>{{ $roles[$member->role] ?? ucfirst($member->role) }}</td>
                                <td>{{ $member->user?->research_center ?? '—' }}</td>
                                @if($canManage)
                                    <td class="text-right">
                                        <form method="POST" action="{{ route('proposals.team.destroy', [$proposal, $member]) }}" x-data x-on:submit="if (! confirm('Remove {{ e($member->user?->name) }} from the team?')) $event.preventDefault()">
                                            @csrf @method('DELETE')
                                            <x-button type="submit" variant="ghost" size="icon-sm" icon="x" aria-label="Remove {{ $member->user?->name }}" />
                                        </form>
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-card>

        <x-card title="Proposal documents" description="Older versions stay in the history" flush id="documents">
            @if($canManage)
                <x-slot:actions>
                    <div x-data="{ open: {{ $errors->has('file') || $errors->has('title') || $errors->has('document_type') ? 'true' : 'false' }} }" class="relative">
                        <x-button variant="ghost" icon="upload" x-on:click="open = ! open">Upload a version</x-button>
                        <form x-cloak x-show="open" x-on:click.outside="open = false" method="POST" action="{{ route('proposals.documents.store', $proposal) }}" enctype="multipart/form-data"
                              class="absolute right-0 top-9 z-20 w-80 space-y-3 rounded-lg border border-border bg-card p-3 shadow-pop">
                            @csrf
                            <x-field label="Title" name="title"><input id="title" name="title" class="input" required maxlength="255" value="{{ old('title') }}"></x-field>
                            <x-field label="Type" name="document_type" help="A file of the same type becomes its next version">
                                <select id="document_type" name="document_type" class="select" required>
                                    @foreach($documentTypes as $key => $label)<option value="{{ $key }}" @selected(old('document_type') === $key)>{{ $label }}</option>@endforeach
                                </select>
                            </x-field>
                            <x-field label="File" name="file"><input id="file" type="file" name="file" class="input py-1.5 text-[13px]" required></x-field>
                            <x-button type="submit" variant="primary" class="w-full">Upload</x-button>
                        </form>
                    </div>
                </x-slot:actions>
            @endif
            @if($proposal->documents->isEmpty())
                <x-empty icon="file" compact>The proposal narrative, budget and letters appear here as the team uploads them, each with its version.</x-empty>
            @else
                <div class="overflow-x-auto">
                    <table class="data-table min-w-[560px]">
                        <thead><tr><th class="w-[46%]">Document</th><th class="w-[12%]">Version</th><th class="w-[22%]">Uploaded by</th><th class="w-[20%]">Date</th>@if($canManage)<th class="w-10"><span class="sr-only">Remove</span></th>@endif</tr></thead>
                        <tbody>
                            @foreach($proposal->documents->sortByDesc('created_at') as $document)
                                <tr>
                                    <td><div class="flex min-w-0 flex-col">
                                        <a href="{{ route('proposals.documents.download', [$proposal, $document]) }}" class="font-medium text-foreground hover:text-primary">{{ $document->title }}</a>
                                        <span class="text-[12.5px] text-muted-foreground">{{ $documentTypes[$document->document_type] ?? 'Document' }} · {{ strtoupper(pathinfo((string) $document->file_name, PATHINFO_EXTENSION)) }}{{ $document->file_size ? ' · ' . $size($document->file_size) : '' }}</span>
                                    </div></td>
                                    <td class="font-mono text-[12.5px]">v{{ $document->version }}</td>
                                    <td>{{ $document->uploadedBy?->name ?? '—' }}</td>
                                    <td class="whitespace-nowrap">{{ DonorLook::date($document->created_at) }}</td>
                                    @if($canManage)
                                        <td class="text-right">
                                            <form method="POST" action="{{ route('proposals.documents.destroy', [$proposal, $document]) }}" x-data x-on:submit="if (! confirm('Delete this version?')) $event.preventDefault()">
                                                @csrf @method('DELETE')
                                                <x-button type="submit" variant="ghost" size="icon-sm" icon="trash" aria-label="Delete {{ $document->title }} v{{ $document->version }}" />
                                            </form>
                                        </td>
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-card>

        <x-card title="Internal review" description="Three tracks run side by side. The proposal goes to the DRCP when all three support it." flush>
            <div class="overflow-x-auto">
                <table class="data-table min-w-[700px]">
                    <thead><tr><th class="w-[14%]">Track</th><th class="w-[20%]">Reviewer</th><th class="w-[16%]">Decision</th><th class="w-[10%]">Score</th><th>Comments</th></tr></thead>
                    <tbody>
                        @foreach($tracks as $key => $label)
                            @php $review = $proposal->reviews->firstWhere('review_type', $key); [$dLabel, $dTone] = $decisions[$review?->status ?? 'pending'] ?? $decisions['pending']; @endphp
                            <tr>
                                <td>{{ $label }}</td>
                                <td>{!! $review?->reviewer ? e($review->reviewer->name) : '<span class="text-muted-foreground">Not claimed</span>' !!}</td>
                                <td><x-badge :tone="$dTone" dot>{{ $dLabel }}</x-badge></td>
                                <td class="font-mono text-[12.5px]">{{ $review?->score ? $review->score . ' / 10' : 'n/a' }}</td>
                                <td class="text-gray-700">{{ $review?->comments ?: '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if($canReview && $userReview !== null)
                <form method="POST" action="{{ route('proposals.review', $proposal) }}" id="my-review" class="space-y-4 border-t border-border p-4">
                    @csrf
                    <p class="text-sm font-semibold">Your {{ strtolower($tracks[$userReview->review_type] ?? '') }} review</p>
                    <div class="grid gap-4 sm:grid-cols-[1fr_140px]">
                        <x-field label="Decision" name="status" required>
                            <select id="status" name="status" class="select" required>
                                @foreach(['approved' => 'Supports it', 'needs_revision' => 'Revise: send back to the team', 'rejected' => 'Does not support it'] as $value => $label)
                                    <option value="{{ $value }}" @selected(old('status', $userReview->status) === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </x-field>
                        <x-field label="Score" name="score" optional help="1 to 10">
                            <input id="score" type="number" name="score" min="1" max="10" class="input font-mono" value="{{ old('score', $userReview->score) }}">
                        </x-field>
                    </div>
                    <x-field label="Comments" name="comments" required help="At least 20 characters. The team reads them.">
                        <textarea id="comments" name="comments" rows="3" class="textarea" required minlength="20">{{ old('comments', $userReview->comments) }}</textarea>
                    </x-field>
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <p class="text-[13px] text-muted-foreground">"Revise" sends the proposal back to the team at once. When all three tracks support it, it goes to the DRCP.</p>
                        <button type="submit" class="{{ $action }}">Submit my review</button>
                    </div>
                </form>
            @endif
        </x-card>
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
            @foreach(['drcp', 'dg'] as $level)
                @if($approval($level)?->comments)
                    <p class="mt-1 rounded-lg bg-muted px-3 py-2 text-[13px]"><span class="text-muted-foreground">{{ $level === 'drcp' ? 'DRCP' : 'Director General' }}:</span> {{ $approval($level)->comments }}</p>
                @endif
            @endforeach
            @if(in_array($turn, ['drcp', 'dg'], true))
                <form method="POST" action="{{ route('proposals.approval', $proposal) }}" id="approval-form" class="mt-3 space-y-3 border-t border-border pt-3">
                    @csrf
                    <input type="hidden" name="level" value="{{ $turn }}">
                    @if($turn === 'dg')<input type="hidden" name="letter_of_support_issued" value="1">@endif
                    <x-field label="Comments" name="comments" optional help="The team reads them. Say what to change if you return it.">
                        <textarea id="comments-approval" name="comments" rows="2" class="textarea">{{ old('comments') }}</textarea>
                    </x-field>
                    <p class="text-[13px] text-muted-foreground">
                        {{ $turn === 'drcp' ? 'Clearing sends it to the Director General. Returning sends it back to the team to revise.' : 'Approving signs the letter of support and clears it for the donor. Returning sends it back to the team to revise.' }}
                    </p>
                </form>
            @else
                <p class="pt-1.5 text-[13px] text-muted-foreground">The DG signs the letter of support when approving. It is attached here for the donor submission.</p>
            @endif
        </x-card>

        <x-card title="Key dates">
            <dl class="grid gap-y-3.5">
                <div><dt class="text-[12.5px] text-muted-foreground">Registered</dt><dd class="text-sm font-medium">{{ DonorLook::date($proposal->created_at) }}</dd></div>
                <div><dt class="text-[12.5px] text-muted-foreground">Call deadline</dt><dd class="text-sm font-medium">{{ DonorLook::date($call?->deadline) }}</dd></div>
                <div><dt class="text-[12.5px] text-muted-foreground">Last activity</dt><dd class="text-sm font-medium">{{ DonorLook::date($proposal->updated_at, true) }}</dd></div>
            </dl>
        </x-card>
    </div>
</div>
@endsection
