{{-- The signed letter of support, then everything to the lead. Used by the application's page and by GMU's desk. Expects $a, $scientists and $finance. --}}
@php
    use App\Models\DonorReview;
    $day = fn ($d) => $d?->format('j M Y'); $time = $a->time(); $lead = $a->lead->name; $select = 'select h-[46px] text-[15px]';
@endphp
    @php $letter = $a->file('letter'); @endphp
    <x-donor.card lift class="p-[26px]"><h2 class="text-[21px] font-semibold tracking-[-0.015em]">{{ $letter ? 'Everything is ready to send' : 'Add the signed letter of support' }}</h2><p class="mb-[18px] mt-1.5 text-[15px]">{{ $letter ? 'The letter is added: ' . $letter->name . '.' : 'It is the last thing ' . $lead . ' needs before applying.' }}</p>
        <div class="flex flex-wrap gap-2.5"><form method="POST" action="{{ route('donor.proposals.letter', $a) }}" enctype="multipart/form-data">@csrf<label class="inline-flex min-h-[46px] cursor-pointer items-center rounded-xl px-5 text-[14px] font-semibold focus-within:ring-2 focus-within:ring-ring focus-within:ring-offset-2 {{ $letter ? 'border border-input bg-card hover:bg-muted' : 'bg-office text-white hover:bg-office-deep' }}">{{ $letter ? 'Replace the letter' : 'Upload the letter' }}<input type="file" name="file" accept=".pdf,.doc,.docx" class="sr-only" x-data x-on:change="$el.files.length && $el.form.submit()"></label></form>
        @if($letter)<form method="POST" action="{{ route('donor.proposals.hand-out', $a) }}">@csrf<x-donor.button hue="office">Send everything to {{ $lead }}</x-donor.button></form>@endif</div></x-donor.card>
