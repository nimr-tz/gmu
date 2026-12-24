{{-- Step 2: the documents the donor asks for, uploaded as versions, then sent to GMU. --}}
@php $missing = $a->missing(); $count = count($missing); @endphp
@if($count)
    <x-donor.next label="{{ $leads ? 'Your next step' : 'Still to do' }}" :title="'Add ' . $missing[0]" :text="$count === 1 ? 'It is the last thing. Then ' . ($leads ? 'you' : $a->lead->name) . ' can send everything to GMU.' : 'Then ' . collect($missing)->skip(1)->join(', ', ' and ') . '. After that, ' . ($leads ? 'you' : $a->lead->name) . ' can send everything to GMU.'" />
@elseif($leads)
    <x-donor.next label="Your next step" title="Send your draft to GMU" text="GMU asks two people to comment on it. You can’t change it while they read."><form method="POST" action="{{ route('donor.applications.send', $a) }}">@csrf<x-donor.button kind="white" arrow>Send to GMU</x-donor.button></form></x-donor.next>
@else
    <x-donor.next label="Nothing more for you to do" title="The draft is ready to send" :text="$a->lead->name . ' sends it to GMU.'" />
@endif
<x-donor.card title="What the donor asks for" description="Write in Word or the donor’s own form, then upload it here. Anyone on your team can.">
    @foreach($a->kinds() as $kind => $name)<x-donor.document :application="$a" :kind="$kind" :name="$name" edit />@endforeach
</x-donor.card>
@include('donor.partials.details')
