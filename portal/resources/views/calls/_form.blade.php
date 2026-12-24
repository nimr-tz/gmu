{{--
    The funding call form's sections, shared by Post and Edit (the owner's design,
    "Post / edit a funding call"): the opportunity, budget and dates, publication,
    and the call document. Expects $donors and, when editing, $call.
--}}
@php
    $call ??= null;
    $found ??= null;      // a call the finder found: its checked facts are shown above the form, not asked again
    $draftOnly ??= false; // the donor pages are switched off, so staff could not open it
    $about = $found?->description();
    $foundCurrency = $found?->heldCurrency();
@endphp

<x-card title="The opportunity">
    <div class="grid gap-4 sm:grid-cols-2">
        <x-field label="Title" name="title" required class="sm:col-span-2">
            <input id="title" name="title" class="input" value="{{ old('title', $call?->title ?? $found?->title) }}" required maxlength="255" @error('title') aria-invalid="true" @enderror>
        </x-field>
        <x-field label="Donor" name="donor_id" required>
            <select id="donor_id" name="donor_id" class="select" required @error('donor_id') aria-invalid="true" @enderror>
                <option value="">Choose a donor</option>
                @foreach($donors as $donor)
                    <option value="{{ $donor->id }}" @selected((string) old('donor_id', $call?->donor_id ?? $found?->donor_id ?? request('donor_id')) === (string) $donor->id)>{{ $donor->name }}</option>
                @endforeach
                @if($found && ! $found->donor_id && $found->funder !== 'Not stated')<option value="new" @selected(old('donor_id', 'new') === 'new')>Add “{{ $found->funder }}” as a new donor</option>@endif
            </select>
            @can('create', App\Models\Donor::class) @if(! $draftOnly)
                <span class="help">Not listed? <a href="{{ route('donors.create') }}" class="text-primary hover:underline">Add a donor</a></span>
            @endif @endcan
        </x-field>
        <x-field label="Theme" name="theme" help="Malaria, HIV, One Health: used to match staff to the call">
            <input id="theme" name="theme" class="input" value="{{ old('theme', $call?->theme ?? $found?->theme) }}" maxlength="255">
        </x-field>
        @if(! $found)
        <x-field label="Donor’s page for this call" name="link" class="sm:col-span-2" help="A full web address, starting with https://">
            <input id="link" type="url" name="link" class="input" value="{{ old('link', $call?->link ?? request('link')) }}" maxlength="500" placeholder="https://" @error('link') aria-invalid="true" @enderror>
        </x-field>
        @endif
        <x-field label="Description" name="description" class="sm:col-span-2">
            <textarea id="description" name="description" rows="3" class="textarea">{{ old('description', $call?->description ?? $about) }}</textarea>
        </x-field>
        @if(! $found)
        <x-field label="Eligibility" name="eligibility" class="sm:col-span-2" help="Who may apply, and any limits per institution">
            <textarea id="eligibility" name="eligibility" rows="2" class="textarea">{{ old('eligibility', $call?->eligibility) }}</textarea>
        </x-field>
        @endif
    </div>
</x-card>

<x-card title="Budget and dates">
    <div class="grid gap-4 sm:grid-cols-3">
        @if(! $found || ($found->amount && ! $foundCurrency))
        <x-field label="Estimated budget" name="estimated_budget" :help="$found?->amount && ! $foundCurrency ? 'The donor gives ' . trim($found->currency . ' ' . number_format((float) $found->amount)) . '. Convert it to one of these currencies' : 'Leave blank if the donor gives no figure'">
            <input id="estimated_budget" type="number" step="0.01" min="0" name="estimated_budget" class="input font-mono text-[13px]" value="{{ old('estimated_budget', $call?->estimated_budget !== null ? (float) $call->estimated_budget : null) }}" @error('estimated_budget') aria-invalid="true" @enderror>
        </x-field>
        <x-field label="Currency" name="currency" required>
            <select id="currency" name="currency" class="select" required>
                @foreach(\App\Support\Money::supported() as $code)
                    <option value="{{ $code }}" @selected(old('currency', $call?->currency ?? $foundCurrency ?? \App\Support\Money::base()) === $code)>{{ $code }}</option>
                @endforeach
            </select>
        </x-field>
        @endif
        <x-field label="Applications from NIMR" name="applications_allowed" help="How many the donor accepts. Leave blank if there is no limit">
            <input id="applications_allowed" type="number" min="1" max="50" name="applications_allowed" class="input font-mono text-[13px]" value="{{ old('applications_allowed', $call?->applications_allowed ?? ($found?->per_institution === 'limited' ? ($found->per_institution_count ?: 1) : null)) }}">
        </x-field>
        <x-field label="Solicitation number" name="solicitation_number">
            <input id="solicitation_number" name="solicitation_number" class="input font-mono text-[13px]" value="{{ old('solicitation_number', $call?->solicitation_number ?? $found?->reference) }}" maxlength="100">
        </x-field>
        <x-field label="Opens" name="open_date">
            <input id="open_date" type="date" name="open_date" class="input" value="{{ old('open_date', $call?->open_date?->toDateString() ?? $found?->opens?->toDateString()) }}" @error('open_date') aria-invalid="true" @enderror>
        </x-field>
        @if(! $found)
        <x-field label="Deadline" name="deadline" required help="Runs to the end of that day, East Africa Time">
            <input id="deadline" type="date" name="deadline" class="input" value="{{ old('deadline', $call?->deadline?->toDateString()) }}" required @error('deadline') aria-invalid="true" @enderror>
        </x-field>
        @endif
    </div>
</x-card>

<x-card title="Publication">
    <div class="grid gap-4 sm:grid-cols-2">
        <x-field label="Status" name="status" required>
            <select id="status" name="status" class="select" required>
                @foreach(['open' => 'Open, visible to all staff', 'draft' => 'Draft, visible to GMU only', 'closed' => 'Closed', 'archived' => 'Archived'] as $value => $label)
                    @continue($draftOnly && $value !== 'draft')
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
