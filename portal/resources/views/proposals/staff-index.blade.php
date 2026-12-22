{{-- Donor proposals as staff read them: one x-work-card each, with how far it has come and who has it now. --}}
<x-staff-list :title="$title" :description="$call ? 'For ' . $call->title : ($whole ? 'Every proposal to an outside donor' : 'Donor proposals you lead or work on')"
    :tabs="collect($tabs)->mapWithKeys(fn ($tab, $key) => [$here($key ?: null) => $tab])->all()" :active="$here($stage ?: null)"
    :action="route('proposals.index')" :keep="['stage' => $stage, 'funding_call_id' => $call?->id]" placeholder="Title or PI" :total="$counts['all']">
    <x-slot:actions>
        @if($call)<x-button :href="route('proposals.index', array_filter(['stage' => $stage]))">Show all calls</x-button>@endif
        @if($counts['all'])
            @if($whole)
                @can('create', App\Models\Proposal::class)<x-button :href="route('proposals.create', array_filter(['funding_call_id' => $call?->id]))" icon="plus">Register a proposal</x-button>@endcan
            @else
                <x-button :href="route('calls.index')">See donor calls</x-button>
            @endif
        @endif
    </x-slot:actions>
    @if($proposals->isEmpty())
        <x-staff-empty icon="file-text" :title="$searching ? 'No proposals match' : 'No proposals yet'">
            @if($searching) Nothing matches these filters. <a href="{{ route('proposals.index') }}" class="font-medium text-primary hover:underline">Show all proposals</a>
            @else When GMU selects you for a proposal team, the proposal appears here with its stage and who has it. It starts with saying you are interested in a donor call. @endif
            @unless($searching)<x-slot:action><a href="{{ route('calls.index') }}" class="inline-flex h-11 items-center gap-2 rounded-xl bg-primary px-5 text-[14px] font-semibold text-white hover:bg-blue-700">See the donor calls<x-icon name="arrow-right" class="size-4" /></a></x-slot:action> @endunless
        </x-staff-empty>
    @else
        <div class="flex flex-col gap-4">@foreach($proposals as $proposal)<x-work-card :row="\App\Support\StaffDesk::donorRow($proposal)" />@endforeach</div>
        @if($proposals->hasPages())<div class="mt-5">{{ $proposals->links() }}</div>@endif
    @endif
</x-staff-list>
