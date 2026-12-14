{{--
    The library block form (the owner's design, "Add a library block"), shared by Add and
    Edit. Expects $categories, and $library when editing.
--}}
@php $library ??= null; @endphp

<x-card title="Block">
    <div class="grid gap-4 sm:grid-cols-2">
        <x-field label="Title" name="title" required class="sm:col-span-2">
            <input id="title" name="title" class="input" value="{{ old('title', $library?->title) }}" required maxlength="255" @error('title') aria-invalid="true" @enderror>
        </x-field>
        <x-field label="Text" name="content" required class="sm:col-span-2" help="At least 20 characters. Write it as it should read in a proposal.">
            <textarea id="content" name="content" rows="8" class="textarea" required @error('content') aria-invalid="true" @enderror>{{ old('content', $library?->content) }}</textarea>
        </x-field>
        <x-field label="When to use it" name="usage_notes" class="sm:col-span-2">
            <textarea id="usage_notes" name="usage_notes" rows="2" class="textarea">{{ old('usage_notes', $library?->usage_notes) }}</textarea>
        </x-field>
        <x-field label="Category" name="category" required>
            <select id="category" name="category" class="select" required>
                @foreach(\App\Support\DonorLook::LIBRARY_CATEGORIES as $value => $label)
                    @if(array_key_exists($value, $categories))
                        <option value="{{ $value }}" @selected(old('category', $library?->category) === $value)>{{ $label }}</option>
                    @endif
                @endforeach
            </select>
        </x-field>
        <x-field label="Relevant funders" name="funder_relevance" help="Separate with commas; leave blank for all funders">
            <input id="funder_relevance" name="funder_relevance" class="input" value="{{ old('funder_relevance', $library?->funder_relevance) }}" maxlength="255">
        </x-field>
        <x-field label="Tags" name="tags" help="Separate with commas" class="sm:col-span-2">
            <input id="tags" name="tags" class="input" value="{{ old('tags', $library?->tags ? implode(', ', $library->tags) : '') }}">
        </x-field>
    </div>
</x-card>
