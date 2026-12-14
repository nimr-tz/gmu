@extends('layouts.app')

{{--
    A researcher's profile, from the owner's external grant pages design ("Researcher
    profile"): about, grants led and proposal history, publications, then expertise,
    qualifications, contact and the conflict-of-interest declaration. Disclosures are seen
    only by the researcher and the Coordinator who reviews them.
--}}

@php
    use App\Support\DonorLook;
    $viewer = auth()->user();
    $expertise = collect($profile?->expertise_areas ?? []);
    $quals = collect($profile?->qualifications ?? []);
    $pubs = collect($profile?->publications ?? []);
    $centre = $profile?->research_center ?: $user->research_center;
    $position = $profile?->position ?: ($user->designation ?: $user->role?->display_name);
    $latest = $fcois->first();
    $own = $viewer->id === $user->id;
    // Names are often stored with their title already ("Dr Fatuma Mchome"): add it only once.
    $honorific = rtrim((string) $profile?->title, '.');
    $display = $honorific && ! Str::startsWith($user->name, [$honorific . ' ', $honorific . '. ']) ? $honorific . ' ' . $user->name : $user->name;
@endphp

@section('title', $user->name)
@section('context', ($own ? 'Account · Researcher profile' : 'Resources · Researcher profiles · ' . $user->name))
@section('band', $own ? 'bg-blue-700' : DonorLook::band($viewer))

@section('content')
<x-page-header :title="$display" :description="collect([$position, $centre])->filter()->implode(' · ')">
    @if($canEdit)
        <x-slot:actions><x-button :href="route('researchers.edit', $user)" icon="pencil">Edit profile</x-button></x-slot:actions>
    @endif
</x-page-header>

<div class="flex flex-wrap items-start gap-4">
    <div class="flex min-w-0 flex-[999_1_560px] flex-col gap-4">
        <x-card title="About">
            @if($profile?->bio)
                <p class="whitespace-pre-line text-sm leading-[22px] text-gray-700">{{ $profile->bio }}</p>
            @else
                <p class="text-sm text-muted-foreground">No biography yet.{{ $canEdit ? ' Add one from Edit profile; GMU reads it when building proposal teams.' : '' }}</p>
            @endif
        </x-card>

        <x-card title="Grants led and proposal history" flush>
            @if($proposals->isEmpty())
                <x-empty icon="file-text" title="No proposals yet">Donor proposals this researcher leads appear here, with what became of them.</x-empty>
            @else
                <div class="overflow-x-auto">
                    <table class="data-table min-w-[560px]">
                        <thead><tr><th class="w-[58%]">Grant or proposal</th><th>Role</th><th>Outcome</th></tr></thead>
                        <tbody>
                            @foreach($proposals as $proposal)
                                @php
                                    $award = $proposal->award;
                                    [$oLabel, $oTone] = $award ? array_slice(DonorLook::awardHealth($award), 1) : DonorLook::proposalStage($proposal);
                                    if ($award && in_array(DonorLook::awardHealth($award)[0], ['ontrack', 'atrisk', 'offtrack'], true)) { [$oLabel, $oTone] = ['Active award', 'ok']; }
                                    $canOpen = $award ? $viewer->can('view', $award) : $viewer->can('view', $proposal);
                                @endphp
                                <tr>
                                    <td>
                                        <div class="flex min-w-0 flex-col">
                                            @if($canOpen)
                                                <a href="{{ $award ? route('awards.show', $award) : route('proposals.show', $proposal) }}" class="font-medium text-foreground hover:text-primary">{{ $award?->title ?? $proposal->title }}</a>
                                            @else
                                                <span class="font-medium">{{ $award?->title ?? $proposal->title }}</span>
                                            @endif
                                            <span class="text-[12.5px] text-muted-foreground"><span class="font-mono">{{ $award ? $award->reference() : $proposal->reference() }}</span> · {{ ($award?->donor ?? $proposal->fundingCall?->donor)?->name ?? 'No donor' }}</span>
                                        </div>
                                    </td>
                                    <td>Lead PI</td>
                                    <td><x-badge :tone="$oTone" dot>{{ $oLabel }}</x-badge></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-card>

        <x-card title="Publications" :description="$pubs->isEmpty() ? null : $pubs->count() . ' in all'" flush>
            @if($pubs->isEmpty())
                <x-empty icon="book" title="No publications listed">{{ $canEdit ? 'Add them from Edit profile.' : 'None recorded on this profile.' }}</x-empty>
            @else
                <div class="overflow-x-auto">
                    <table class="data-table min-w-[560px]">
                        <thead><tr><th class="w-[60%]">Publication</th><th>Journal</th><th class="text-right">Year</th></tr></thead>
                        <tbody>
                            @foreach($pubs->sortByDesc('year') as $pub)
                                <tr>
                                    <td>
                                        <div class="flex min-w-0 flex-col">
                                            <span class="font-medium">{{ $pub['title'] ?? 'Untitled' }}</span>
                                            @if(! empty($pub['doi']))<span class="font-mono text-xs text-muted-foreground">DOI {{ $pub['doi'] }}</span>@endif
                                        </div>
                                    </td>
                                    <td class="text-gray-700">{{ $pub['journal'] ?? '—' }}</td>
                                    <td class="num">{{ $pub['year'] ?? '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-card>
    </div>

    <div class="flex min-w-0 flex-[1_1_320px] flex-col gap-4">
        <x-card title="Expertise">
            @if($expertise->isEmpty())
                <p class="text-sm text-muted-foreground">None listed.</p>
            @else
                <div class="flex flex-wrap gap-1.5">
                    @foreach($expertise as $area)
                        <span class="inline-flex h-6 items-center rounded-md bg-gray-100 px-2 text-[12.5px] font-medium text-gray-700">{{ $area }}</span>
                    @endforeach
                </div>
            @endif
        </x-card>

        <x-card title="Qualifications">
            @if($quals->isEmpty())
                <p class="text-sm text-muted-foreground">None listed.</p>
            @else
                <dl class="flex flex-col gap-3">
                    @foreach($quals as $q)
                        <div class="flex flex-col">
                            <dt class="text-[13.5px] font-medium">{{ collect([$q['degree'] ?? null, $q['field'] ?? null])->filter()->implode(', ') }}</dt>
                            <dd class="text-[12.5px] text-muted-foreground">{{ collect([$q['institution'] ?? null, $q['year'] ?? null])->filter()->implode(', ') ?: '—' }}</dd>
                        </div>
                    @endforeach
                </dl>
            @endif
        </x-card>

        <x-card title="Contact">
            <dl class="flex flex-col gap-3">
                <div class="flex items-baseline justify-between gap-3">
                    <dt class="text-[13px] text-muted-foreground">Email</dt>
                    <dd class="min-w-0 truncate text-right text-[13.5px] font-medium"><a href="mailto:{{ $user->email }}" class="text-primary hover:underline">{{ $user->email }}</a></dd>
                </div>
                @if($profile?->phone ?: $user->phone)
                    <div class="flex items-baseline justify-between gap-3">
                        <dt class="text-[13px] text-muted-foreground">Phone</dt>
                        <dd class="text-right text-[13.5px] font-medium">{{ $profile?->phone ?: $user->phone }}</dd>
                    </div>
                @endif
                <div class="flex items-baseline justify-between gap-3">
                    <dt class="text-[13px] text-muted-foreground">ORCID</dt>
                    <dd class="text-right font-mono text-xs">
                        @if($profile?->orcid_id)<a href="https://orcid.org/{{ $profile->orcid_id }}" class="text-primary hover:underline" rel="noopener" target="_blank">{{ $profile->orcid_id }}</a>@else — @endif
                    </dd>
                </div>
                @if($profile?->linkedin_url || $profile?->researchgate_url)
                    <div class="flex items-baseline justify-between gap-3">
                        <dt class="text-[13px] text-muted-foreground">Links</dt>
                        <dd class="text-right text-[13.5px] font-medium">
                            {!! collect([
                                $profile->linkedin_url ? '<a href="' . e($profile->linkedin_url) . '" class="text-primary hover:underline" rel="noopener" target="_blank">LinkedIn</a>' : null,
                                $profile->researchgate_url ? '<a href="' . e($profile->researchgate_url) . '" class="text-primary hover:underline" rel="noopener" target="_blank">ResearchGate</a>' : null,
                            ])->filter()->implode(' · ') !!}
                        </dd>
                    </div>
                @endif
            </dl>
        </x-card>

        @if($canSeeFcoi)
            <x-card title="Conflict of interest" description="Seen by {{ $own ? 'you' : 'the researcher' }} and the Coordinator only" flush>
                @if($fcois->isEmpty())
                    <p class="px-5 py-4 text-sm text-muted-foreground">No declaration on record. A declaration is renewed every year.</p>
                @else
                    <ul class="divide-y divide-border">
                        @foreach($fcois as $fcoi)
                            <li class="flex flex-col gap-1.5 px-5 py-3.5">
                                <div class="flex items-start gap-2">
                                    <span class="min-w-0 flex-1 text-[13.5px] font-medium">{{ $fcoi->disclosure_year }} · {{ $fcoi->has_conflict ? 'Interest declared' : 'Declared, none' }}</span>
                                    <x-badge :tone="$fcoi->status === 'cleared' ? 'ok' : ($fcoi->status === 'submitted' ? 'warn' : 'neutral')" dot>{{ ['submitted' => 'Waiting on the Coordinator', 'reviewed' => 'Reviewed', 'cleared' => 'Cleared'][$fcoi->status] ?? Str::headline($fcoi->status) }}</x-badge>
                                </div>
                                <span class="text-[12.5px] text-muted-foreground">{{ $fcoi->proposal ? 'For ' . Str::limit($fcoi->proposal->title, 50) : 'Annual declaration' }} · {{ DonorLook::date($fcoi->updated_at) }}</span>
                                @if($fcoi->conflict_description)<p class="text-[13px] leading-5 text-gray-700">{{ $fcoi->conflict_description }}</p>@endif
                                @if($fcoi->management_plan)<p class="text-[13px] leading-5 text-gray-700"><span class="text-muted-foreground">Management plan:</span> {{ $fcoi->management_plan }}</p>@endif
                                @if($fcoi->reviewer_notes)<p class="text-[13px] leading-5 text-gray-700"><span class="text-muted-foreground">Coordinator:</span> {{ $fcoi->reviewer_notes }}</p>@endif
                                @if($viewer->can('review', $fcoi) && in_array($fcoi->status, ['submitted', 'reviewed'], true))
                                    <form method="POST" action="{{ route('fcoi.review', $fcoi) }}" class="mt-1 flex flex-wrap items-center gap-2">
                                        @csrf @method('PATCH')
                                        <select name="status" class="select select-sm w-36" aria-label="Decision">
                                            <option value="reviewed">Mark reviewed</option>
                                            <option value="cleared">Clear</option>
                                        </select>
                                        <input name="reviewer_notes" class="input input-sm min-w-0 flex-1" placeholder="Note (optional)" aria-label="Note">
                                        <x-button type="submit" variant="primary" size="sm">Record</x-button>
                                    </form>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
                @if($canEdit)
                    <x-slot:footer class="bg-card">
                        <form method="POST" action="{{ route('researchers.fcoi.store', $user) }}" class="flex flex-col gap-3 py-1.5 text-foreground" x-data="{ conflict: '0' }">
                            @csrf
                            <span class="text-[13px] font-medium">Make a declaration</span>
                            <div class="grid gap-3 sm:grid-cols-[100px_1fr]">
                                <x-field label="Year" name="disclosure_year">
                                    <input id="disclosure_year" type="number" name="disclosure_year" class="input" value="{{ now()->year }}" min="2000" max="2100" required>
                                </x-field>
                                <x-field label="Any financial interest?" name="has_conflict">
                                    <select id="has_conflict" name="has_conflict" class="select" x-model="conflict" required>
                                        <option value="0">None to declare</option>
                                        <option value="1">Yes, I have an interest to declare</option>
                                    </select>
                                </x-field>
                            </div>
                            <div x-cloak x-show="conflict === '1'" class="flex flex-col gap-3">
                                <x-field label="What the interest is" name="conflict_description">
                                    <textarea id="conflict_description" name="conflict_description" rows="2" class="textarea"></textarea>
                                </x-field>
                                <x-field label="How you will manage it" name="management_plan">
                                    <textarea id="management_plan" name="management_plan" rows="2" class="textarea"></textarea>
                                </x-field>
                            </div>
                            <x-button type="submit" variant="primary" class="self-start">Submit declaration</x-button>
                        </form>
                    </x-slot:footer>
                @endif
            </x-card>
        @endif
    </div>
</div>
@endsection
