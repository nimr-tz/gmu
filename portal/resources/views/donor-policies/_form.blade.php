{{--
    The donor guidance form (the owner's design, "Upload donor guidance"), shared by Upload
    and Edit. Expects $donors, and $selectedDonor when uploading or $donorPolicy when editing.
--}}
@php
    $donorPolicy ??= null;
    $selectedDonor ??= null;
@endphp

<x-card title="Guidance">
    <div class="grid gap-4 sm:grid-cols-2">
        <x-field label="Donor" name="donor_id" required>
            <select id="donor_id" name="donor_id" class="select" required @error('donor_id') aria-invalid="true" @enderror>
                <option value="">Choose a donor</option>
                @foreach($donors as $donor)
                    <option value="{{ $donor->id }}" @selected((string) old('donor_id', $donorPolicy?->donor_id ?? $selectedDonor?->id) === (string) $donor->id)>{{ $donor->name }}</option>
                @endforeach
            </select>
        </x-field>
        <x-field label="Type" name="policy_type" required>
            <select id="policy_type" name="policy_type" class="select" required>
                @foreach(\App\Support\DonorLook::POLICY_TYPES as $value => $label)
                    <option value="{{ $value }}" @selected(old('policy_type', $donorPolicy?->policy_type ?? 'grant_guidelines') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </x-field>
        <x-field label="Title" name="title" required class="sm:col-span-2">
            <input id="title" name="title" class="input" value="{{ old('title', $donorPolicy?->title) }}" required maxlength="255" @error('title') aria-invalid="true" @enderror>
        </x-field>
        <x-field label="Version" name="version" required>
            <input id="version" type="number" name="version" min="1" class="input font-mono text-[13px]" value="{{ old('version', $donorPolicy?->version ?? 1) }}" required @error('version') aria-invalid="true" @enderror>
        </x-field>
        <x-field label="Effective from" name="effective_date" help="The date this version takes effect">
            <input id="effective_date" type="date" name="effective_date" class="input" value="{{ old('effective_date', $donorPolicy?->effective_date?->toDateString()) }}">
        </x-field>
        <x-field label="Notes" name="notes" class="sm:col-span-2" help="What changed from the last version">
            <textarea id="notes" name="notes" rows="2" class="textarea">{{ old('notes', $donorPolicy?->notes) }}</textarea>
        </x-field>
        <x-field :label="$donorPolicy ? 'Replace the file' : 'File'" name="file" :required="! $donorPolicy" class="sm:col-span-2" help="PDF, Word or Excel">
            @if($donorPolicy)
                <p class="mb-2 text-[13px] text-gray-700">On file: <a href="{{ route('donor-policies.show', $donorPolicy) }}" class="text-primary hover:underline">{{ $donorPolicy->file_name }}</a></p>
            @endif
            <label class="flex min-h-11 cursor-pointer items-center gap-2.5 rounded-lg border border-dashed border-input px-3 py-2 hover:bg-muted @error('file') border-danger @enderror"
                   x-data="{ name: '' }">
                <x-icon name="upload" class="text-muted-foreground" />
                <span class="flex-1 text-[13.5px] text-gray-700" x-text="name || 'Choose a file'">Choose a file</span>
                <input id="file" type="file" name="file" accept=".pdf,.doc,.docx,.xls,.xlsx,.csv" class="sr-only" @if(! $donorPolicy) required @endif x-on:change="name = $event.target.files[0]?.name || ''">
            </label>
        </x-field>
    </div>
</x-card>
