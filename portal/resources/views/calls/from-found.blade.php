@extends('layouts.app')

{{--
    A found call on its way to staff. Step 2 (check): each fact with the funder's words, for GMU to
    compare with the funder's page and confirm or correct, one at a time. Step 3 (post) opens only
    when all are checked: the checked facts, then the rest of the posting form. Expects $found,
    $step, $donors and $draftOnly (the donor pages are switched off, so staff could not open it).
--}}
@php
    use App\Models\FoundCall;
    $checking = $step === 'check';
    $left = $found->leftToCheck();
@endphp

@section('title', $checking ? 'Check a found call' : 'Post a found call')
@section('context', 'Donor funding · Found calls · ' . ($checking ? 'Check the facts' : 'Post'))
@section('band', \App\Support\DonorLook::band(auth()->user()))

@section('content')
<x-page-header :title="$found->title" :description="$found->funder" />

<div class="flex flex-col gap-4" x-data="{ no: false, why: '' }">
    <div class="flex flex-wrap items-center justify-between gap-4 rounded-xl border border-border bg-card px-5 py-4">
        @include('calls.partials.found-steps', ['on' => $step])
        <x-button variant="danger" x-show="! no" x-on:click="no = true; $nextTick(() => $refs.reason.focus())">Dismiss this call</x-button>
    </div>
    @include('calls.partials.dismiss-found')

    @if($checking)
        <x-card title="Compare each fact with the funder’s page" description="Open the page, find each fact on it, and confirm it here or correct it. Your name is kept beside what you check." flush>
            <x-slot:actions><x-button variant="primary" :href="$found->link" target="_blank" rel="noopener" icon="external-link">Open the funder’s page</x-button></x-slot:actions>
            <div class="divide-y divide-border">
                @foreach(FoundCall::FACTS as $key => $label)
                    @php
                        $fact = $found->fact($key);
                        $by = $found->checked($key);
                        $lacks = $found->lacks($key);
                        $again = old('fact') === $key;                       // sent with a mistake: open, as it was typed
                        $was = fn ($name, $now) => $again ? old($name) : $now;
                        $must = $lacks && $key === 'eligibility';            // nothing to confirm until GMU writes it
                    @endphp
                    <form method="POST" action="{{ route('found-calls.check', $found) }}" id="fact-{{ $key }}" x-data="{ fix: {{ $again || $must ? 'true' : 'false' }} }" class="grid scroll-mt-20 gap-x-8 gap-y-3 px-5 py-5 lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_230px]">
                        @csrf
                        <input type="hidden" name="fact" value="{{ $key }}">
                        <div class="min-w-0">
                            <h2 class="flex items-center gap-2 text-[13px] text-muted-foreground">@if($by)<x-icon name="check-circle" class="size-4 text-pass" />@endif{{ $label }}</h2>
                            <p x-show="! fix" class="mt-1 break-words text-[16px] font-semibold leading-snug">{{ $lacks ? ($by ? 'The funder does not say' : 'The search did not find it') : ($key === 'link' ? $found->link : $fact['value']) }}</p>
                            <div x-show="fix" @unless($again || $must) x-cloak @endunless class="mt-2 flex max-w-md flex-col gap-2">
                                @switch($key)
                                    @case('link')
                                        <input type="url" name="link" class="input" value="{{ $was('link', $found->link) }}" required maxlength="500" aria-label="Call page">
                                        <p class="help">A different page means checking the other facts again.</p>
                                        @break
                                    @case('deadline')
                                        <input type="date" name="deadline" class="input max-w-[200px]" value="{{ $was('deadline', $found->deadline->toDateString()) }}" required aria-label="Deadline">
                                        @break
                                    @case('amount')
                                        <div class="flex gap-2">
                                            <input name="currency" class="input w-[72px] shrink-0 uppercase" value="{{ $was('currency', $found->currency ?: 'USD') }}" maxlength="3" aria-label="Currency, three letters">
                                            <input type="number" step="0.01" min="0" name="amount" class="input font-mono text-[13px]" value="{{ $was('amount', $found->amount !== null ? (float) $found->amount : null) }}" aria-label="Most for one award">
                                        </div>
                                        <p class="help">The most for one award. Leave it empty if the funder does not say.</p>
                                        @break
                                    @case('per_institution')
                                        <div class="flex gap-2" x-data="{ limit: @js($was('per_institution', $found->per_institution)) }">
                                            <select name="per_institution" x-model="limit" class="select" aria-label="Limit per institution">
                                                @foreach(['limited' => 'A set number', 'no_limit' => 'No limit', 'not_stated' => 'The funder does not say'] as $value => $words)<option value="{{ $value }}" @selected($was('per_institution', $found->per_institution) === $value)>{{ $words }}</option>@endforeach
                                            </select>
                                            <input x-show="limit === 'limited'" type="number" min="1" max="100" name="per_institution_count" class="input w-[90px] shrink-0" value="{{ $was('per_institution_count', $found->per_institution_count ?: 1) }}" aria-label="How many applications">
                                        </div>
                                        @break
                                    @case('stages')
                                        <div class="flex flex-col gap-2" x-data="{ stages: @js($was('stages', $found->stages)) }">
                                            <select name="stages" x-model="stages" class="select" aria-label="Stages">
                                                @foreach(['one' => 'One stage', 'letter_of_intent_first' => 'A letter of intent first', 'not_stated' => 'The funder does not say'] as $value => $words)<option value="{{ $value }}" @selected($was('stages', $found->stages) === $value)>{{ $words }}</option>@endforeach
                                            </select>
                                            <label x-show="stages === 'letter_of_intent_first'" class="flex items-center gap-2 text-[13px]">First stage closes <input type="date" name="loi_deadline" class="input max-w-[180px]" value="{{ $was('loi_deadline', $found->loi_deadline?->toDateString()) }}"></label>
                                        </div>
                                        @break
                                    @case('eligibility')
                                        <textarea name="eligibility" rows="3" class="textarea" required maxlength="2000" aria-label="Who can apply">{{ $was('eligibility', $found->eligibility) }}</textarea>
                                        <p class="help">Who the funder allows to apply. Staff will read this.</p>
                                        @break
                                @endswitch
                            </div>
                            @if($by && isset($fact['was']))<p class="mt-1 text-[13px] text-muted-foreground">{{ $fact['was'] === 'Not stated' ? 'The search did not find it.' : 'The search had: ' . $fact['was'] }}</p>@endif
                        </div>
                        <div class="min-w-0 text-[13.5px] leading-relaxed">
                            @if($fact['quote'])
                                <p class="text-[13px] text-muted-foreground">The funder’s words</p>
                                <p class="mt-1 text-pretty text-gray-800">“{{ $fact['quote'] }}”</p>
                            @endif
                            @unless($by)
                                @if($fact['confirmed'])<p class="mt-1 text-[13px] text-muted-foreground">{{ $key === 'link' ? 'The portal opened this page.' : 'The portal found these words on the page.' }}{{ $key === 'link' ? ' Check that it is the call itself.' : '' }}</p>
                                @elseif($lacks)<p class="text-[13px] text-muted-foreground">Look for it on the funder’s page.</p>
                                @else<p class="mt-1 flex gap-1.5 text-[13px] text-warn-ink"><x-icon name="alert-triangle" class="mt-0.5 size-4 shrink-0" />{{ $fact['why'] ?? 'Compare this with the funder’s page.' }}</p>@endif
                            @endunless
                        </div>
                        <div class="flex flex-col items-start gap-1.5 lg:items-stretch">
                            @if($by)
                                <div x-show="! fix">
                                    <p class="text-[13.5px] font-medium text-pass-ink">Checked</p>
                                    <p class="text-[13px] text-muted-foreground">{{ $by['name'] }}, {{ \Illuminate\Support\Carbon::parse($by['at'])->format('j M Y H:i') }}</p>
                                    <div class="mt-1.5 flex gap-3 text-[13px] font-medium"><button type="button" x-on:click="fix = true" class="text-office hover:underline">Correct it</button><button type="submit" name="undo" value="1" formnovalidate class="text-muted-foreground hover:underline">Undo</button></div>
                                </div>
                            @else
                                <x-button type="submit" variant="primary" size="lg" x-show="! fix">{{ $key === 'eligibility' ? 'Yes, NIMR can apply' : ($lacks ? 'The funder does not say' : 'It matches the page') }}</x-button>
                                <x-button size="lg" x-show="! fix" x-on:click="fix = true">{{ $lacks ? 'I found it' : ($key === 'eligibility' ? 'Correct the wording' : 'Correct it') }}</x-button>
                                @if($key === 'eligibility')<x-button size="lg" variant="danger" x-on:click="no = true; why = 'NIMR cannot apply.'; $nextTick(() => { $refs.reason.scrollIntoView({ block: 'center' }); $refs.reason.focus() })">No, NIMR cannot</x-button>@endif
                            @endif
                            <x-button type="submit" variant="primary" size="lg" x-show="fix" x-cloak>{{ $key === 'eligibility' ? 'Save. NIMR can apply' : 'Save the correction' }}</x-button>
                            @unless($must)<x-button variant="ghost" size="lg" x-show="fix" x-cloak x-on:click="$root.reset(); fix = false">Cancel</x-button>@endunless
                        </div>
                    </form>
                @endforeach
            </div>
            @if(count($found->sources ?? []))
                <p class="flex flex-wrap gap-x-3 gap-y-1 border-t border-border px-5 py-3.5 text-[13px] text-muted-foreground">The search also read:
                    @foreach($found->sources as $source)<a href="{{ $source }}" target="_blank" rel="noopener" class="text-office hover:underline">{{ Str::limit(preg_replace('#^https?://(www\.)?#', '', $source), 60) }}</a>@endforeach
                </p>
            @endif
        </x-card>
        @unless($left)<div class="flex justify-end"><x-button variant="primary" size="lg" :href="route('found-calls.show', $found)" iconRight="arrow-right">Go on to post it</x-button></div>@endunless
    @else
        <x-card title="Checked on the funder’s page" description="Posted as they stand here. To change one, check it again.">
            <x-slot:actions><x-button :href="route('found-calls.show', [$found, 'step' => 'check'])">Change a fact</x-button></x-slot:actions>
            <dl class="grid gap-x-8 gap-y-4 sm:grid-cols-2 xl:grid-cols-3">
                @foreach(FoundCall::FACTS as $key => $label)
                    @php $by = $found->checked($key); @endphp
                    <div class="min-w-0"><dt class="text-[13px] text-muted-foreground">{{ $key === 'eligibility' ? 'Who can apply' : $label }}</dt><dd class="mt-0.5 break-words text-[14.5px] font-medium">{{ $found->lacks($key) ? 'The funder does not say' : $found->fact($key)['value'] }}</dd><dd class="mt-0.5 text-[12.5px] text-muted-foreground">Checked by {{ $by['name'] }}, {{ \Illuminate\Support\Carbon::parse($by['at'])->format('j M Y') }}</dd></div>
                @endforeach
            </dl>
        </x-card>
        <form method="POST" action="{{ route('found-calls.post', $found) }}" enctype="multipart/form-data" class="flex flex-col gap-4">
            @csrf
            @include('calls._form')
            @if($draftOnly)<x-alert tone="neutral" title="This call will be saved as a draft">Staff cannot open donor calls yet, because the donor funding pages are switched off. Nobody is told about it.</x-alert>@endif
            <div class="flex flex-wrap items-center justify-end gap-2 pt-1">
                @unless($draftOnly)<p class="mr-2 text-[13px] text-muted-foreground">If the status is Open, all staff are told in the portal.</p>@endunless
                <x-button :href="route('dashboard', ['pile' => 'found', 'call' => $found->id])">Not yet</x-button>
                <x-button type="submit" variant="primary">{{ $draftOnly ? 'Save the call as a draft' : 'Post funding call' }}</x-button>
            </div>
        </form>
    @endif
</div>
@endsection
