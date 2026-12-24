{{-- The reviewers' comments, never with a name: the lead says what changed for each, uploads the new version and sends it back once. --}}
@php $comments = $a->comments(); $n = $comments->count(); $empty = $comments->whereNull('answer')->count(); @endphp
<x-donor.next label="{{ $leads ? 'Your next step' : 'Still to do' }}" :title="$a->returns ? 'Make one more change' : 'Answer ' . $n . ' ' . Str::plural('comment', $n)" :text="($a->returns ? 'GMU read your new version and asks for one more change. ' : 'Improve the proposal, say what you changed, and send it back ') . ($a->returns ? 'Send it back ' : '') . 'by ' . $day($a->due_on) . '.'" />
@if($a->gmu_note)<section class="rounded-[16px] border border-border bg-card px-[22px] py-[18px]"><h2 class="text-[13.5px] text-muted-foreground">From GMU</h2><p class="mt-1 max-w-[680px] whitespace-pre-line leading-relaxed">{{ $a->gmu_note }}</p></section>@endif
<x-donor.card title="Upload the new version" description="Replace what you changed. The earlier versions are kept.">
    @foreach($a->kinds() as $kind => $name)<x-donor.document :application="$a" :kind="$kind" :name="$name" edit />@endforeach
</x-donor.card>
<x-donor.card title="The reviewers’ comments">
    <form method="POST" action="{{ route('donor.applications.answers', $a) }}">@csrf
        @foreach($comments as $c)
            <div class="border-b border-gray-100 px-[22px] py-[18px]">
                <p class="text-[13.5px] text-muted-foreground">{{ $c->review->kindName() }}</p><p class="mt-0.5 max-w-[680px] whitespace-pre-line font-medium">{{ $c->body }}</p>
                <label for="answer{{ $c->id }}" class="mb-1.5 mt-3.5 block text-[14px] font-semibold">What did you change?</label><textarea id="answer{{ $c->id }}" name="answers[{{ $c->id }}]" rows="2" class="textarea text-[15px]">{{ old('answers.' . $c->id, $c->answer) }}</textarea>
            </div>
        @endforeach
        <div class="flex flex-wrap gap-2.5 px-[22px] py-5"><x-donor.button kind="plain">Save my answers</x-donor.button>@if($leads)<x-donor.button name="send" value="1">Send back to GMU</x-donor.button>@endif</div>
    </form>
</x-donor.card>
@if($a->reviews->contains('kind', 'budget'))@include('donor.partials.details')@endif
