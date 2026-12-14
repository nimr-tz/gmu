@extends('layouts.app')

{{--
    The researcher profile form, from the owner's external grant pages design ("Edit
    researcher profile"): about, expertise and qualifications, publications, and contact.
    Qualifications and publications are lists you can add to and remove from.
--}}

@php
    $own = auth()->id() === $user->id;
    $rows = function (string $prefix, array $fields, ?array $saved) {
        if (old($prefix . $fields[0])) {
            return collect(old($prefix . $fields[0]))->keys()->map(fn ($i) => collect($fields)->mapWithKeys(fn ($f) => [$f => old($prefix . $f . '.' . $i, '')])->all())->values()->all();
        }
        $list = collect($saved ?? [])->map(fn ($r) => collect($fields)->mapWithKeys(fn ($f) => [$f => (string) ($r[$f] ?? '')])->all())->values()->all();
        return $list ?: [array_fill_keys($fields, '')];
    };
    $quals = $rows('qual_', ['degree', 'field', 'institution', 'year'], $profile->qualifications);
    $pubs = $rows('pub_', ['title', 'journal', 'year', 'doi'], $profile->publications);
@endphp

@section('title', 'Edit researcher profile')
@section('context', ($own ? 'Account · Researcher profile · Edit' : 'Resources · Researcher profiles · ' . $user->name . ' · Edit'))
@section('band', $own ? 'bg-blue-700' : \App\Support\DonorLook::band(auth()->user()))

@section('content')
<x-page-header title="Edit researcher profile" :description="$own ? 'GMU sees this profile when it builds proposal teams' : $user->name . ' · GMU sees this profile when it builds proposal teams'" />

