{{--
    GMU's own mark on a concept note: applicant development and mentorship (the owner, 21 Dec 2026).
    The reviewers read blind, so only GMU can judge it. It is open from screening until the decision,
    whatever the reviewers are doing, and shows what to judge it on: the applicant and the mentor.
    Expects $application, $form, $pi.
--}}
@php
    use App\Support\SeedGrant as S;
    [$criterion, $question, $max] = $form->gmuCriterion();
    $mark   = $application->development_mark;
    $can    = $application->canMarkDevelopment();
    $was    = old('development_mark', $mark);
    $was    = is_numeric($was) ? (float) $was : null;
    $served = $pi->first_appointment_date?->diff($application->concept_submitted_at ?? now());
    $about  = [['Applicant', $pi->name, collect([$pi->designation, $served ? $served->y . ' y ' . $served->m . ' m at NIMR' : null])->filter()->implode(' · ')]];
    if ($form->mentorWords() !== null) {
        $about[] = ['Mentor', $application->mentor_name ?: 'Not named', collect([$application->mentor_designation, $application->mentor_centre])->filter()->implode(' · ')];
    }
@endphp
<x-card title="Mentorship" :description="'Marked by GMU, out of ' . S::trimNumber($max) . ($can ? ', at any time' : '')" icon="graduation-cap" icon-tone="ink" flush
        x-data="{ open: {{ $can && ($mark === null || $errors->has('development_mark') || $errors->has('development_note')) ? 'true' : 'false' }} }">
    @if($mark !== null)
        <div class="flex items-start justify-between gap-3 px-4 py-3.5" x-show="! open">
            <div class="min-w-0">
                <p class="font-mono text-[28px] font-semibold leading-none tracking-[-0.02em] tabular-nums">{{ S::trimNumber($mark) }}<span class="text-[13px] font-normal tracking-normal text-muted-foreground"> / {{ S::trimNumber($max) }}</span></p>
                <p class="mt-2 text-[12.5px] text-muted-foreground">{{ $application->developmentMarker?->name ?? 'GMU' }} · {{ $application->development_marked_at?->format('j M Y H:i') }}</p>
                @if($application->development_note)<p class="mt-2 whitespace-pre-line text-pretty text-[13.5px] leading-relaxed text-gray-800">{{ $application->development_note }}</p>@endif
            </div>
            @if($can)<x-button size="sm" icon="pencil" x-on:click="open = true">Change</x-button>@endif
        </div>
    @elseif(! $can)
        <p class="px-4 py-3.5 text-[13.5px] text-muted-foreground">Not marked.</p>
    @endif

    @if($can)
        <form method="POST" action="{{ route('seed.submissions.mark-development', $application) }}" class="flex flex-col gap-4 px-4 py-4" x-show="open" @if($mark !== null) x-cloak @endif
              x-data="{ whole: @js($was === null ? null : (string) floor($was)), half: @js($was !== null && fmod($was, 1.0) > 0), max: {{ $max }},
                        get mark() { return this.whole === null ? null : Math.min(this.max, Number(this.whole) + (this.half ? 0.5 : 0)) },
                        get roomForHalf() { return this.whole !== null && Number(this.whole) + 0.5 <= this.max } }">
            @csrf
            <dl class="flex flex-col divide-y divide-gray-100 rounded-[10px] border border-border">
                @foreach($about as [$who, $name, $line])
                    <div class="px-3 py-2.5"><dt class="text-xs text-muted-foreground">{{ $who }}</dt><dd class="text-[13.5px] font-medium leading-snug">{{ $name }}</dd>@if($line)<dd class="text-[12.5px] text-muted-foreground">{{ $line }}</dd>@endif
                        @if($who === 'Mentor' && $application->mentor_suitability)<dd class="mt-1.5 text-pretty text-[13px] leading-relaxed text-gray-700">{{ $application->mentor_suitability }}</dd>@endif</div>
                @endforeach
            </dl>

            <fieldset class="min-w-0">
                <legend class="sr-only">{{ $criterion }}</legend>
                <div class="flex items-start justify-between gap-4">
                    <p class="text-pretty text-[14.5px] font-semibold leading-snug">{{ $question }}</p>
                    <p class="shrink-0 font-mono leading-none"><span class="text-[26px] font-semibold tracking-[-0.03em]" :class="mark === null && 'text-gray-400'" x-text="mark ?? '–'">{{ $was === null ? '–' : S::trimNumber($was) }}</span><span class="text-[13px] text-muted-foreground"> / {{ S::trimNumber($max) }}</span></p>
                </div>
                <div class="mt-3 flex flex-wrap gap-1">
                    @for($n = 0; $n <= floor($max); $n++)
                        <label class="grid h-10 min-w-[26px] flex-1 cursor-pointer select-none place-items-center rounded-lg font-mono text-[13.5px] font-semibold tabular-nums transition-colors has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-primary has-[:focus-visible]:ring-offset-1"
                               :class="whole !== null && {{ $n }} === Number(whole) ? 'bg-foreground text-white' : (whole !== null && {{ $n }} < Number(whole) ? 'bg-gray-300 text-foreground' : 'bg-gray-100 text-gray-700 hover:bg-gray-200')">
                            <input type="radio" class="sr-only" name="whole" value="{{ $n }}" x-model="whole" x-on:change="half = false" aria-label="{{ $n }} out of {{ S::trimNumber($max) }}">{{ $n }}
                        </label>
                    @endfor
                </div>
                <button type="button" class="mt-2 inline-flex h-8 items-center gap-1.5 rounded-lg px-2.5 text-[13px] font-medium transition-colors disabled:cursor-not-allowed disabled:opacity-40"
                        :aria-pressed="half" :disabled="! roomForHalf" x-on:click="half = ! half" :class="half && roomForHalf ? 'bg-foreground text-white' : 'text-gray-700 ring-1 ring-inset ring-gray-300 hover:bg-gray-100'">Add half a mark</button>
                <input type="hidden" name="development_mark" :value="mark ?? ''" value="{{ $was }}">
                @error('development_mark')<p class="error-text mt-2">{{ $message }}</p>@enderror
            </fieldset>

            <label class="flex flex-col gap-1">
                <span class="text-[12.5px] text-muted-foreground">Why this mark <span class="text-subtle">(optional; only GMU sees it)</span></span>
                <textarea name="development_note" rows="2" maxlength="1000" class="textarea text-[13px]">{{ old('development_note', $application->development_note) }}</textarea>
                @error('development_note')<span class="error-text">{{ $message }}</span>@enderror
            </label>

            <div class="flex items-center justify-end gap-2">
                @if($mark !== null)<x-button variant="ghost" x-on:click="open = false">Cancel</x-button>@endif
                <x-button type="submit" variant="primary" icon="check" x-bind:disabled="mark === null">Save mark</x-button>
            </div>
        </form>
    @endif
</x-card>
