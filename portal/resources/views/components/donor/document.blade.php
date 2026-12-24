{{-- One document of an application: its version, and uploading the next one. The file goes as soon as it is chosen. --}}
@props(['application', 'kind', 'name', 'edit' => false])
@php $file = $application->file($kind); @endphp
<div class="flex flex-wrap items-center gap-3 border-b border-gray-100 px-[22px] py-4">
    <span class="grid size-7 shrink-0 place-items-center rounded-full text-white {{ $file ? 'bg-pass' : 'bg-gray-300' }}" aria-hidden="true"><x-icon name="check" class="size-[15px]" /></span>
    <div class="min-w-0 flex-[1_1_200px]">
        <b class="font-semibold">{{ $name }}</b>
        <p class="text-[14px] text-muted-foreground">@if($file)Version {{ $file->version }}, uploaded {{ $file->created_at->format('j M Y') }}. <a class="font-medium text-primary hover:underline" href="{{ route('donor.applications.files.show', [$application, $file]) }}">Open it</a>@else Not uploaded yet @endif</p>
    </div>
    @if($edit)
        <form method="POST" action="{{ route('donor.applications.files.store', $application) }}" enctype="multipart/form-data" x-data="{ busy: false }">
            @csrf<input type="hidden" name="kind" value="{{ $kind }}">
            <label class="inline-flex min-h-[44px] cursor-pointer items-center rounded-xl px-[18px] text-[14px] font-semibold focus-within:ring-2 focus-within:ring-ring focus-within:ring-offset-2 {{ $file ? 'border border-input bg-card hover:bg-muted' : 'bg-primary text-white hover:bg-blue-700' }}">
                <span x-text="busy ? 'Uploading…' : @js($file ? 'Replace' : 'Upload')">{{ $file ? 'Replace' : 'Upload' }}</span><span class="sr-only">: {{ $name }}</span>
                <input type="file" name="file" class="sr-only" accept=".pdf,.doc,.docx,.xls,.xlsx,.csv" x-on:change="if ($el.files.length) { busy = true; $el.form.submit() }">
            </label>
        </form>
    @endif
</div>
