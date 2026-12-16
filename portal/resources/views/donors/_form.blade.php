{{--
    The donor form (the owner's design, "Add a donor"), shared by Add and Edit.
    Expects $donor when editing.
--}}
@php $donor ??= null; @endphp

<x-card title="Donor">
    <div class="grid gap-4 sm:grid-cols-2">
        <x-field label="Name" name="name" required class="sm:col-span-2">
            <input id="name" name="name" class="input" value="{{ old('name', $donor?->name) }}" required maxlength="255" @error('name') aria-invalid="true" @enderror>
        </x-field>
        <x-field label="Acronym" name="acronym">
            <input id="acronym" name="acronym" class="input" value="{{ old('acronym', $donor?->acronym) }}" maxlength="20">
        </x-field>
        <x-field label="Type" name="type" required>
            <select id="type" name="type" class="select" required>
                @foreach(\App\Support\DonorLook::DONOR_TYPES as $value => $label)
                    <option value="{{ $value }}" @selected(old('type', $donor?->type ?? 'foundation') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </x-field>
        <x-field label="Country" name="country">
            <input id="country" name="country" class="input" value="{{ old('country', $donor?->country) }}" maxlength="100" placeholder="United Kingdom">
        </x-field>
        <x-field label="Website" name="website" help="A full web address, starting with https://">
            <input id="website" type="url" name="website" class="input" value="{{ old('website', $donor?->website) }}" maxlength="255" placeholder="https://" @error('website') aria-invalid="true" @enderror>
        </x-field>
        <x-field label="Open calls page" name="calls_page" help="The donor’s page listing its open calls. The call finder reads it every week.">
            <input id="calls_page" type="url" name="calls_page" class="input" value="{{ old('calls_page', $donor?->calls_page) }}" maxlength="500" placeholder="https://" @error('calls_page') aria-invalid="true" @enderror>
        </x-field>
        <x-field label="Grants contact" name="contact_email" help="An email address">
            <input id="contact_email" type="email" name="contact_email" class="input" value="{{ old('contact_email', $donor?->contact_email) }}" maxlength="255" @error('contact_email') aria-invalid="true" @enderror>
        </x-field>
        <x-field label="Notes" name="notes" class="sm:col-span-2" help="How the donor announces calls, caps on indirect costs, anything the next team should know">
            <textarea id="notes" name="notes" rows="3" class="textarea">{{ old('notes', $donor?->notes) }}</textarea>
        </x-field>
    </div>
</x-card>
