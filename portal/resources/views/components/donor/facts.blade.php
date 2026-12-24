{{-- A short list beside the page: dates, documents, the team. items: [label => value]. --}}
@props(['title', 'items' => [], 'lift' => false])
<section class="rounded-[16px] border border-border bg-card px-6 py-5 {{ $lift ? 'shadow-lift' : '' }}">
    <h2 class="mb-2 text-[18px] font-semibold tracking-[-0.015em]">{{ $title }}</h2>
    <dl>@foreach($items as $label => $value)<div class="flex justify-between gap-4 py-1.5 text-[14.5px]"><dt>{{ $label }}</dt><dd class="text-right font-semibold">{{ $value }}</dd></div>@endforeach</dl>
    {{ $slot }}
</section>
