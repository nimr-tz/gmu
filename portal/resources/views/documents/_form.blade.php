{{--
    The document form's sections, shared by Upload and Edit (the owner's design, "Upload a
    document"): the document and its retention, then the file and who may see it.
    Expects $document when editing.
--}}
@php
    use App\Support\DonorLook;
    $document ??= null;
    $category = old('category', $document?->category ?? 'contract');
@endphp

<x-card title="Document">
    <div class="grid gap-4 sm:grid-cols-2" x-data="{ category: @js($category), years: @js(\App\Models\Document::RETENTION_YEARS) }">
        <x-field label="Title" name="title" required class="sm:col-span-2">
            <input id="title" name="title" class="input" value="{{ old('title', $document?->title) }}" required maxlength="255" @error('title') aria-invalid="true" @enderror>
        </x-field>
        <x-field label="Category" name="category" required help="Sets how long it is kept unless you say otherwise">
            <select id="category" name="category" class="select" required x-model="category">
                @foreach(DonorLook::DOCUMENT_CATEGORIES as $value => $label)
                    <option value="{{ $value }}" @selected($category === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </x-field>
        <x-field label="Version" name="version" required>
            <input id="version" type="number" name="version" min="1" class="input font-mono text-[13px]" value="{{ old('version', $document?->version ?? 1) }}" required @error('version') aria-invalid="true" @enderror>
        </x-field>
        <x-field label="Keep for (years)" name="retention_years" :help="$document ? 'Counted from today when you save' : 'Leave blank for the category’s usual period'">
            <input id="retention_years" type="number" name="retention_years" min="1" max="50" class="input font-mono text-[13px]" value="{{ old('retention_years', $document?->retention_years) }}" x-bind:placeholder="years[category] ?? 5">
        </x-field>
        <x-field label="Description" name="description" class="sm:col-span-2">
            <textarea id="description" name="description" rows="2" class="textarea">{{ old('description', $document?->description) }}</textarea>
        </x-field>
    </div>
</x-card>

<x-card title="File and access">
    <div class="grid gap-4 sm:grid-cols-2">
        @if($document)
            <div class="space-y-1.5">
                <span class="label">File</span>
                <p class="text-sm"><a href="{{ route('documents.show', $document) }}" class="text-primary hover:underline">{{ $document->file_name }}</a> <span class="text-muted-foreground">· {{ DonorLook::fileKind($document->file_name, $document->file_size) }}</span></p>
                <span class="help">To change the file, upload it again as a new version.</span>
            </div>
        @else
            <x-field label="File" name="file" required help="PDF, Word, Excel, PowerPoint, an image or a zip">
                <label class="flex min-h-11 cursor-pointer items-center gap-2.5 rounded-lg border border-dashed border-input px-3 py-2 hover:bg-muted @error('file') border-danger @enderror"
                       x-data="{ name: '' }">
                    <x-icon name="upload" class="text-muted-foreground" />
                    <span class="flex-1 text-[13.5px] text-gray-700" x-text="name || 'Choose a file'">Choose a file</span>
                    <input id="file" type="file" name="file" class="sr-only" required x-on:change="name = $event.target.files[0]?.name || ''">
                </label>
            </x-field>
        @endif
        <x-field label="Who may see it" name="is_public" help="Staff outside this group do not see the document in lists or search">
            <select id="is_public" name="is_public" class="select">
                <option value="0" @selected(! old('is_public', $document?->is_public))>GMU and the uploader</option>
                <option value="1" @selected((bool) old('is_public', $document?->is_public))>All staff</option>
            </select>
        </x-field>
    </div>
</x-card>
