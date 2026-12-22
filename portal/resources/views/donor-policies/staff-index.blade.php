{{-- Each donor's rules and templates, as files to open before writing. --}}
@php use App\Support\DonorLook; @endphp
<x-staff-list title="Donor policies and guidelines" description="Each donor’s current rules and templates. Read these before you write a proposal."
    :tabs="collect($tabs)->mapWithKeys(fn ($tab, $key) => [$here($key ?: null) => $tab])->all()" :active="$here($group ?: null)"
    :action="route('donor-policies.index')" :keep="['group' => $group]" placeholder="Title" :total="array_sum($counts)">
    @can('create', App\Models\DonorPolicy::class)<x-slot:actions><x-button :href="route('donor-policies.create')" icon="upload">Upload guidance</x-button></x-slot:actions> @endcan
    @if($donors->isNotEmpty())
        <x-slot:filters>
            <label class="flex items-center"><span class="sr-only">Donor</span>
                <select name="donor_id" class="select h-[38px] max-w-[190px] rounded-[10px] border-0 bg-white text-[13.5px] text-foreground" x-data x-on:change="$el.form.submit()">
                    <option value="">All donors</option>
                    @foreach($donors as $donor)<option value="{{ $donor->id }}" @selected((string) request('donor_id') === (string) $donor->id)>{{ $donor->acronym ?: $donor->name }}</option>@endforeach
                </select>
            </label>
        </x-slot:filters>
    @endif
    @if($policies->isEmpty())
        <x-staff-empty icon="book" :title="$searching ? 'No guidance matches' : 'No guidance yet'">
            @if($searching) Nothing matches these filters. <a href="{{ route('donor-policies.index') }}" class="font-medium text-primary hover:underline">Show all guidance</a>
            @else GMU uploads each donor’s policies, grant conditions and templates here. They appear as soon as GMU adds the first one. @endif
        </x-staff-empty>
    @else
        <ul class="grid gap-4 xl:grid-cols-2">
            @foreach($policies as $policy)
                <li><x-file-card :href="route('donor-policies.show', $policy)" :file="$policy->file_name" :title="$policy->title" :edit="$user->can('update', $policy) ? route('donor-policies.edit', $policy) : null" :edit-label="'Edit ' . $policy->title">{{ $policy->donor?->name ?? 'All donors' }}<br>{{ DonorLook::POLICY_TYPES[$policy->policy_type] ?? Str::headline($policy->policy_type) }}, version {{ $policy->version }}{{ $policy->effective_date ? ', from ' . DonorLook::date($policy->effective_date) : '' }}</x-file-card></li>
            @endforeach
        </ul>
        @if($policies->hasPages())<div class="mt-5">{{ $policies->links() }}</div>@endif
    @endif
</x-staff-list>
