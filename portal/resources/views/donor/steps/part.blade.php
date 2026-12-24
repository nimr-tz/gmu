{{-- A consortium: only NIMR's part, for GMU to check. No reviewers, DRCP or DG. --}}
@php use App\Models\DonorApplication as A; $missing = $a->missing(); $offers = $leads ? $a->offers()->where('donor_application_id', $a->id) : collect(); @endphp
@if($a->status === A::PART)
    @if($a->gmu_note)<x-alert tone="warn" title="GMU asks for a change">{{ $a->gmu_note }}</x-alert>@endif
    @if($missing)<x-donor.next label="Your next step" :title="'Add ' . $missing[0]" text="Then GMU can check NIMR’s part." />
    @elseif($leads)<x-donor.next label="Your next step" title="Send NIMR’s part to GMU" text="GMU checks only what NIMR does and what it costs, not the whole proposal."><form method="POST" action="{{ route('donor.applications.send', $a) }}">@csrf<x-donor.button kind="white" arrow>Send to GMU</x-donor.button></form></x-donor.next>@endif
@elseif($a->status === A::PART_CHECK)<x-donor.next label="Nothing for you to do" title="GMU is checking NIMR’s part" :text="'You hear by ' . $day($a->due_on) . '.'" />
@elseif($a->status === A::READY)<x-donor.next label="Checked by GMU" title="NIMR can take part" :text="'Your consortium can now apply to the donor, by ' . $day($a->closes()) . '.'">@if($leads)<form method="POST" action="{{ route('donor.applications.applied', $a) }}">@csrf<x-donor.button kind="white" icon="check">The consortium has applied</x-donor.button></form>@endif</x-donor.next>
@else<x-donor.next label="Sent to the donor" :title="'Your consortium applied on ' . $day($a->applied_at)" text="When you hear from the donor, please tell GMU." />@endif
<x-donor.card title="NIMR’s part" :description="$a->nimr_part">
    @foreach($a->kinds() as $kind => $name)<x-donor.document :application="$a" :kind="$kind" :name="$name" :edit="$a->status === A::PART" />@endforeach
</x-donor.card>
@if($offers->isNotEmpty())
    <x-donor.card title="People who offered to join" :description="'You asked for ' . $a->request?->needs">
        @foreach($offers as $p)<div class="flex flex-wrap items-center gap-3.5 border-b border-gray-100 px-[22px] py-[18px] last:border-0"><x-donor.face :user="$p->user" /><div class="min-w-0 flex-[1_1_240px]"><b class="font-semibold">{{ $p->user->name }}</b><p class="text-[14px]">{{ $p->brings }}</p></div><form method="POST" action="{{ route('donor.applications.pick', [$a, $p]) }}">@csrf<x-donor.button kind="plain">Add to my team</x-donor.button></form></div>@endforeach
    </x-donor.card>
@endif