<form method="POST" action="{{ route('researchers.update', $user) }}" class="flex flex-col gap-4">
    @csrf @method('PUT')

    <x-card title="About">
        <div class="grid gap-4 sm:grid-cols-2">
            <x-field label="Title" name="title">
                <select id="title" name="title" class="select">
                    <option value="">None</option>
                    @foreach(['Dr', 'Prof', 'Mr', 'Ms', 'Mrs'] as $t)
                        <option value="{{ $t }}" @selected(rtrim((string) old('title', $profile->title), '.') === $t)>{{ $t }}</option>
                    @endforeach
                </select>
            </x-field>
            <x-field label="Position" name="position">
                <input id="position" name="position" class="input" value="{{ old('position', $profile->position ?? $user->designation) }}" maxlength="255" list="designations">
                <datalist id="designations">@foreach(config('gmu.designations') as $d)<option value="{{ $d }}">@endforeach</datalist>
            </x-field>
            <x-field label="Department" name="department">
                <input id="department" name="department" class="input" value="{{ old('department', $profile->department ?? $user->department) }}" maxlength="255">
            </x-field>
            <x-field label="Centre" name="research_center">
                <select id="research_center" name="research_center" class="select">
                    <option value="">Choose a centre</option>
                    @foreach(config('gmu.centres') as $centre)
                        <option value="{{ $centre }}" @selected(old('research_center', $profile->research_center ?? $user->research_center) === $centre)>{{ $centre }}</option>
                    @endforeach
                </select>
            </x-field>
            <x-field label="Biography" name="bio" class="sm:col-span-2" help="A few lines: your role, what you work on and with whom">
                <textarea id="bio" name="bio" rows="4" class="textarea" maxlength="3000">{{ old('bio', $profile->bio) }}</textarea>
            </x-field>
        </div>
    </x-card>

    <x-card title="Expertise and qualifications">
        <div class="flex flex-col gap-4">
            <x-field label="Expertise" name="expertise_areas" help="Separate with commas">
                <input id="expertise_areas" name="expertise_areas" class="input" value="{{ old('expertise_areas', implode(', ', $profile->expertise_areas ?? [])) }}" placeholder="HIV care, implementation science">
            </x-field>
            <div x-data="{ rows: @js($quals) }" class="flex flex-col gap-2">
                <span class="label">Qualifications</span>
                <template x-for="(row, i) in rows" :key="i">
                    <div class="grid gap-2 sm:grid-cols-[1fr_1.4fr_1.4fr_90px_32px]">
                        <input class="input" :name="'qual_degree[' + i + ']'" x-model="row.degree" placeholder="PhD" aria-label="Degree">
                        <input class="input" :name="'qual_field[' + i + ']'" x-model="row.field" placeholder="Public health" aria-label="Field">
                        <input class="input" :name="'qual_institution[' + i + ']'" x-model="row.institution" placeholder="Institution" aria-label="Institution">
                        <input class="input font-mono text-[13px]" type="number" min="1950" max="2100" :name="'qual_year[' + i + ']'" x-model="row.year" placeholder="Year" aria-label="Year">
                        <x-button variant="ghost" size="icon" icon="x" x-on:click="rows.splice(i, 1)" aria-label="Remove this qualification" />
                    </div>
                </template>
                <x-button variant="ghost" icon="plus" class="self-start" x-on:click="rows.push({ degree: '', field: '', institution: '', year: '' })">Add a qualification</x-button>
            </div>
        </div>
    </x-card>

    <x-card title="Publications">
        <div x-data="{ rows: @js($pubs) }" class="flex flex-col gap-2">
            <div class="hidden gap-2 text-[12.5px] text-muted-foreground sm:grid sm:grid-cols-[2.2fr_1.4fr_90px_1.2fr_32px]"><span>Title</span><span>Journal</span><span>Year</span><span>DOI</span><span></span></div>
            <template x-for="(row, i) in rows" :key="i">
                <div class="grid gap-2 sm:grid-cols-[2.2fr_1.4fr_90px_1.2fr_32px]">
                    <input class="input" :name="'pub_title[' + i + ']'" x-model="row.title" aria-label="Title">
                    <input class="input" :name="'pub_journal[' + i + ']'" x-model="row.journal" aria-label="Journal">
                    <input class="input font-mono text-[13px]" type="number" min="1950" max="2100" :name="'pub_year[' + i + ']'" x-model="row.year" aria-label="Year">
                    <input class="input font-mono text-[13px]" :name="'pub_doi[' + i + ']'" x-model="row.doi" placeholder="10.0000/…" aria-label="DOI">
                    <x-button variant="ghost" size="icon" icon="x" x-on:click="rows.splice(i, 1)" aria-label="Remove this publication" />
                </div>
            </template>
            <x-button variant="ghost" icon="plus" class="self-start" x-on:click="rows.push({ title: '', journal: '', year: '', doi: '' })">Add a publication</x-button>
        </div>
    </x-card>

    <x-card title="Contact and links">
        <div class="grid gap-4 sm:grid-cols-2">
            <x-field label="Phone" name="phone">
                <input id="phone" name="phone" class="input" value="{{ old('phone', $profile->phone ?? $user->phone) }}" maxlength="30">
            </x-field>
            <x-field label="ORCID iD" name="orcid_id" help="In the form 0000-0000-0000-0000">
                <input id="orcid_id" name="orcid_id" class="input font-mono text-[13px]" value="{{ old('orcid_id', $profile->orcid_id) }}" placeholder="0000-0000-0000-0000" @error('orcid_id') aria-invalid="true" @enderror>
            </x-field>
            <x-field label="LinkedIn" name="linkedin_url">
                <input id="linkedin_url" type="url" name="linkedin_url" class="input" value="{{ old('linkedin_url', $profile->linkedin_url) }}" placeholder="https://">
            </x-field>
            <x-field label="ResearchGate" name="researchgate_url">
                <input id="researchgate_url" type="url" name="researchgate_url" class="input" value="{{ old('researchgate_url', $profile->researchgate_url) }}" placeholder="https://">
            </x-field>
        </div>
    </x-card>

    <div class="flex flex-wrap justify-end gap-2 pt-1">
        <x-button :href="route('researchers.show', $user)">Cancel</x-button>
        <x-button type="submit" variant="primary">Save profile</x-button>
    </div>
</form>
@endsection
