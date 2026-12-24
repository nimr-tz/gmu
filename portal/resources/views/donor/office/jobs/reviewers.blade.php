{{-- Choose the scientist and the finance officer. Used by the application's page and by GMU's desk. Expects $a, $scientists and $finance. --}}
@php
    use App\Models\DonorReview;
    $day = fn ($d) => $d?->format('j M Y'); $time = $a->time(); $lead = $a->lead->name; $select = 'select h-[46px] text-[15px]';
@endphp
    <x-donor.card lift class="p-[26px]"><form method="POST" action="{{ route('donor.proposals.reviewers', $a) }}" class="flex flex-col gap-6">@csrf
        @foreach(['science' => ['Science', 'A scientist who is not on the team', $scientists], 'budget' => ['Budget', 'A finance officer', $finance]] as $kind => [$label, $help, $pool])
            <div><label for="{{ $kind . $a->id }}" class="block text-[16px] font-semibold">{{ $label }}</label><p class="mb-2 text-[14px] text-muted-foreground">{{ $help }}</p><select id="{{ $kind . $a->id }}" name="{{ $kind }}" class="{{ $select }}" required><option value="">Choose someone</option>@foreach($pool as $u)<option value="{{ $u->id }}" @selected((int) old($kind) === $u->id || ($kind === 'budget' && $pool->count() === 1))>{{ $u->name }}{{ $u->research_center ? ', ' . $u->research_center : '' }}</option>@endforeach</select>@error($kind)<span class="error-text">{{ $message }}</span>@enderror</div>
        @endforeach
        <p class="rounded-xl bg-office-soft px-[18px] py-3.5 text-[14.5px]">They have until <b class="font-semibold">{{ $day($time->due('reviews')) }}</b>. Their comments come to you first.</p>
        <div><x-donor.button hue="office">Send to both reviewers</x-donor.button></div>
    </form></x-donor.card>
