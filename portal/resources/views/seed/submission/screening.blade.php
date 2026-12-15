{{--
    Step 2, GMU screening, from the owner's screening design (approved 15 Dec 2026),
    trimmed by the owner the same day: no judgement questions and no list of the
    portal's checks (the portal already enforces those when the note is sent), only
    the decision, in a side panel that stays in view. The three
    outcomes are green, amber and rose. Once screened, it stays as a read-only record.
--}}
@php
    use App\Support\SeedGrant as S;
    use App\Models\Seed\SeedScreening;
    use App\Services\SeedGrant\Workflow as W;

    $open    = $application->status === S::SUBMITTED;
    $latest  = $open ? null : $application->screenings->last();
    $earlier = $open ? $application->screenings : $application->screenings->slice(0, -1);
    // The portal's checks stop a note that fails them from being sent; one can still
    // fail later (a profile changed). Only then does GMU hear of it, in the decision.
    $unmet   = collect($facts)->reject(fn ($f) => $f['ok']);
@endphp

    <form method="POST" action="{{ route('seed.submissions.screen', $application) }}" class="flex flex-wrap items-start gap-4"
          x-data="{
              mode: @js(old('result') === 'return' ? 'return' : (old('result') === 'ineligible' ? 'ineligible' : null)),
              canEligible: @js($unmet->isEmpty()),
              note: @js(old('result') === 'return' ? old('note', '') : ''),
              reason: @js(old('result') === 'ineligible' ? old('note', '') : ''),
          }">
        @csrf

        {{-- The thing being judged: the concept note, one section at a time. --}}
        <div class="min-w-0 flex-[999_1_560px]">@include('seed.submission.note')</div>

        {{-- The decision, in a side panel that stays in view and scrolls on its own (the owner, 15 Dec 2026). --}}
        <div class="flex min-w-0 max-w-full flex-[1_1_440px] flex-col gap-4 lg:sticky lg:top-16 lg:max-h-[calc(100vh-5rem)] lg:overflow-y-auto lg:overscroll-contain lg:pb-2 lg:pr-1 [&>*]:shrink-0">
            @if($earlier->isNotEmpty())
                <x-card title="Earlier screenings" :description="$earlier->where('result', 'return')->count() === 1 ? 'This note was returned once and corrected' : 'This note was returned ' . $earlier->where('result', 'return')->count() . ' times and corrected'" icon="history" icon-tone="indigo" collapsible>
                    <ol class="flex flex-col gap-3.5 text-[13px]">
                        @foreach($earlier as $sc)
                            <li class="flex gap-2.5">
                                <span class="mt-1.5 size-2 shrink-0 rounded-full bg-gray-400" aria-hidden="true"></span>
                                <div><b class="font-medium">{{ $loop->first ? 'First sent' : 'Corrected and sent again' }}</b><span class="block text-muted-foreground">{{ $sc->submitted_at?->format('j M Y H:i') ?? 'Date not kept' }} · {{ $pi->name }}</span></div>
                            </li>
                            <li class="flex gap-2.5">
                                <span class="mt-1.5 size-2 shrink-0 rounded-full {{ ['return' => 'bg-warn', 'ineligible' => 'bg-danger'][$sc->result] ?? 'bg-pass' }}" aria-hidden="true"></span>
                                <div class="flex min-w-0 flex-col gap-1">
                                    <div><b class="font-medium">{{ \Illuminate\Support\Str::ucfirst(SeedScreening::RESULTS[$sc->result]) }}</b><span class="block text-muted-foreground">{{ $sc->created_at->format('j M Y H:i') }} · {{ $sc->screener?->name }}</span></div>
                                    @if($sc->sections)<span class="text-gray-700">Asked to correct <b class="font-medium">{{ implode(', ', $sc->sectionLabels()) }}</b>.@if($sc->unticked()) Not ticked: {{ implode(', ', $sc->unticked()) }}.@endif</span>@endif
                                    @if($sc->note)<blockquote class="rounded-lg bg-muted px-3 py-2 text-gray-700">{{ $sc->note }}</blockquote>@endif
                                </div>
                            </li>
                        @endforeach
                        @if($open)
                            <li class="flex gap-2.5">
                                <span class="mt-1.5 size-2 shrink-0 rounded-full bg-primary" aria-hidden="true"></span>
                                <div><b class="font-medium">Corrected and sent again</b><span class="block text-muted-foreground">{{ $application->concept_submitted_at?->format('j M Y H:i') }} · {{ $pi->name }}</span></div>
                            </li>
                        @endif
                    </ol>
                </x-card>
            @endif

            @if($open)
                <x-card title="Decision" description="Each outcome says what happens before you press it" icon="check" icon-tone="ink" flush>
                    @error('result')<x-alert tone="danger" class="m-4 mb-0">{{ $message }}</x-alert>@enderror
                    @if($unmet->isNotEmpty())
                        <x-alert tone="danger" class="m-4 mb-0" title="It can’t be marked eligible">
                            The portal’s check of {{ mb_strtolower($unmet->pluck('label')->implode(', ')) }} is no longer met: {{ $unmet->map(fn ($f) => $f['value'])->implode('; ') }}.
                        </x-alert>
                    @endif

                    <div class="flex items-start gap-3 border-b border-gray-100 px-4 py-3.5" :class="canEligible && ! mode ? 'bg-pass-soft/70' : ''">
                        <span class="grid size-8 shrink-0 place-items-center rounded-lg text-white" :class="canEligible ? 'bg-pass' : 'bg-gray-300'" aria-hidden="true"><x-icon name="check" class="size-4" /></span>
                        <div class="flex min-w-0 flex-1 flex-col gap-1">
                            <div class="flex min-h-8 flex-wrap items-center justify-between gap-2">
                                <b class="text-[13.5px] font-semibold">Mark eligible</b>
                                <x-button type="submit" name="result" value="eligible" variant="pass" icon="check" x-bind:disabled="! canEligible">Mark eligible</x-button>
                            </div>
                            <span class="text-[12.5px] text-muted-foreground">Goes to reviewer assignment. {{ $pi->name }} is told it passed screening.</span>
                        </div>
                    </div>

                    <div class="flex flex-col gap-3 border-b border-gray-100 px-4 py-3.5" :class="mode === 'return' ? 'bg-amber-50/70' : ''">
                        <div class="flex items-start gap-3">
                            <span class="grid size-8 shrink-0 place-items-center rounded-lg bg-amber-500 text-white" aria-hidden="true"><x-icon name="rotate-ccw" class="size-4" /></span>
                            <div class="flex min-w-0 flex-1 flex-col gap-1">
                                <div class="flex min-h-8 flex-wrap items-center justify-between gap-2">
                                    <b class="text-[13.5px] font-semibold">Return to applicant</b>
                                    <x-button variant="caution" icon="rotate-ccw" x-show="mode !== 'return'" x-on:click="mode = 'return'">Return to applicant</x-button>
                                </div>
                                <span class="text-[12.5px] text-muted-foreground">Choose what to fix. {{ $pi->name }} corrects it and sends it again.</span>
                            </div>
                        </div>
                        <div class="flex flex-col gap-3" x-show="mode === 'return'" x-cloak>
                            <fieldset class="flex flex-col gap-1.5">
                                <legend class="mb-1.5 text-[12.5px] text-muted-foreground">Sections to correct</legend>
                                <div class="grid gap-x-4 gap-y-1.5 sm:grid-cols-2">
                                    @foreach($sections as $value => $label)
                                        <label class="flex items-start gap-2 text-[13px]"><input type="checkbox" class="checkbox mt-0.5" name="sections[]" value="{{ $value }}" @checked(in_array($value, old('sections', []), true)) :disabled="mode !== 'return'">{{ $label }}</label>
                                    @endforeach
                                </div>
                                @error('sections')<span class="error-text">{{ $message }}</span>@enderror
                            </fieldset>
                            <label class="flex flex-col gap-1">
                                <span class="text-[12.5px] text-muted-foreground">Note to {{ $pi->name }}</span>
                                <textarea name="note" rows="3" class="textarea text-[13px]" x-model="note" :disabled="mode !== 'return'"></textarea>
                                @error('screening_note')<span class="error-text" x-show="mode === 'return'">{{ $message }}</span>@enderror
                            </label>
                            <div class="flex flex-col gap-1 rounded-lg border border-warn-line bg-card px-3 py-2.5" x-show="note.trim()">
                                <span class="text-xs font-medium text-warn-ink">What {{ $pi->name }} will read</span>
                                <b class="text-[13.5px] font-semibold">GMU has asked for changes to your concept note</b>
                                <span class="text-[13px] text-gray-700" x-text="note"></span>
                            </div>
                            <div class="flex justify-end gap-2">
                                <x-button variant="ghost" x-on:click="mode = null">Cancel</x-button>
                                <x-button type="submit" name="result" value="return" variant="caution" icon="rotate-ccw">Return to {{ $pi->name }}</x-button>
                            </div>
                        </div>
                    </div>

                    <div class="flex flex-col gap-3 px-4 py-3.5" :class="mode === 'ineligible' ? 'bg-danger-soft/60' : ''">
                        <div class="flex items-start gap-3">
                            <span class="grid size-8 shrink-0 place-items-center rounded-lg bg-danger text-white" aria-hidden="true"><x-icon name="x-circle" class="size-4" /></span>
                            <div class="flex min-w-0 flex-1 flex-col gap-1">
                                <div class="flex min-h-8 flex-wrap items-center justify-between gap-2">
                                    <b class="text-[13.5px] font-semibold">Close as not eligible</b>
                                    <x-button variant="stop" icon="x-circle" x-show="mode !== 'ineligible'" x-on:click="mode = 'ineligible'">Close as not eligible</x-button>
                                </div>
                                <span class="text-[12.5px] text-muted-foreground">The note leaves the call. {{ $pi->name }} is told the reason.</span>
                            </div>
                        </div>
                        <div class="flex flex-col gap-2.5 rounded-lg border border-danger-line bg-danger-soft p-3" x-show="mode === 'ineligible'" x-cloak>
                            <b class="text-[13.5px] font-semibold text-danger-ink">Close {{ $application->reference }} as not eligible?</b>
                            <span class="text-[13px] text-gray-700">This can’t be undone. {{ $pi->name }} will read this reason:</span>
                            <textarea name="note" rows="3" class="textarea bg-card text-[13px]" x-model="reason" :disabled="mode !== 'ineligible'" aria-label="Reason the applicant will read"></textarea>
                            @error('screening_note')<span class="error-text" x-show="mode === 'ineligible'">{{ $message }}</span>@enderror
                            <div class="flex justify-end gap-2">
                                <x-button variant="ghost" x-on:click="mode = null">Cancel</x-button>
                                <x-button type="submit" name="result" value="ineligible" variant="stop" icon="x-circle">Close as not eligible</x-button>
                            </div>
                        </div>
                    </div>
                </x-card>
            @else
                @php $recordTone = ['return' => ['warn', 'rotate-ccw'], 'ineligible' => ['danger', 'x-circle']][$latest->result] ?? ['pass', 'check']; @endphp
                <x-card title="Screening record" description="Kept in the history and the audit register" icon="clipboard-check" icon-tone="ink">
                    <div class="flex flex-col gap-3 text-[13px]">
                        <div><x-badge :tone="$recordTone[0]" :icon="$recordTone[1]">{{ \Illuminate\Support\Str::ucfirst(SeedScreening::RESULTS[$latest->result]) }}</x-badge><span class="block text-muted-foreground">{{ $latest->created_at->format('j M Y H:i') }} · {{ $latest->screener?->name }}</span></div>
                        @if($latest->sections)<p class="text-gray-700">Asked to correct <b class="font-medium">{{ implode(', ', $latest->sectionLabels()) }}</b>.</p>@endif
                        @if($latest->note)<blockquote class="rounded-lg bg-muted px-3 py-2 text-gray-700">{{ $latest->note }}</blockquote>@endif
                        @if($application->status === S::SCREENED)
                            <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-warn-line bg-warn-soft px-3 py-2.5">
                                <span class="text-warn-ink">Next: GMU assigns at least {{ W::MIN_REVIEWERS }} reviewers.</span>
                                <x-button variant="primary" iconRight="chevron-right" :href="route('seed.submissions.show', [$application, 'step' => 2])">Assign reviewers</x-button>
                            </div>
                        @elseif($application->status === S::DRAFT)
                            <p class="rounded-lg border border-warn-line bg-warn-soft px-3 py-2.5 text-warn-ink">With {{ $pi->name }} to correct and send again.</p>
                        @endif
                    </div>
                </x-card>
            @endif
        </div>
    </form>
