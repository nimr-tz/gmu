{{--
    The funding call form's sections, shared by Post and Edit (the owner's design,
    "Post / edit a funding call"): the opportunity, budget, dates for every step, publication,
    and the call document. Expects $donors and, when editing, $call.
--}}
@php $call ??= null; @endphp

<x-card title="The opportunity">
    <div class="grid gap-4 sm:grid-cols-2">
        <x-field label="Title" name="title" required class="sm:col-span-2">
            <input id="title" name="title" class="input" value="{{ old('title', $call?->title) }}" required maxlength="255" @error('title') aria-invalid="true" @enderror>
        </x-field>
        <x-field label="Donor" name="donor_id" required>
            <select id="donor_id" name="donor_id" class="select" required @error('donor_id') aria-invalid="true" @enderror>
                <option value="">Choose a donor</option>
                @foreach($donors as $donor)
                    <option value="{{ $donor->id }}" @selected((string) old('donor_id', $call?->donor_id ?? request('donor_id')) === (string) $donor->id)>{{ $donor->name }}</option>
                @endforeach
            </select>
            @can('create', App\Models\Donor::class)
                <span class="help">Not listed? <a href="{{ route('donors.create') }}" class="text-primary hover:underline">Add a donor</a></span>
            @endcan
        </x-field>
        <x-field label="Theme" name="theme" help="Malaria, HIV, One Health: used to match staff to the call">
            <input id="theme" name="theme" class="input" value="{{ old('theme', $call?->theme) }}" maxlength="255">
        </x-field>
        <x-field label="Description" name="description" class="sm:col-span-2">
            <textarea id="description" name="description" rows="3" class="textarea">{{ old('description', $call?->description) }}</textarea>
        </x-field>
        <x-field label="Eligibility" name="eligibility" class="sm:col-span-2" help="Who may apply, and any limits per institution">
            <textarea id="eligibility" name="eligibility" rows="2" class="textarea">{{ old('eligibility', $call?->eligibility) }}</textarea>
        </x-field>
    </div>
</x-card>

<x-card title="Budget">
    <div class="grid gap-4 sm:grid-cols-3">
        <x-field label="Estimated budget" name="estimated_budget" help="Leave blank if the donor gives no figure">
            <input id="estimated_budget" type="number" step="0.01" min="0" name="estimated_budget" class="input font-mono text-[13px]" value="{{ old('estimated_budget', $call?->estimated_budget !== null ? (float) $call->estimated_budget : null) }}" @error('estimated_budget') aria-invalid="true" @enderror>
        </x-field>
        <x-field label="Currency" name="currency" required>
            <select id="currency" name="currency" class="select" required>
                @foreach(\App\Support\Money::supported() as $code)
                    <option value="{{ $code }}" @selected(old('currency', $call?->currency ?? \App\Support\Money::base()) === $code)>{{ $code }}</option>
                @endforeach
            </select>
        </x-field>
        <x-field label="Solicitation number" name="solicitation_number">
            <input id="solicitation_number" name="solicitation_number" class="input font-mono text-[13px]" value="{{ old('solicitation_number', $call?->solicitation_number) }}" maxlength="100">
        </x-field>
    </div>
</x-card>

