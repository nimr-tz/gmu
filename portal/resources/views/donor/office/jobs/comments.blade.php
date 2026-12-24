{{-- The reviewers’ comments, passed on together. Used by the application's page and by GMU's desk. Expects $a, $scientists and $finance. --}}
@php
    use App\Models\DonorReview;
    $day = fn ($d) => $d?->format('j M Y'); $time = $a->time(); $lead = $a->lead->name; $select = 'select h-[46px] text-[15px]';
@endphp
    @php $ready = $a->allCommented(); $places = collect(DonorReview::KINDS)->map(fn ($k, $kind) => $a->reviewers()->firstWhere('kind', $kind)); $some = $a->comments()->isNotEmpty(); @endphp
    <x-donor.card lift class="!overflow-visible">
        @foreach($places as $kind => $r)
            <div class="border-b border-gray-100 px-[22px] py-5" x-data="{ change: false }">
                <div class="flex flex-wrap items-center justify-between gap-3"><div><b class="font-semibold">{{ DonorReview::KINDS[$kind][0] }}{{ $r ? ', by ' . $r->reviewer->name : '' }}</b>
                    @unless($r?->sent_at)<p class="text-[14px] {{ $r?->isLate() || ! $r ? 'font-medium text-danger-ink' : 'text-muted-foreground' }}">@if(! $r){{ $a->reviews->where('kind', $kind)->last()?->reviewer->name }} cannot do it: {{ $a->reviews->where('kind', $kind)->last()?->left_why }}@else{{ $r->isLate() ? 'Late, was due' : 'Reading it, due' }} {{ $day($r->due_on) }}@endif</p>@endunless</div>
                    @if($r && ! $r->sent_at)<div class="flex gap-2"><form method="POST" action="{{ route('donor.proposals.remind', [$a, $r]) }}">@csrf<x-donor.button kind="plain">Remind</x-donor.button></form><x-donor.button kind="plain" type="button" x-on:click="change = ! change">Replace</x-donor.button></div>@endif</div>
                @if($r?->sent_at)<ul class="mt-2 max-w-[680px] list-disc pl-5 leading-relaxed">@foreach($r->comments->sortBy('position') as $c)<li class="mb-1 whitespace-pre-line">{{ $c->body }}</li>@endforeach</ul>
                @elseif($gone = $r ?? $a->reviews->where('kind', $kind)->last())<form method="POST" action="{{ route('donor.proposals.replace', [$a, $gone]) }}" class="mt-3 flex flex-wrap gap-2.5" @if($r) x-show="change" x-cloak @endif>@csrf<select name="reviewer" aria-label="New reviewer" class="{{ $select }} max-w-[340px]" required><option value="">Choose someone else</option>@foreach($kind === 'budget' ? $finance : $scientists as $u)<option value="{{ $u->id }}">{{ $u->name }}{{ $u->research_center ? ', ' . $u->research_center : '' }}</option>@endforeach</select><x-donor.button hue="office">Send it to them</x-donor.button></form>@endif
            </div>
        @endforeach
        @if($ready || $some)
            <form method="POST" action="{{ route('donor.proposals.comments', $a) }}" class="flex flex-col gap-4 p-[22px]" @unless($ready) x-data="{ go: false }" @endunless>@csrf
                @unless($ready)<button type="button" x-show="! go" x-on:click="go = true" class="self-start text-[14px] font-medium text-muted-foreground underline underline-offset-4 hover:text-foreground">Go on without the missing comments</button>@endunless
                <div class="flex flex-col gap-4" @unless($ready) x-show="go" x-cloak @endunless><x-donor.input name="note" :id="'note' . $a->id" type="area" label="Add a note, if you wish" help="They read the comments as written, never with a name." /><div><x-donor.button hue="office">Send the comments to {{ $lead }}</x-donor.button></div></div>
            </form>
        @else<p class="px-[22px] py-4 text-[14.5px] text-muted-foreground">Their comments show here when they send them. You then pass them all on together.</p>@endif
    </x-donor.card>
