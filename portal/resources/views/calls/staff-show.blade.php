{{--
    A donor call as staff read it, shaped like a seed grant call's page: the band in the donor
    violet (grey once it is over), the facts lifted over it, the call to read, and beside it the
    one thing they can do: say "I'm applying", or go to the application they have.
--}}
@php
    use App\Support\DonorLook;
    $over = $past || $stTone === 'neutral';
    $facts = [
        ['Budget', $call->estimated_budget !== null ? DonorLook::shortMoney($call->estimated_budget, $call->currency) : 'Not given', $call->estimated_budget !== null ? DonorLook::money($call->estimated_budget, $call->currency) : null],
        ['Donor', $call->donor?->acronym ?: ($call->donor?->name ?? 'Not recorded'), $call->donor?->acronym ? $call->donor->name : null],
        ['From NIMR', $call->applications_allowed ? $call->applications_allowed . ' ' . Str::plural('application', $call->applications_allowed) : 'No limit given', $call->applications_allowed ? 'The most the donor accepts' : null],
    ];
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
            @if($mine)
                <section class="rounded-[16px] border border-tint-line bg-card p-6 shadow-lift">
                    <h2 class="text-[20px] font-semibold tracking-[-0.015em]">You are applying</h2>
                    <p class="mb-4 mt-1 text-[14.5px] text-gray-700">{{ $mine->statusLabel() }}@if($mine->due_on && $mine->isRunning()), by {{ $mine->due_on->format('j M Y') }}@endif.</p>
                    <x-donor.button :href="route('donor.applications.show', $mine)" class="w-full" arrow>Go to my application</x-donor.button>
                </section>
            @elseif(! $over)
                <section class="rounded-[16px] border border-tint-line bg-card p-6 shadow-lift">
                    <h2 class="text-[20px] font-semibold tracking-[-0.015em]">Would you like to apply?</h2>
                    <p class="mb-4 mt-1 text-[14.5px] leading-normal text-gray-700">{{ $offered ? 'You offered to join a team. Whoever leads tells you either way. You can still lead one yourself.' : 'Lead an application, offer to join a team, or tell us you are in a consortium.' }}</p>
                    <x-donor.button :href="route('donor.apply', $call)" class="w-full" arrow>I’m applying</x-donor.button>
                </section>
            @else
                <section class="rounded-[16px] border border-border bg-muted p-5"><h2 class="text-[15px] font-semibold">This call is over</h2><p class="mt-1 text-[13.5px] leading-normal text-gray-700">It stays here to read. <a href="{{ route('calls.index', ['filter' => 'open']) }}" class="font-medium text-primary hover:underline">See the open calls</a></p></section>
            @endif
        </div>
    </div>
</div>
