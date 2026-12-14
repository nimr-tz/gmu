{{--
    The award form's sections, shared by Record and Edit (the owner's design, "Record an
    award"): the contract, period and reporting, and the signed contract. Expects $donors;
    when recording, $proposals and $selectedProposal; when editing, $award.
--}}
@php
    $award ??= null;
    $selectedProposal ??= null;
    $statuses = ['active' => 'Active', 'suspended' => 'Suspended', 'completed' => 'Closed', 'terminated' => 'Terminated'];
@endphp

<x-card title="The contract">
    <div class="grid gap-4 sm:grid-cols-2">
        @if(! $award)
            <x-field label="Funded proposal" name="proposal_id" required class="sm:col-span-2">
                <select id="proposal_id" name="proposal_id" class="select" required @error('proposal_id') aria-invalid="true" @enderror>
                    <option value="">Choose the funded proposal</option>
                    @foreach($proposals as $proposal)
                        <option value="{{ $proposal->id }}" @selected((string) old('proposal_id', $selectedProposal?->id) === (string) $proposal->id)>{{ $proposal->reference() }} · {{ $proposal->title }}</option>
                    @endforeach
                </select>
                @if($proposals->isEmpty())<span class="help">No proposal is cleared or with a donor without an award yet.</span>@endif
            </x-field>
        @else
            <div class="space-y-1.5 sm:col-span-2">
                <span class="label">Funded proposal</span>
                <p class="text-sm">
                    @if($award->proposal)
                        <a href="{{ route('proposals.show', $award->proposal) }}" class="text-primary hover:underline">{{ $award->proposal->reference() }} · {{ $award->proposal->title }}</a>
                    @else
                        <span class="text-muted-foreground">No proposal linked</span>
                    @endif
                </p>
            </div>
        @endif
        <x-field label="Award title" name="title" required class="sm:col-span-2">
            <input id="title" name="title" class="input" value="{{ old('title', $award?->title ?? $selectedProposal?->title) }}" required maxlength="255" @error('title') aria-invalid="true" @enderror>
        </x-field>
        <x-field label="Contract number" name="contract_number" required help="As it appears on the donor agreement">
            <input id="contract_number" name="contract_number" class="input font-mono text-[13px]" value="{{ old('contract_number', $award?->contract_number) }}" required maxlength="100" @error('contract_number') aria-invalid="true" @enderror>
        </x-field>
        @if(! $award)
            <x-field label="Donor" name="donor_id" required>
                <select id="donor_id" name="donor_id" class="select" required>
                    @foreach($donors as $donor)
                        <option value="{{ $donor->id }}" @selected((string) old('donor_id', $selectedProposal?->fundingCall?->donor_id) === (string) $donor->id)>{{ $donor->name }}</option>
                    @endforeach
                </select>
            </x-field>
        @else
            <div class="space-y-1.5">
                <span class="label">Donor</span>
                <p class="text-sm">{{ $award->donor?->name ?? '—' }}</p>
            </div>
        @endif
        <x-field label="Total budget" name="total_budget" required>
            <input id="total_budget" type="number" step="0.01" min="0" name="total_budget" class="input font-mono text-[13px]" value="{{ old('total_budget', $award ? (float) $award->total_budget : $selectedProposal?->requested_budget) }}" required @error('total_budget') aria-invalid="true" @enderror>
        </x-field>
        <x-field label="Currency" name="currency" required help="Portfolio figures convert at the rate booked today">
            <select id="currency" name="currency" class="select" required>
                @foreach(\App\Support\Money::supported() as $code)
                    <option value="{{ $code }}" @selected(old('currency', $award?->currency ?? $selectedProposal?->currency ?? \App\Support\Money::base()) === $code)>{{ $code }}</option>
                @endforeach
            </select>
        </x-field>
    </div>
</x-card>

<x-card title="Period and reporting">
    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
        <x-field label="Start date" name="start_date" required>
            <input id="start_date" type="date" name="start_date" class="input" value="{{ old('start_date', $award?->start_date?->toDateString()) }}" required @error('start_date') aria-invalid="true" @enderror>
        </x-field>
        <x-field label="End date" name="end_date" required help="Must be after the start date">
            <input id="end_date" type="date" name="end_date" class="input" value="{{ old('end_date', $award?->end_date?->toDateString()) }}" required @error('end_date') aria-invalid="true" @enderror>
        </x-field>
        <x-field label="Kickoff briefing" name="kickoff_date" optional help="GMU briefs the team on donor rules">
            <input id="kickoff_date" type="date" name="kickoff_date" class="input" value="{{ old('kickoff_date', $award?->kickoff_date?->toDateString()) }}">
        </x-field>
        <x-field label="Reporting frequency" name="reporting_frequency" required :help="$award ? null : 'A technical and a financial report each period, due 30 days after it closes'">
            <select id="reporting_frequency" name="reporting_frequency" class="select" required>
                @foreach(\App\Services\ComplianceScheduleGenerator::frequencies() as $value => $label)
                    <option value="{{ $value }}" @selected(old('reporting_frequency', $award?->reporting_frequency ?? 'quarterly') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </x-field>
        <x-field label="Status" name="status" required>
            <select id="status" name="status" class="select" required>
                @foreach($statuses as $value => $label)
                    <option value="{{ $value }}" @selected(old('status', $award?->status ?? 'active') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </x-field>
        <x-field label="Notes" name="notes" optional class="sm:col-span-2 xl:col-span-3">
            <textarea id="notes" name="notes" rows="2" class="textarea">{{ old('notes', $award?->notes) }}</textarea>
        </x-field>
    </div>
</x-card>

<x-card title="Signed contract">
    <x-field :label="$award?->signed_contract ? 'Replace the signed contract' : 'Signed contract'" name="signed_contract" help="PDF or Word, up to 10 MB. An auditor will ask for it.">
        @if($award?->signed_contract)
            <p class="mb-2 text-[13px] text-gray-700">On file: <a href="{{ route('awards.contract', $award) }}" class="text-primary hover:underline">{{ basename($award->signed_contract) }}</a></p>
        @endif
        <label class="flex min-h-11 cursor-pointer items-center gap-2.5 rounded-lg border border-dashed border-input px-3 py-2 hover:bg-muted @error('signed_contract') border-danger @enderror"
               x-data="{ name: '' }">
            <x-icon name="upload" class="text-muted-foreground" />
            <span class="flex-1 text-[13.5px] text-gray-700" x-text="name || 'Choose a file'">Choose a file</span>
            <input id="signed_contract" type="file" name="signed_contract" accept=".pdf,.doc,.docx" class="sr-only" x-on:change="name = $event.target.files[0]?.name || ''">
        </label>
    </x-field>
</x-card>
