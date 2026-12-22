{{--
    A donor call as staff read it, shaped like a seed grant call's page: the band in the donor
    violet (grey once it is over), the facts lifted over it, the call to read, and beside it the
    one thing they can do: say they are interested, or see what became of that.
--}}
@php
    use App\Support\DonorLook;
    $over = $past || $stTone === 'neutral';
    $facts = [
        ['Budget', $call->estimated_budget !== null ? DonorLook::shortMoney($call->estimated_budget, $call->currency) : 'Not given', $call->estimated_budget !== null ? DonorLook::money($call->estimated_budget, $call->currency) : null],
        ['Donor', $call->donor?->acronym ?: ($call->donor?->name ?? 'Not recorded'), $call->donor?->acronym ? $call->donor->name : null],
        ['Theme', $call->theme ?: 'Any', $call->solicitation_number ? 'Solicitation ' . $call->solicitation_number : null],
    ];
    $n = $call->interests()->count(); $p = $call->proposals->count();
    $state = $userInterest ? (['selected' => ['You are on the proposal team', 'ok', 'GMU selected you' . ($userInterest->gmu_notes ? ': ' . $userInterest->gmu_notes : '.')], 'not_selected' => ['Not selected this time', 'neutral', 'GMU did not select you for this team.']][$userInterest->status]
        ?? ['Waiting on GMU', 'warn', 'GMU reads every one before it selects the team, and tells you by email.']) : null;
