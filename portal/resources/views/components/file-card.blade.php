{{-- A file staff can open: its kind as a solid tile, what it is, and the facts that matter. --}}
@props(['href', 'file', 'title', 'edit' => null, 'editLabel' => null])
@php
    $ext = strtoupper(pathinfo((string) $file, PATHINFO_EXTENSION)) ?: 'FILE';
    $fill = match (true) { $ext === 'PDF' => 'bg-rose-700', in_array($ext, ['XLS', 'XLSX', 'CSV'], true) => 'bg-sky-700', in_array($ext, ['PPT', 'PPTX'], true) => 'bg-violet-700', default => 'bg-blue-700' };
@endphp
<div class="flex h-full items-center gap-4 rounded-[18px] border border-border bg-card p-4 shadow-lift">
    <a href="{{ $href }}" class="group flex min-w-0 flex-1 items-center gap-4">
        <span class="grid h-[68px] w-[56px] shrink-0 place-items-center rounded-[10px] font-mono text-[12.5px] font-semibold text-white {{ $fill }}">{{ $ext }}</span>
        <span class="min-w-0 flex-1 leading-snug"><b class="block text-balance text-[15px] font-semibold group-hover:text-primary">{{ $title }}</b><span class="mt-1 block text-[13px] text-muted-foreground">{{ $slot }}</span></span>
    </a>
    @if($edit)<x-button variant="ghost" size="icon" icon="pencil" :href="$edit" :aria-label="$editLabel" />@endif
</div>