{{-- Dates: the donor's deadline, then a target for every step counted back from it (the owner, 16 Dec 2026). --}}
@php
    $told = $call?->announced_at && $call?->interest_deadline;
    $steps = collect(\App\Support\CallDates::STEPS)->map(fn ($step, $field) => old($field, $call?->{$field}?->toDateString()))->all();
@endphp
<x-card title="Dates" description="Every date runs to the end of that day, East Africa Time. Suggest dates shares the time out fairly, counted back from the donor's deadline; change any of them."
        x-data="{ open: {{ Js::from(old('open_date', $call?->open_date?->toDateString())) }}, deadline: {{ Js::from(old('deadline', $call?->deadline?->toDateString())) }}, steps: {{ Js::from($steps) }}, busy: false, note: '', told: {{ Js::from((bool) $told) }},
            async suggest() {
                if (! this.deadline) { this.note = 'Set the donor’s deadline first.'; return; }
                this.busy = true; this.note = '';
                const res = await fetch('{{ route('calls.suggest-dates') }}?' + new URLSearchParams({ open_date: this.open || '', deadline: this.deadline }), { headers: { Accept: 'application/json' } });
                const body = res.ok ? await res.json() : { dates: null };
                this.busy = false;
                if (! body.dates) { this.note = 'There is too little time before the donor’s deadline to share out. Set the dates yourself.'; return; }
                if (this.told) delete body.dates.interest_deadline;
                Object.assign(this.steps, body.dates);
                this.note = 'Suggested. Check them, then save.';
            } }">
    <x-slot:actions>
        <x-button type="button" icon="sparkles" x-on:click="suggest()" x-bind:disabled="busy">Suggest dates</x-button>
    </x-slot:actions>
    <div class="grid gap-4 sm:grid-cols-3">
        <x-field label="Opens" name="open_date" help="Leave blank to open on saving. A later date holds the call: staff see it, and are told, that day.">
            <input id="open_date" type="date" name="open_date" class="input" x-model="open" @error('open_date') aria-invalid="true" @enderror>
        </x-field>
        <x-field label="Donor's deadline" name="deadline" required>
            <input id="deadline" type="date" name="deadline" class="input" x-model="deadline" required @error('deadline') aria-invalid="true" @enderror>
        </x-field>
    </div>
    <ol class="mt-4 grid gap-4 border-t border-border pt-4 sm:grid-cols-3">
        @foreach(\App\Support\CallDates::STEPS as $field => [$label, $share])
            @php $help = match ($field) {
                'interest_deadline' => $told ? 'Staff were told ' . $call->interest_deadline->format('j M Y') . '. You can extend it, not bring it forward.' : "GMU's own deadline for staff to say they are interested",
                'dg_due' => 'Then ' . \App\Support\CallDates::SPARE . "% of the time is kept spare before the donor's deadline",
                default => $share . '% of the time',
            }; @endphp
            <li>
                <x-field :label="$label" :name="$field" :required="$field === 'interest_deadline'" :help="$help">
                    <input id="{{ $field }}" type="date" name="{{ $field }}" class="input" x-model="steps.{{ $field }}" @required($field === 'interest_deadline') @error($field) aria-invalid="true" @enderror>
                </x-field>
            </li>
        @endforeach
    </ol>
    <p class="mt-3 text-[13px] text-muted-foreground" x-cloak x-show="note" x-text="note" role="status"></p>
</x-card>
<x-card title="Proposals and team" description="What the call allows: the coordinator selects one PI per proposal">
    <div class="grid gap-4 sm:grid-cols-2">
        <x-field label="Proposals NIMR may send" name="proposals_allowed" required help="Usually 1. The coordinator can select this many PIs, each leading one proposal.">
            <input id="proposals_allowed" type="number" min="1" max="20" name="proposals_allowed" class="input font-mono text-[13px]" value="{{ old('proposals_allowed', $call?->proposals_allowed ?? 1) }}" required @error('proposals_allowed') aria-invalid="true" @enderror>
        </x-field>
        <x-field label="Junior member required" name="junior_max_years" help="Leave blank if not. Otherwise each team needs a member with fewer than this many years at NIMR.">
            <div class="flex items-center gap-2">
                <input id="junior_max_years" type="number" min="1" max="40" name="junior_max_years" class="input w-28 font-mono text-[13px]" value="{{ old('junior_max_years', $call?->junior_max_years) }}" @error('junior_max_years') aria-invalid="true" @enderror>
                <span class="text-[13px] text-muted-foreground">years at NIMR</span>
            </div>
        </x-field>
    </div>
    {{-- The documents the donor asks for: each proposal needs them before it goes to GMU (the owner, 16 Dec 2026). --}}
    @php $required = old('required_documents', $call ? ($call->required_documents ?? []) : App\Models\FundingCall::DEFAULT_REQUIRED_DOCUMENTS); @endphp
    <fieldset class="mt-4 border-t border-border pt-4">
        <legend class="label">Documents the donor asks for</legend>
        <p class="help">Each proposal needs these before the PI can send it to GMU. NIMR's letter of support comes after the DG approves.</p>
        <div class="mt-2 flex flex-wrap gap-x-5 gap-y-2">
            @foreach(collect(App\Http\Controllers\ProposalDocumentsController::TYPES)->except(['letter_of_support', 'commitment_letter', 'other']) as $type => $label)
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="required_documents[]" value="{{ $type }}" class="checkbox" @checked(in_array($type, (array) $required, true))>{{ $label }}</label>
            @endforeach
        </div>
        @error('required_documents')<p class="error-text">{{ $message }}</p>@enderror
    </fieldset>
</x-card>

<x-card title="Publication">
    <div class="grid gap-4 sm:grid-cols-2">
        <x-field label="Status" name="status" required>
            <select id="status" name="status" class="select" required>
                @foreach(['open' => 'Open, visible to all staff from its opening date', 'draft' => 'Draft, visible to GMU only', 'closed' => 'Closed', 'archived' => 'Archived'] as $value => $label)
                    @continue(! $call && in_array($value, ['closed', 'archived'], true))
                    <option value="{{ $value }}" @selected(old('status', $call?->status ?? 'open') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </x-field>
        <x-field label="Origin" name="initiation_type" required>
            <select id="initiation_type" name="initiation_type" class="select" required>
                <option value="gmu_posted" @selected(old('initiation_type', $call?->initiation_type) === 'gmu_posted')>Found by GMU</option>
                <option value="researcher_initiated" @selected(old('initiation_type', $call?->initiation_type) === 'researcher_initiated')>Brought by a researcher</option>
            </select>
        </x-field>
    </div>
</x-card>

<x-card title="Call document">
    <x-field :label="$call?->call_document ? 'Replace the call document' : 'Call document'" name="call_document" help="PDF or Word">
        @if($call?->call_document)
            <p class="mb-2 text-[13px] text-gray-700">On file: <a href="{{ route('calls.document', $call) }}" class="text-primary hover:underline">{{ basename($call->call_document) }}</a></p>
        @endif
        <label class="flex min-h-11 cursor-pointer items-center gap-2.5 rounded-lg border border-dashed border-input px-3 py-2 hover:bg-muted @error('call_document') border-danger @enderror"
               x-data="{ name: '' }">
            <x-icon name="upload" class="text-muted-foreground" />
            <span class="flex-1 text-[13.5px] text-gray-700" x-text="name || 'Choose a file'">Choose a file</span>
            <input id="call_document" type="file" name="call_document" accept=".pdf,.doc,.docx" class="sr-only" x-on:change="name = $event.target.files[0]?.name || ''">
        </label>
    </x-field>
</x-card>