@endphp
<div class="{{ $over ? 'tint-closed' : 'tint-4' }}">
    <x-staff-band :title="$call->title" :hue="$over ? 'tint-closed' : 'tint-4'" :description="($call->donor?->name ?? 'No donor recorded') . ', posted by GMU on ' . DonorLook::date($call->created_at)">
        <x-slot:chips><span class="rounded-md bg-white/15 px-1.5 py-0.5 font-mono text-xs font-medium">{{ $call->reference() }}</span><span class="inline-flex h-[22px] items-center rounded-md bg-white px-2 text-xs font-medium text-tint-ink">{{ $stLabel }}</span></x-slot:chips>
    </x-staff-band>

    <dl class="grid grid-cols-2 gap-3.5 xl:grid-cols-4">
        <div class="rounded-[16px] bg-tint-solid px-5 py-4 text-white shadow-lift">
            <dt class="text-[13px]">{{ $over ? 'Closed' : 'Closes' }}</dt>
            <dd class="mt-1 text-[22px] font-semibold tracking-[-0.02em] tabular-nums">{{ $call->deadline ? DonorLook::date($call->deadline) : 'No date yet' }}</dd>
            @if(! $over && $call->deadline)<dd class="mt-1 text-[13px]"><x-countdown :to="$call->deadline->copy()->endOfDay()" class="font-medium" /></dd>@endif
        </div>
        @foreach($facts as [$label, $value, $note])
            <div class="min-w-0 rounded-[16px] border border-border bg-card px-5 py-4 shadow-lift"><dt class="text-[13px] text-muted-foreground">{{ $label }}</dt><dd class="mt-1 text-[22px] font-semibold leading-tight tracking-[-0.02em] tabular-nums">{{ $value }}</dd>@if($note)<dd class="mt-1 text-[12.5px] text-muted-foreground">{{ $note }}</dd>@endif</div>
        @endforeach
    </dl>

    <div class="mt-8 grid items-start gap-8 xl:grid-cols-[minmax(0,1fr)_400px] xl:gap-10">
        <div class="flex flex-col gap-9">
            <section class="flex flex-col gap-3">
                <h2 class="text-[19px] font-semibold tracking-[-0.015em]">What the donor is looking for</h2>
                <p class="max-w-[760px] whitespace-pre-line text-pretty text-[15px] leading-[1.65] text-gray-700">{{ $call->description ?: 'GMU has not added a description. The call document has the full text.' }}</p>
                @if($call->link)<p><a href="{{ $call->link }}" target="_blank" rel="noopener" class="inline-flex items-center gap-1.5 text-[14px] font-medium text-tint-ink hover:underline">Read the call on the donor’s page<x-icon name="external-link" class="size-4" /></a></p>@endif
            </section>
            @if($call->eligibility)
                <section class="flex flex-col gap-3">
                    <h2 class="text-[19px] font-semibold tracking-[-0.015em]">Who can apply</h2>
                    <div class="flex max-w-[760px] items-start gap-3 rounded-[14px] border border-tint-line bg-tint p-4 text-[14px] leading-normal"><span class="grid size-[22px] shrink-0 place-items-center rounded-full bg-tint-solid text-white"><x-icon name="check" class="size-3" /></span><p class="whitespace-pre-line">{{ $call->eligibility }}</p></div>
                </section>
            @endif
            <section class="flex flex-col gap-3">
                <h2 class="text-[19px] font-semibold tracking-[-0.015em]">Call document</h2>
                @if($file)
                    <a href="{{ route('calls.document', $call) }}" class="group flex max-w-[760px] items-center gap-4 rounded-[14px] border border-border p-4 hover:bg-muted">
                        <span class="grid size-12 shrink-0 place-items-center rounded-xl bg-tint-ink font-mono text-[12px] font-semibold text-white">{{ strtoupper(pathinfo($file, PATHINFO_EXTENSION)) }}</span>
                        <span class="min-w-0 flex-1"><b class="block truncate text-[14px] font-semibold">{{ $file }}</b><span class="text-[13px] text-muted-foreground">The donor’s full text</span></span>
                        <span class="inline-flex items-center gap-1.5 text-[13.5px] font-medium text-primary group-hover:underline"><x-icon name="download" class="size-4" />Download</span>
                    </a>
                @else
                    <p class="text-[14px] text-muted-foreground">No call document yet. GMU adds it when the donor publishes one.</p>
                @endif
            </section>
        </div>

        <div class="flex flex-col gap-4 xl:sticky xl:top-16">
            @if($state)
                <section class="rounded-[16px] border border-border bg-card p-5 shadow-xs">
                    <h2 class="text-[13px] text-muted-foreground">Your interest, sent {{ DonorLook::date($userInterest->created_at) }}</h2>
                    <p class="mt-2"><x-badge :tone="$state[1]" dot>{{ $state[0] }}</x-badge></p>
                    <p class="mt-2 text-[13.5px] leading-normal text-gray-700">{{ $state[2] }}</p>
                </section>
            @endif
            @if($canInterest && (! $userInterest || $userInterest->status === 'pending'))
                <section class="overflow-hidden rounded-[16px] border border-tint-line bg-card shadow-lift">
                    <header class="bg-tint px-5 py-4"><h2 class="text-[17px] font-semibold tracking-[-0.015em]">{{ $userInterest ? 'What you wrote' : 'Say you are interested' }}</h2><p class="mt-0.5 text-[13px] text-gray-600">{{ $userInterest ? 'You can still change it until GMU selects the team.' : 'GMU reads every one before it selects the proposal team.' }}</p></header>
                    <form method="POST" action="{{ route('calls.interest', $call) }}" class="flex flex-col gap-4 border-t border-tint-line p-5">
                        @csrf
                        <x-field label="Why this call fits your work" name="motivation" required help="At least 50 characters">
                            <textarea id="motivation" name="motivation" rows="5" class="textarea" required minlength="50">{{ old('motivation', $userInterest?->motivation) }}</textarea>
                        </x-field>
                        <x-field label="Relevant experience" name="relevant_experience" required help="Studies, grants or roles that show you can deliver">
                            <textarea id="relevant_experience" name="relevant_experience" rows="4" class="textarea" required minlength="30">{{ old('relevant_experience', $userInterest?->relevant_experience) }}</textarea>
                        </x-field>
                        <button type="submit" class="inline-flex h-11 items-center justify-center rounded-xl bg-primary px-5 text-[14.5px] font-semibold text-white hover:bg-blue-700">{{ $userInterest ? 'Update my interest' : 'Send my interest' }}</button>
                    </form>
                </section>
            @elseif(! $userInterest)
                <section class="rounded-[16px] border border-border bg-muted p-5"><h2 class="text-[15px] font-semibold">This call is over</h2><p class="mt-1 text-[13.5px] leading-normal text-gray-700">{{ $call->status === 'archived' ? 'It stays here for the record.' : 'GMU builds the proposal team from those interested, and those selected hear by email.' }}</p></section>
            @endif
            <p class="px-1 text-[13px] text-muted-foreground">{{ $n ? $n . ' ' . Str::plural('person', $n) . ' interested so far' : 'Nobody has said they are interested yet' }}@if($p) · {{ $p }} {{ Str::plural('proposal', $p) }} registered @endif</p>
        </div>
    </div>
</div>
