@extends('layouts.app')

{{--
    A proposal library block, from the owner's external grant pages design ("Library block"):
    the text to copy, when to use it, and its details. Copying counts a use.
--}}

@php
    use App\Support\DonorLook;
    $user = auth()->user();
    $category = DonorLook::LIBRARY_CATEGORIES[$library->category] ?? Str::headline($library->category);
    $words = str_word_count(strip_tags($library->content));
    $editor = $library->updatedBy ?? $library->createdBy;
@endphp

@section('title', $library->title)
@section('context', 'Resources · Proposal library · ' . Str::limit($library->title, 40))
@section('band', DonorLook::band($user))

@section('content')
<x-page-header :title="$library->title" :description="'Proposal library · ' . $category">
    <x-slot:badge>
        @unless($library->is_approved)<x-badge tone="warn" dot>Awaiting approval</x-badge>@endunless
    </x-slot:badge>
    <x-slot:actions>
        @can('approve', $library)
            <form method="POST" action="{{ route('library.approve', $library) }}">
                @csrf
                <x-button type="submit" :variant="$library->is_approved ? 'secondary' : 'primary'">{{ $library->is_approved ? 'Unpublish' : 'Publish for all staff' }}</x-button>
            </form>
        @endcan
        @can('update', $library)<x-button :href="route('library.edit', $library)" icon="pencil">Edit block</x-button>@endcan
    </x-slot:actions>
</x-page-header>

<div class="flex flex-wrap items-start gap-4">
    <div class="flex min-w-0 flex-[999_1_560px] flex-col gap-4">
        <div x-data="{ copied: false }" data-copy-url="{{ route('library.copy', $library) }}">
            <x-card title="The text" :description="$words . ' words'">
                <x-slot:actions>
                    <x-button icon="clipboard-list"
                              x-on:click="navigator.clipboard.writeText($refs.text.innerText).then(() => { copied = true; fetch($root.dataset.copyUrl, { headers: { Accept: 'application/json' } }); setTimeout(() => copied = false, 2000) })"><span x-text="copied ? 'Copied' : 'Copy text'">Copy text</span></x-button>
                </x-slot:actions>
                <div x-ref="text" class="prose-text whitespace-pre-line">{{ $library->content }}</div>
            </x-card>
        </div>

        <x-card title="When to use it">
            @if($library->usage_notes)
                <p class="whitespace-pre-line text-sm leading-[22px] text-gray-700">{{ $library->usage_notes }}</p>
            @else
                <p class="text-sm text-muted-foreground">No guidance recorded. Adapt the text to the call before you use it.</p>
            @endif
        </x-card>
    </div>

    <div class="flex min-w-0 flex-[1_1_300px] flex-col gap-4">
        <x-card title="Details">
            <dl class="flex flex-col gap-3">
                @foreach([
                    'Category' => $category,
                    'Status' => $library->is_approved ? 'Published' : 'Awaiting approval',
                    'Relevant funders' => DonorLook::funders($library->funder_relevance),
                    'Tags' => $library->tags ? implode(', ', $library->tags) : '—',
                    'Updated' => DonorLook::date($library->updated_at) . ($editor ? ' by ' . $editor->name : ''),
                    'Copied' => $library->use_count ? $library->use_count . ' ' . Str::plural('time', $library->use_count) : 'Not yet',
                ] as $label => $value)
                    <div class="flex items-baseline justify-between gap-3">
                        <dt class="shrink-0 text-[13px] text-muted-foreground">{{ $label }}</dt>
                        <dd class="min-w-0 break-words text-right text-[13.5px] font-medium">{{ $value }}</dd>
                    </div>
                @endforeach
            </dl>
        </x-card>
    </div>
</div>
@endsection
