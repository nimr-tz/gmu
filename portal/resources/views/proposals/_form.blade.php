{{--
    The proposal form's sections, shared by Register and Edit (the owner's design,
    "Register / edit a proposal"). Expects $calls, $pis, and when editing $proposal and $officers.
--}}
@php
    $proposal ??= null;
    $selectedCall ??= null;
    $stages = [
        'concept' => 'Concept', 'under_development' => 'In development', 'internal_review' => 'Internal review',
        'approved' => 'Approved for the donor (DRCP and DG)', 'submitted' => 'Submitted to donor',
        'awarded' => 'Awarded', 'declined' => 'Not funded', 'withdrawn' => 'Withdrawn',
    ];
@endphp

<x-card title="Proposal">
    <div class="grid gap-4 sm:grid-cols-2">
        <x-field label="Funding call" name="funding_call_id" required class="sm:col-span-2">
            <select id="funding_call_id" name="funding_call_id" class="select" required @error('funding_call_id') aria-invalid="true" @enderror>
                <option value="">Choose the call</option>
                @foreach($calls as $c)
                    <option value="{{ $c->id }}" @selected((string) old('funding_call_id', $proposal?->funding_call_id ?? $selectedCall?->id) === (string) $c->id)>{{ $c->reference() }} · {{ $c->title }}{{ $c->donor ? ' · ' . $c->donor->name : '' }}</option>
                @endforeach
            </select>
        </x-field>
        <x-field label="Title" name="title" required class="sm:col-span-2">
            <input id="title" name="title" class="input" required maxlength="255" value="{{ old('title', $proposal?->title) }}" @error('title') aria-invalid="true" @enderror>
        </x-field>
        <x-field label="Abstract" name="abstract" class="sm:col-span-2" help="A short summary the reviewers, the DRCP and the DG read first">
            <textarea id="abstract" name="abstract" rows="4" class="textarea">{{ old('abstract', $proposal?->abstract) }}</textarea>
        </x-field>
        <x-field label="Lead PI" name="lead_pi_id" required>
            <select id="lead_pi_id" name="lead_pi_id" class="select" required @error('lead_pi_id') aria-invalid="true" @enderror>
                <option value="">Choose the lead PI</option>
                @foreach($pis as $pi)
                    <option value="{{ $pi->id }}" @selected((string) old('lead_pi_id', $proposal?->lead_pi_id ?? (auth()->user()->isResearcher() ? auth()->id() : null)) === (string) $pi->id)>{{ $pi->name }}</option>
                @endforeach
            </select>
        </x-field>
        @isset($officers)
            <x-field label="Assigned GMU officer" name="assigned_officer_id">
                <select id="assigned_officer_id" name="assigned_officer_id" class="select">
                    <option value="">Not assigned</option>
                    @foreach($officers as $officer)
                        <option value="{{ $officer->id }}" @selected((string) old('assigned_officer_id', $proposal?->assigned_officer_id) === (string) $officer->id)>{{ $officer->name }}</option>
                    @endforeach
                </select>
            </x-field>
        @endisset
    </div>
</x-card>

<x-card title="Amount and dates">
    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <x-field label="Amount requested" name="requested_budget">
            <input id="requested_budget" type="number" step="0.01" min="0" name="requested_budget" class="input font-mono text-[13px]" value="{{ old('requested_budget', $proposal?->requested_budget !== null ? (float) $proposal->requested_budget : null) }}" @error('requested_budget') aria-invalid="true" @enderror>
        </x-field>
        <x-field label="Currency" name="currency" required>
            <select id="currency" name="currency" class="select" required>
                @foreach(\App\Support\Money::supported() as $code)
                    <option value="{{ $code }}" @selected(old('currency', $proposal?->currency ?? $selectedCall?->currency ?? \App\Support\Money::base()) === $code)>{{ $code }}</option>
                @endforeach
            </select>
        </x-field>
        <x-field label="Target submission date" name="target_submission_date">
            <input id="target_submission_date" type="date" name="target_submission_date" class="input" value="{{ old('target_submission_date', $proposal?->target_submission_date?->toDateString()) }}" @error('target_submission_date') aria-invalid="true" @enderror>
        </x-field>
        @if($proposal && auth()->user()->can('prepare', $proposal))
            <x-field label="Date submitted to donor" name="submitted_at" help="GMU fills this in">
                <input id="submitted_at" type="date" name="submitted_at" class="input" value="{{ old('submitted_at', $proposal->submitted_at?->toDateString()) }}">
            </x-field>
        @endif
    </div>
</x-card>

<x-card :title="$proposal ? 'Stage and outcome' : 'Origin'"
    :description="$proposal ? 'The steps up to the Director General\'s approval move by the buttons on the proposal page. Here GMU records withdrawal, the submission to the donor and the donor\'s answer.' : null">
    <div class="grid gap-4 sm:grid-cols-2">
        @if($proposal && auth()->user()->can('prepare', $proposal))
            <x-field label="Stage" name="status" required>
                <select id="status" name="status" class="select" required>
                    @foreach($proposal->stageChoices() as $value)
                        <option value="{{ $value }}" @selected(old('status', $proposal->status) === $value)>{{ $stages[$value] ?? $value }}</option>
                    @endforeach
                </select>
            </x-field>
        @endif
        <x-field label="Origin" name="initiation_type" required>
            <select id="initiation_type" name="initiation_type" class="select" required>
                <option value="gmu_initiated" @selected(old('initiation_type', $proposal?->initiation_type) === 'gmu_initiated')>Started by GMU</option>
                <option value="researcher_initiated" @selected(old('initiation_type', $proposal?->initiation_type ?? (auth()->user()->isResearcher() ? 'researcher_initiated' : null)) === 'researcher_initiated')>Started by a researcher</option>
            </select>
        </x-field>
        @if($proposal && auth()->user()->can('prepare', $proposal))
            <x-field label="Outcome date" name="outcome_date" help="When the donor decided">
                <input id="outcome_date" type="date" name="outcome_date" class="input" value="{{ old('outcome_date', $proposal->outcome_date?->toDateString()) }}">
            </x-field>
            <x-field label="Outcome notes" name="outcome_notes" class="sm:col-span-2" help="Donor feedback or award conditions">
                <textarea id="outcome_notes" name="outcome_notes" rows="2" class="textarea">{{ old('outcome_notes', $proposal->outcome_notes) }}</textarea>
            </x-field>
        @endif
    </div>
</x-card>
