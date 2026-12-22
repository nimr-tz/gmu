{{--
    GMU's decision on a concept note whose reviews are in: shortlisted or not (the owner, 22 Dec 2026).
    It is held, and can change, until GMU releases the call's results to everyone at once; the applicant
    hears nothing before that. Expects $application; $from, the page to come back to.
--}}
@php
    use App\Support\CallMoney;
    use App\Support\SeedGrant as S;
    $from ??= null; $held = $application->heldResult(); $first = $application->pi->name;
    // Several of these can be on one page, so what was typed goes back only where it was typed.
    $mine = ! $from || (int) old('item') === $application->id;
    $note = $mine && old('decision_note') !== null ? old('decision_note') : (string) $application->shortlist_note;
    // What the shortlist takes of the call's money, with this one in it.
    $others = CallMoney::shortlisted($application->call->applications()->with('budgetItems')->get())->where('id', '!=', $application->id);
    $count = $others->count() + 1;
    $asked = $others->sum(fn ($a) => $a->budgetTotal('concept')) + $application->budgetTotal('concept');
    $pad = $from ? 'px-5' : 'px-4';
@endphp
<form method="POST" action="{{ route('seed.submissions.decide', $application) }}" class="flex flex-col gap-3.5 {{ $pad }} pb-5 pt-3">
    @csrf
    @if($from)<input type="hidden" name="from" value="{{ $from }}"><input type="hidden" name="item" value="{{ $application->id }}"><input type="hidden" name="show" :value="show">@endif
    @if($mine)@error('decision')<x-alert tone="danger">{{ $message }}</x-alert>@enderror @endif
    @if($held)
        <p class="flex flex-wrap items-center gap-x-2.5 gap-y-1.5 text-[13.5px]"><x-badge :tone="$held === 'advance' ? 'ok' : 'danger'" dot>{{ S::HELD_LABELS[$held] }}</x-badge>
            <span class="text-muted-foreground">{{ $application->shortlister?->name ?? 'GMU' }}, {{ $application->shortlist_at?->format('j M Y') }}</span></p>
    @endif
    <label class="flex flex-col gap-1.5">
        <span class="text-[13px] font-medium">Note to {{ $first }} <span class="font-normal text-muted-foreground">(optional)</span></span>
        <textarea name="decision_note" rows="3" class="textarea text-[13.5px]" placeholder="Goes in the email, with the result">{{ $note }}</textarea>
    </label>
    <p class="rounded-lg bg-office-soft px-3 py-2.5 text-pretty text-[13px] leading-normal text-gray-800">{{ $held === 'advance' ? 'With this one, the' : 'If you shortlist it, the' }} {{ $count === 1 ? 'one shortlisted note asks' : $count . ' shortlisted notes ask' }} for <b class="font-semibold tabular-nums">{{ S::tzs($asked) }}</b>{{ ($stand = CallMoney::standing($application->call, $asked)) ? ': ' . $stand : '' }}.</p>
    <div class="flex flex-wrap gap-2">
        <x-button type="submit" name="decision" value="advance" :variant="$held === 'advance' ? 'secondary' : 'primary'" size="lg" icon="check" class="flex-1">{{ match ($held) { 'advance' => 'Keep shortlisted, save the note', 'decline' => 'Change to shortlisted', default => 'Shortlist' } }}</x-button>
        <x-button type="submit" name="decision" value="decline" :variant="$held === 'decline' ? 'secondary' : 'stop'" size="lg" icon="x-circle" class="flex-1">{{ match ($held) { 'decline' => 'Keep not shortlisted, save the note', 'advance' => 'Change to not shortlisted', default => 'Do not shortlist' } }}</x-button>
    </div>
    <p class="text-[12.5px] leading-normal text-muted-foreground">@if(! $held)Only the notes you shortlist need a decision; the rest go out as not shortlisted. Press “Do not shortlist” if you want to add a note. @endif{{ $first }} is not told now. You can change this until you <a href="{{ route('seed.shortlist', $application->seed_call_id) }}" class="font-medium text-office hover:underline">release the results</a> to everyone at once.</p>
</form>
