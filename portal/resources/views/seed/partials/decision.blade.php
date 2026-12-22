{{--
    GMU's decision on a full proposal whose reviews are in: one note to the applicant and the outcomes,
    each saying what happens before it is pressed. The action is plum, the office's colour, and closing
    is rose; green and amber are not used for decisions. (Concept notes: partials/shortlist-choice.)
    Expects $application and $meets (its threshold); $from, the page to come back to.
--}}
@php
    use App\Support\SeedGrant as S;
    use App\Services\SeedGrant\Workflow as W;
    $pi = $application->pi; $call = $application->call; $form = $call->form(); $from ??= null;
    // Several of these can be on one page, so what was typed goes back only where it was typed.
    $mine = ! $from || (int) old('item') === $application->id;
    $can = $meets;
    $pad = $from ? 'px-5' : 'px-4';
    $outcomes = [
        'advance' => ['check', 'primary', 'bg-office text-white', 'Recommend for funding', match (true) {
            $meets   => 'It waits here for you to sign off and send to the DRCP.',
            default  => 'Not possible: it needs at least ' . S::trimNumber($form->passMark()) . ' overall' . $form->minimumsPhrase() . '.',
        }],
    ];
    $outcomes['revise'] = ['rotate-ccw', 'secondary', 'bg-office-soft text-office', 'Send for revision',
        $pi->name . ' gets your note and the comments by letter, and answers by the date you set. The same reviewers then score it again.'];
@endphp
<form method="POST" action="{{ route('seed.submissions.decide', $application) }}"
      x-data="{ closing: false, note: @js($mine ? (string) old('decision_note') : ''), asked: false }">
    @csrf
    @if($from)<input type="hidden" name="from" value="{{ $from }}"><input type="hidden" name="item" value="{{ $application->id }}">@endif
    @if($mine)@error('decision')<x-alert tone="danger" class="m-4 mb-0">{{ $message }}</x-alert>@enderror @endif
    <label class="flex flex-col gap-1 border-b border-gray-100 {{ $pad }} py-3.5">
        <span class="text-[12.5px] text-muted-foreground">Note to {{ $pi->name }} <span class="text-subtle">(needed if you send it for revision; they also get the comments, by letter)</span></span>
        <textarea name="decision_note" rows="3" class="textarea text-[13px]" x-model="note" x-ref="note" :class="asked && ! note.trim() && 'border-danger'">{{ $mine ? old('decision_note') : '' }}</textarea>
        <span class="text-[12.5px] text-danger-ink" x-show="asked && ! note.trim()" x-cloak>Tell {{ $pi->name }} what to revise.</span>
    </label>
    @foreach($outcomes as $value => [$icon, $variant, $chip, $label, $after])
        <div class="flex items-start gap-3 border-b border-gray-100 {{ $pad }} py-3.5">
            <span class="grid size-8 shrink-0 place-items-center rounded-lg {{ $value === 'advance' && ! $can ? 'bg-gray-300 text-white' : $chip }}" aria-hidden="true"><x-icon :name="$icon" class="size-4" /></span>
            <div class="flex min-w-0 flex-1 flex-col gap-1">
                <div class="flex min-h-8 flex-wrap items-center justify-between gap-2"><b class="text-[13.5px] font-semibold">{{ $label }}</b>
                    @if($value === 'revise')
                        <x-button type="submit" name="decision" value="revise" :variant="$variant" :icon="$icon" x-on:click="if (! note.trim()) { $event.preventDefault(); asked = true; $refs.note.focus() }">{{ $label }}</x-button>
                    @elseif($value !== 'advance' || $can)
                        <x-button type="submit" name="decision" :value="$value" :variant="$variant" :icon="$icon">{{ $label }}</x-button>
                    @endif</div>
                <span class="text-[12.5px] text-muted-foreground">{{ $after }}</span>
                @if($value === 'revise')
                    <label class="mt-1 flex items-center gap-2 text-[12.5px] text-gray-700">Answer due <input type="date" name="response_due_at" class="input h-8 w-auto text-[13px]" value="{{ ($mine ? old('response_due_at') : null) ?? now()->addDays(W::RESPONSE_DAYS)->toDateString() }}"></label>
                @endif
            </div>
        </div>
    @endforeach
    <div class="flex flex-col gap-3 {{ $pad }} py-3.5" :class="closing && 'bg-danger-soft/60'">
        <div class="flex items-start gap-3">
            <span class="grid size-8 shrink-0 place-items-center rounded-lg bg-danger text-white" aria-hidden="true"><x-icon name="x-circle" class="size-4" /></span>
            <div class="flex min-w-0 flex-1 flex-col gap-1">
                <div class="flex min-h-8 flex-wrap items-center justify-between gap-2"><b class="text-[13.5px] font-semibold">Do not recommend</b>
                    <x-button variant="stop" icon="x-circle" x-show="! closing" x-on:click="closing = true">Do not recommend</x-button></div>
                <span class="text-[12.5px] text-muted-foreground">The application closes. {{ $pi->name }} is told, with the comments by letter.</span>
            </div>
        </div>
        <div class="flex flex-col gap-2.5 rounded-lg border border-danger-line bg-danger-soft p-3" x-show="closing" x-cloak>
            <b class="text-[13.5px] font-semibold text-danger-ink">Close {{ $application->reference }}?</b>
            <span class="text-[13px] text-gray-700">This can’t be undone.</span>
            <div class="flex justify-end gap-2">
                <x-button variant="ghost" x-on:click="closing = false">Cancel</x-button>
                <x-button type="submit" name="decision" value="decline" variant="stop" icon="x-circle">Close, not recommended</x-button>
            </div>
        </div>
    </div>
</form>
