{{-- The documents a staff member may open: what GMU shares with everyone, and their own uploads. --}}
@php use App\Support\DonorLook; @endphp
<x-staff-list title="Document repository" description="Contracts, approvals and reports you are allowed to see"
    :tabs="collect($tabs)->mapWithKeys(fn ($tab, $key) => [$here($key ?: null) => $tab])->all()" :active="$here($category ?: null)"
    :action="route('documents.index')" :keep="['category' => $category]" placeholder="Title or file name" :total="array_sum($counts)">
    @can('create', App\Models\Document::class)<x-slot:actions><x-button :href="route('documents.create')" icon="upload">Upload a document</x-button></x-slot:actions> @endcan
    @if($documents->isEmpty())
        <x-staff-empty icon="folder" :title="$searching ? 'No documents match' : 'No documents to show'">
            @if($searching) Nothing matches these filters. <a href="{{ route('documents.index') }}" class="font-medium text-primary hover:underline">Show all documents</a>
            @else Documents GMU shares with all staff, and the ones you upload, appear here. Ask GMU if you expect a document that is not listed. @endif
        </x-staff-empty>
    @else
        <ul class="grid gap-4 xl:grid-cols-2">
            @foreach($documents as $doc)
                <li><x-file-card :href="route('documents.show', $doc)" :file="$doc->file_name" :title="$doc->title" :edit="$user->can('update', $doc) ? route('documents.edit', $doc) : null" :edit-label="'Edit ' . $doc->title">{{ DonorLook::DOCUMENT_CATEGORIES[$doc->category] ?? Str::headline($doc->category) }}, version {{ $doc->version }} · {{ DonorLook::date($doc->created_at) }}<br>{{ $doc->is_public ? 'All staff can see it' : 'Only GMU and the uploader can see it' }}</x-file-card></li>
            @endforeach
        </ul>
        @if($documents->hasPages())<div class="mt-5">{{ $documents->links() }}</div>@endif
    @endif
</x-staff-list>
