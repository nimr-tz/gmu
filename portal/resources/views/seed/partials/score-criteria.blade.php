{{--
    Score each criterion of a full proposal, one slider each. The script at the foot of
    seed/review-show fills in the numbers. (A concept note is marked by answer: partials/mark.)
    Expects $form, $review and $editable.
--}}
@php use App\Support\SeedGrant as S; @endphp
<section class="overflow-hidden rounded-[14px] border border-border">
    <header class="flex items-center justify-between gap-3 border-b border-border bg-muted px-4 py-3">
        <h3 class="text-sm font-semibold">Score each criterion</h3>
    </header>
    <div class="flex flex-col gap-[18px] bg-card px-4 py-3.5">
        @foreach($form->criteria() as $key => [$name, $what, $max])
            @php $value = old("scores.$key", $review?->score($key)); $min = $form->minimums()[$key] ?? null; @endphp
            <div>
                <div class="flex items-start justify-between gap-3">
                    <label for="score-{{ $key }}" class="text-[13.5px] font-semibold leading-snug">{{ $name }}</label>
                    <span class="whitespace-nowrap font-mono text-sm"><output class="font-semibold" data-out-for="score-{{ $key }}">{{ $value ?? '—' }}</output><span class="text-muted-foreground"> / {{ S::trimNumber($max) }}</span></span>
                </div>
                <p class="mt-0.5 text-xs leading-snug text-muted-foreground">{{ $what }}</p>
                <input id="score-{{ $key }}" type="range" name="scores[{{ $key }}]" min="0" max="{{ $max }}" step="0.5"
                       value="{{ $value ?? 0 }}" data-score="{{ $key }}" data-max="{{ $max }}" @if($min !== null) data-min="{{ $min }}" @endif @if($value === null) data-unset @endif
                       class="mt-1.5 h-7 w-full cursor-pointer accent-emerald-700 transition-opacity data-[unset]:opacity-45 disabled:cursor-not-allowed" @disabled(! $editable)>
                @if($min !== null)<p class="text-xs text-muted-foreground" data-min-note-for="score-{{ $key }}">Must reach {{ S::trimNumber($min) }} for the proposal to be fundable.</p>@endif
            </div>
        @endforeach
    </div>
</section>
