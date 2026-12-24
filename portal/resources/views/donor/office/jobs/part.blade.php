{{-- NIMR’s part in a consortium. Used by the application's page and by GMU's desk. Expects $a, $scientists and $finance. --}}
@php
    use App\Models\DonorReview;
    $day = fn ($d) => $d?->format('j M Y'); $time = $a->time(); $lead = $a->lead->name; $select = 'select h-[46px] text-[15px]';
@endphp
    <x-donor.card lift class="p-[26px]"><h2 class="mb-3 text-[21px] font-semibold tracking-[-0.015em]">Can NIMR do this, at this cost?</h2><p class="mb-5 max-w-[640px] whitespace-pre-line leading-relaxed">{{ $a->nimr_part }}</p>
        <div class="mb-6 flex flex-wrap gap-2.5">@foreach($a->kinds() as $kind => $name)@if($f = $a->file($kind))<x-donor.button kind="plain" icon="file-text" :href="route('donor.applications.files.show', [$a, $f])">{{ $name }}</x-donor.button>@endif @endforeach</div>
        <form method="POST" action="{{ route('donor.proposals.part', $a) }}" x-data="{ ask: @js($errors->has('why')) }">@csrf
            <div class="flex flex-wrap gap-2.5" x-show="! ask"><x-donor.button hue="office" name="yes" value="1">Yes, NIMR can take part</x-donor.button><x-donor.button kind="plain" type="button" x-on:click="ask = true">Ask for a change</x-donor.button></div>
            <div class="flex flex-col gap-3.5" x-show="ask" x-cloak><x-donor.input name="why" :id="'why' . $a->id" type="area" :label="'What should ' . $lead . ' change?'" /><div class="flex gap-2.5"><x-donor.button hue="office" name="yes" value="0">Send to {{ $lead }}</x-donor.button><x-donor.button kind="plain" type="button" x-on:click="ask = false">Cancel</x-donor.button></div></div>
        </form></x-donor.card>
