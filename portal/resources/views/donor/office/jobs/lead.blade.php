{{-- A lead who cannot go on, or a new one to check. Used by the application's page and by GMU's desk. Expects $a, $scientists and $finance. --}}
@php
    use App\Models\DonorReview;
    $day = fn ($d) => $d?->format('j M Y'); $time = $a->time(); $lead = $a->lead->name; $select = 'select h-[46px] text-[15px]';
@endphp
@if($a->needs_lead_at)
    <x-donor.card lift title="Find a new lead" :description="$lead . ' can no longer lead, and nobody on the team can take over.'" class="!overflow-visible">
        @if($a->nextLead)<p class="p-[22px] text-[15px]">{{ $a->nextLead->name }} has been asked. You hear as soon as they answer.</p>
        @else<form method="POST" action="{{ route('donor.proposals.suggest', $a) }}" class="flex flex-col gap-4 p-[22px]">@csrf<input type="hidden" name="as" value="lead"><x-donor.people-picker :id="'who' . $a->id" :people="$scientists->map(fn ($u) => ['id' => $u->id, 'name' => $u->name, 'centre' => (string) $u->research_center])" label="Who could lead it?" /><div><x-donor.button hue="office">Ask them to lead</x-donor.button></div></form>@endif
    </x-donor.card>
@endif
@if($a->lead_unchecked_at)<section class="flex flex-wrap items-center justify-between gap-4 rounded-[16px] border border-warn-line bg-warn-soft px-[22px] py-5"><div class="min-w-0"><h2 class="text-[18px] font-semibold tracking-[-0.015em]">{{ $lead }} is the new lead</h2><p class="text-[14.5px]">Check that they meet the donor’s rules for a lead.@if($a->call?->eligibility) The call says: {{ Str::limit($a->call->eligibility, 180) }}@endif</p></div><form method="POST" action="{{ route('donor.proposals.lead-checked', $a) }}">@csrf<x-donor.button hue="office">Yes, they can lead</x-donor.button></form></section>@endif
