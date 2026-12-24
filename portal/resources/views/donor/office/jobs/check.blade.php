{{-- The comments and the lead’s answers, then up to the DRCP or back. Used by the application's page and by GMU's desk. Expects $a, $scientists and $finance. --}}
@php
    use App\Models\DonorReview;
    $day = fn ($d) => $d?->format('j M Y'); $time = $a->time(); $lead = $a->lead->name; $select = 'select h-[46px] text-[15px]';
@endphp
    @php $back = $time->returnDays(); @endphp
    <x-donor.card lift>
        @foreach($a->comments() as $c)<div class="border-b border-gray-100 px-6 py-[18px]"><p class="text-[13.5px] text-muted-foreground">{{ $c->review->kindName() }} comment</p><p class="max-w-[680px] whitespace-pre-line">{{ $c->body }}</p><div class="mt-2.5 border-l-[3px] border-office pl-3.5"><p class="text-[13.5px] text-muted-foreground">{{ $lead }}</p><p class="whitespace-pre-line font-semibold">{{ $c->answer }}</p></div></div>@endforeach
        <div class="px-6 py-[22px]" x-data="{ back: @js($errors->has('why')) }">
            <div class="flex flex-wrap gap-2.5"><form method="POST" action="{{ route('donor.proposals.up', $a) }}">@csrf<x-donor.button hue="office">Send to the DRCP</x-donor.button></form>@if($back)<x-donor.button kind="plain" type="button" x-on:click="back = ! back" x-bind:aria-expanded="back">Send back to {{ $lead }}</x-donor.button>@endif</div>
            <p class="mt-3 text-[14px] text-muted-foreground">{{ $back ? 'There is time to send it back. ' . $lead . ' would have ' . $back . ' ' . Str::plural('day', $back) . '.' : 'There is no time left to send it back: it must go to the DRCP by ' . $day($time->dates['up']) . '.' }}</p>
            @if($back)<form method="POST" action="{{ route('donor.proposals.back', $a) }}" class="mt-4 flex flex-col gap-3" x-show="back" x-cloak>@csrf<x-donor.input name="why" :id="'why' . $a->id" type="area" label="What still needs to change?" /><div><x-donor.button hue="office">Send it back, due {{ $day(today()->addDays($back)) }}</x-donor.button></div></form>@endif
        </div>
    </x-donor.card>
