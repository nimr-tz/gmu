{{--
    The proposal library as staff use it: the text itself on each card, copied from the list in one
    press. Each category keeps its own hue. Copying counts a use, as on the block's own page.
--}}
@php
    use App\Support\DonorLook;
    $hue = fn ($key) => ['tint-1', 'tint-4', 'tint-3', 'tint-2', 'tint-5'][((int) array_search($key, array_keys(DonorLook::LIBRARY_CATEGORIES), true)) % 5];
@endphp
<x-staff-list title="Proposal library" description="Approved text for your proposals. Copy a block, then adapt it to the call."
    :tabs="collect($tabs)->mapWithKeys(fn ($tab, $key) => [$here($key ?: null) => $tab])->all()" :active="$here($category ?: null)"
    :action="route('library.index')" :keep="['category' => $category]" placeholder="Title or text" :total="array_sum($counts)">
    @can('create', App\Models\LibraryItem::class)<x-slot:actions><x-button :href="route('library.create')" icon="plus">Add a block</x-button></x-slot:actions> @endcan
    @if($items->isEmpty())
        <x-staff-empty icon="book" :title="$searching ? 'No blocks match' : 'No text blocks yet'">
            @if($searching) Nothing matches these filters. <a href="{{ route('library.index') }}" class="font-medium text-primary hover:underline">Show all blocks</a>
            @else GMU adds approved text here, such as the institutional profile and ethics process, so teams do not rewrite them for every proposal. @endif
        </x-staff-empty>
    @else
        <ul class="grid gap-4 xl:grid-cols-2">
            @foreach($items as $item)
                <li class="{{ $hue($item->category) }} flex flex-col overflow-hidden rounded-[18px] border border-border bg-card shadow-lift" x-data="{ copied: false }">
                    <div class="flex-1 px-6 pb-5 pt-5">
                        <div class="flex flex-wrap items-center gap-2 text-[12.5px]"><span class="rounded-md bg-tint-ink px-2 py-0.5 font-medium text-white">{{ DonorLook::LIBRARY_CATEGORIES[$item->category] ?? Str::headline($item->category) }}</span><span class="text-muted-foreground">{{ str_word_count(strip_tags($item->content)) }} words</span>@unless($item->is_approved)<x-badge tone="warn" dot>Awaiting approval</x-badge>@endunless</div>
                        <h2 class="mt-2.5 text-balance text-[18px] font-semibold leading-snug tracking-[-0.018em]"><a href="{{ route('library.show', $item) }}" class="hover:text-primary">{{ $item->title }}</a></h2>
                        <p class="mt-2.5 line-clamp-4 border-l-2 border-tint-solid pl-4 text-[14px] leading-[1.6] text-gray-700">{{ Str::squish(strip_tags($item->content)) }}</p>
                        <p class="mt-3 text-[12.5px] text-muted-foreground">Suits {{ DonorLook::funders($item->funder_relevance) }} · updated {{ DonorLook::date($item->updated_at) }}</p>
                        <span class="hidden" x-ref="text">{{ $item->content }}</span>
                    </div>
                    <div class="flex items-center gap-2 border-t border-border bg-muted px-6 py-3">
                        <button type="button" x-on:click="navigator.clipboard.writeText($refs.text.textContent).then(() => { copied = true; fetch(@js(route('library.copy', $item)), { headers: { Accept: 'application/json' } }); setTimeout(() => copied = false, 2000) })" class="inline-flex h-10 items-center gap-2 rounded-xl bg-primary px-4 text-[13.5px] font-semibold text-white hover:bg-blue-700"><x-icon name="clipboard-list" class="size-4" /><span x-text="copied ? 'Copied' : 'Copy the text'" aria-live="polite">Copy the text</span></button>
                        <a href="{{ route('library.show', $item) }}" class="inline-flex h-10 items-center rounded-xl px-3 text-[13.5px] font-medium text-primary hover:underline">Read it all</a>
                    </div>
                </li>
            @endforeach
        </ul>
        @if($items->hasPages())<div class="mt-5">{{ $items->links() }}</div>@endif
    @endif
</x-staff-list>
