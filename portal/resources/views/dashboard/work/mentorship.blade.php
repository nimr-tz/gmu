{{--
    GMU's mentorship mark for one note: the applicant and the mentor side by side, the question,
    and the mark. Used by the mentorship pile and beside the reviewers' marks when it is missing.
    Expects $row; $save, the button's words; $narrow when it sits beside something else; $from, the page to come back to.
--}}
@php
    use App\Support\RoleLook;
    use App\Support\SeedGrant as S;
    $a = $row['model']; [, $question, $max] = $row['call']->form()->gmuCriterion();
    $served = $a->pi?->first_appointment_date?->diff($a->concept_submitted_at ?? now());
    $initials = fn ($name) => RoleLook::initials((string) $name);
@endphp
<form method="POST" action="{{ route('seed.submissions.mark-development', $a) }}" class="flex flex-1 flex-col gap-5" x-data="{ whole: null, half: false, max: {{ $max }}, get mark() { return this.whole === null ? null : Math.min(this.max, Number(this.whole) + (this.half ? 0.5 : 0)) } }">
    @csrf
    @isset($from)<input type="hidden" name="from" value="{{ $from }}">@endisset
    <div class="grid items-stretch gap-3 {{ ($narrow ?? false) ? '' : 'lg:grid-cols-[minmax(0,2fr)_minmax(0,3fr)]' }}">
        <div class="flex items-start gap-3 rounded-2xl bg-office-soft p-4">
            <span class="grid size-11 shrink-0 place-items-center rounded-full bg-office text-[14px] font-semibold text-white" aria-hidden="true">{{ $initials($a->pi?->name) }}</span>
            <div class="min-w-0">
                <p class="text-[12.5px] text-muted-foreground">Applicant</p><p class="text-[15px] font-semibold leading-snug">{{ $a->pi?->name }}</p>
                <p class="mt-0.5 text-[13px] leading-snug text-gray-700">{{ collect([$a->pi?->designation, $a->pi?->research_center])->filter()->implode(', ') }}</p>
                @if($served)<p class="mt-1.5 text-[13px] text-gray-700">{{ $served->y }} {{ str('year')->plural($served->y) }} {{ $served->m }} {{ str('month')->plural($served->m) }} at NIMR</p>@endif
            </div>
        </div>
        <div class="flex items-start gap-3 rounded-2xl bg-violet-50 p-4">
            <span class="grid size-11 shrink-0 place-items-center rounded-full bg-violet-600 text-[14px] font-semibold text-white" aria-hidden="true">{{ $a->mentor_name ? $initials($a->mentor_name) : '?' }}</span>
            <div class="min-w-0">
                <p class="text-[12.5px] text-muted-foreground">Mentor</p><p class="text-[15px] font-semibold leading-snug">{{ $a->mentor_name ?: 'Not named' }}</p>
                <p class="mt-0.5 text-[13px] leading-snug text-gray-700">{{ collect([$a->mentor_designation, $a->mentor_centre])->filter()->implode(', ') }}</p>
                @if($a->mentor_suitability)<p class="mt-2 max-h-[132px] overflow-y-auto text-pretty text-[13.5px] leading-relaxed text-gray-800">{{ $a->mentor_suitability }}</p>@endif
            </div>
        </div>
    </div>
    <fieldset class="mt-auto min-w-0">
        <legend class="sr-only">Mark for mentorship</legend>
        <div class="flex items-end justify-between gap-6">
            <p class="max-w-[52ch] text-pretty text-[15px] font-semibold leading-snug">{{ $question }}</p>
            <p class="shrink-0 leading-none"><span x-show="mark !== null" x-cloak class="text-[38px] font-semibold tabular-nums tracking-[-0.04em] text-office" x-text="mark"></span><span class="text-[14px] text-muted-foreground" x-text="mark === null ? 'Out of {{ S::trimNumber($max) }}' : ' / {{ S::trimNumber($max) }}'">Out of {{ S::trimNumber($max) }}</span></p>
        </div>
        <div class="mt-3 flex gap-1.5">
            @for($n = 0; $n <= floor($max); $n++)
                <label class="grid h-12 min-w-0 flex-1 cursor-pointer select-none place-items-center rounded-[10px] text-[16px] font-semibold tabular-nums transition-colors has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-ring has-[:focus-visible]:ring-offset-1"
                       :class="whole !== null && {{ $n }} === Number(whole) ? 'bg-office text-white' : (whole !== null && {{ $n }} < Number(whole) ? 'bg-office-edge text-office' : 'bg-gray-100 text-gray-700 hover:bg-gray-200')">
                    <input type="radio" class="sr-only" name="whole" value="{{ $n }}" x-model="whole" x-on:change="half = false" aria-label="{{ $n }} out of {{ S::trimNumber($max) }}">{{ $n }}
                </label>
            @endfor
        </div>
        <input type="hidden" name="development_mark" :value="mark ?? ''">
    </fieldset>
    <div class="flex flex-wrap items-center gap-3">
        <button type="button" class="h-10 rounded-xl px-3.5 text-[13.5px] font-medium transition-colors disabled:opacity-40" :aria-pressed="half" :disabled="whole === null || Number(whole) + 0.5 > max" x-on:click="half = ! half" :class="half ? 'bg-office text-white' : 'text-gray-700 ring-1 ring-inset ring-gray-300 hover:bg-gray-100'">Add half a mark</button>
        <input type="text" name="development_note" maxlength="1000" class="input h-10 min-w-[200px] flex-1 text-[13.5px]" placeholder="Why this mark (optional, only GMU sees it)" aria-label="Why this mark, optional; only GMU sees it">
        <button type="submit" :disabled="mark === null" class="inline-flex h-10 items-center gap-2 rounded-xl bg-office px-5 text-[14px] font-semibold text-white hover:bg-office-deep disabled:cursor-not-allowed disabled:opacity-40"><x-icon name="check" class="size-4" />{{ $save }}</button>
    </div>
</form>
