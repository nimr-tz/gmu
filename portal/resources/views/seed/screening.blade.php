@extends('layouts.app')

{{--
    GMU screens one concept note, from the owner's screening design (the
    "GMU screening page" canvas, approved 15 Dec 2026). The Decision template:
    the note → what the portal checked → GMU's judgement → earlier screenings
    → the decision last, each outcome saying what happens before it is pressed.
    Once screened, the page stays as a read-only record of the screening.
--}}

@php
    use App\Support\SeedGrant as S;
    use App\Models\Seed\SeedScreening;
    use App\Services\SeedGrant\Workflow as W;

    $call    = $application->call;
    $form    = $call->form();
    $pi      = $application->pi;
    $open    = $application->status === S::SUBMITTED;
    $latest  = $open ? null : $application->screenings->last();
    $earlier = $open ? $application->screenings : $application->screenings->slice(0, -1);
    $firstSent = $application->firstConceptSubmittedAt();
    $corrected = $application->screenings->contains('result', 'return')
        && $firstSent?->format('Y-m-d H:i:s') !== $application->concept_submitted_at?->format('Y-m-d H:i:s');

    $answers = $open ? array_map('strval', old('checks', [])) : array_map(fn ($v) => $v ? '1' : '0', $latest?->checks ?? []);
    $reasons = $open ? old('reasons', []) : ($latest?->reasons ?? []);
    $metAll  = collect($facts)->every(fn ($f) => $f['ok']);
    $met     = collect($facts)->where('ok', true)->count();

    // Sections of the note, lettered as the call document letters them.
    $questions = [];
    $lettered = [];
    foreach ($form->sections('concept') as $key => [$heading, , $limit]) {
        if (preg_match('/^(\d+)\.\s*(.+)$/u', $heading, $m)) {
            $questions[$key] = [$m[1], $m[2], $limit];
        } elseif (preg_match('/^([A-Z])\.\s*(.+)$/u', $heading, $m)) {
            $lettered[$key] = [$m[1], \Illuminate\Support\Str::ucfirst($m[2]), $limit];
        }
    }
    $letterChip = ['A' => 'bg-blue-100 text-blue-700', 'B' => 'bg-violet-100 text-violet-700', 'C' => 'bg-sky-100 text-sky-700', 'D' => 'bg-pink-100 text-pink-700', 'E' => 'bg-indigo-100 text-indigo-700'];
    $chip = 'inline-grid size-[22px] shrink-0 place-items-center rounded-md text-xs font-bold';
    $limitChip = 'inline-flex h-5 shrink-0 items-center rounded-md bg-violet-50 px-1.5 text-[11.5px] font-medium tabular-nums text-violet-700';
    $sectionHead = 'flex items-center justify-between gap-3 text-[13.5px] font-semibold';
@endphp

@section('title', 'Screening · ' . $application->reference)
@section('context', 'Grants · Submissions · ' . $application->reference)
@section('topbar-colour', 'bg-foreground')

@section('content')
<div class="flex flex-col gap-4">

    {{-- Where GMU is: the call's tint, the note, its place in the queue, the eight steps. --}}
    <div class="{{ $call->tintClass() }} flex flex-col gap-5 rounded-xl border border-tint-line bg-tint px-5 pb-4 pt-[18px]">
        <header class="flex flex-wrap items-end justify-between gap-x-6 gap-y-3">
            <div class="flex min-w-0 flex-[1_1_520px] flex-col gap-1.5">
                <span class="flex flex-wrap items-center gap-2 text-[13px] text-muted-foreground">
                    @include('seed.partials.call-tag', ['call' => $call, 'short' => true])
                    {{ $open ? 'Concept note screening' : 'Screening record' }}
                </span>
                <h1 class="text-balance text-[22px] font-semibold leading-[30px] tracking-[-0.02em]">{{ $application->title ?: 'Untitled' }}</h1>
                <p class="flex flex-wrap items-center gap-x-2 gap-y-1 text-[13.5px] text-muted-foreground">
                    <span class="font-mono text-[12.5px] text-gray-700">{{ $application->reference }}</span>
                    <span aria-hidden="true">·</span><span class="font-medium text-foreground">{{ $pi->name }}</span>
                    @if($pi->designation || $pi->research_center)<span aria-hidden="true">·</span><span>{{ collect([$pi->designation, $pi->research_center])->filter()->implode(', ') }}</span>@endif
                    @include('seed.partials.status')
                </p>
            </div>
            @if($open && $position)
                <nav class="flex items-center gap-2" aria-label="Notes waiting in this call">
                    <span class="text-[13px] text-muted-foreground"><b class="font-semibold text-foreground">{{ $position }} of {{ $waiting->count() }}</b> waiting in this call</span>
                    <x-button variant="outline" icon="chevron-left" :href="$previous ? route('seed.submissions.screening', $previous) : null" :disabled="! $previous">Previous</x-button>
                    <x-button variant="outline" iconRight="chevron-right" :href="$next ? route('seed.submissions.screening', $next) : null" :disabled="! $next">Next</x-button>
                </nav>
            @endif
        </header>
        @include('seed.partials.track')
    </div>

    <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <x-kpi tone="sky" :title="$corrected ? 'Corrected concept note' : 'Submitted'"
               :value="$application->concept_submitted_at?->format('j M Y') ?? '—'"
               :note="$corrected ? 'First sent ' . $firstSent->format('j M Y') : $application->concept_submitted_at?->format('H:i') . ' · ' . $application->concept_submitted_at?->diffForHumans()" />
        @if($form->mentorWords() !== null)
            <x-kpi tone="violet" title="Mentor" :value="$application->mentor_name ?: 'Not named'"
                   :note="collect([$application->mentor_designation, $application->mentor_centre])->filter()->implode(', ') ?: null" />
        @endif
        <x-kpi tone="blue" title="Requested" :value="S::tzs($application->budgetTotal('concept'))"
               :note="'Call range TZS ' . number_format($call->min_amount / 1e6, 0) . 'M to ' . number_format($call->max_amount / 1e6, 0) . 'M'" />
        <x-kpi tone="pink" title="Length" :value="$application->pageEstimate('concept') . ' pages'" :note="'The call allows ' . S::CONCEPT_MAX_PAGES" />
    </div>

    <form method="POST" action="{{ route('seed.submissions.screen', $application) }}" class="flex flex-wrap items-start gap-4"
          x-data="{
              answers: @js((object) $answers),
              reasons: @js((object) $reasons),
              mode: @js(old('result') === 'return' ? 'return' : (old('result') === 'ineligible' ? 'ineligible' : null)),
              factsMet: @js($metAll),
              keys: @js(array_keys($judgements)),
              note: @js(old('result') === 'return' ? old('note', '') : ''),
              reason: @js(old('result') === 'ineligible' ? old('note', '') : ''),
              get anyNo() { return this.keys.some(k => this.answers[k] === '0') },
              get allYes() { return this.keys.every(k => this.answers[k] === '1') },
              get canEligible() { return this.factsMet && this.allYes },
              openIneligible() {
                  this.mode = 'ineligible';
                  if (! this.reason.trim()) this.reason = this.keys.filter(k => this.answers[k] === '0').map(k => this.reasons[k] || '').filter(Boolean).join(' ');
              },
          }">
        @csrf

        {{-- The thing being judged: the concept note, open on arrival. --}}
        <x-card class="min-w-0 flex-[999_1_560px]" title="The concept note" :description="'Sections A to E, as ' . $pi->name . ' sent them'" icon="file-text" icon-tone="blue" flush>
            <x-slot:actions><span class="text-[12.5px] text-muted-foreground">Call {{ $call->code }} form</span></x-slot:actions>
            <div class="flex flex-col divide-y divide-gray-100 px-5 pb-5 pt-1">
                <section class="flex flex-col gap-3 py-4">
                    <h2 class="{{ $sectionHead }}"><span class="flex items-center gap-2"><span class="{{ $chip }} {{ $letterChip['A'] }}">A</span>Applicant and mentor</span></h2>
                    <dl class="grid gap-x-6 gap-y-3 text-[13.5px] sm:grid-cols-2">
                        <div><dt class="text-[12.5px] text-muted-foreground">Principal investigator</dt><dd>{{ collect([$pi->name, $pi->designation, $pi->research_center])->filter()->implode(', ') }}</dd></div>
                        @if($form->coInvestigatorWords() !== null)
                            <div><dt class="text-[12.5px] text-muted-foreground">Co-investigators</dt><dd>{{ $application->conceptField('co_investigators') ?: 'None named' }}</dd></div>
                        @endif
                        @if($form->mentorWords() !== null)
                            <div><dt class="text-[12.5px] text-muted-foreground">Scientific mentor</dt><dd>{{ collect([$application->mentor_name, $application->mentor_designation, $application->mentor_centre])->filter()->implode(', ') ?: 'Not named' }}</dd></div>
                        @endif
                        @if($prior = $form->priorGrant())
                            <div><dt class="text-[12.5px] text-muted-foreground">Earlier grant over USD {{ number_format($prior['usd']) }}</dt>
                                <dd>{{ ['no' => 'No', 'yes' => 'Yes'][$application->priorLargeGrant()] ?? 'Not answered' }}@if($application->priorLargeGrant() === 'yes' && $application->conceptField('prior_grant_details')) · {{ $application->conceptField('prior_grant_details') }}@endif</dd></div>
                        @endif
                        @if($form->mentorWords() !== null && $application->mentor_suitability)
                            <div class="sm:col-span-2"><dt class="text-[12.5px] text-muted-foreground">Why this mentor</dt><dd class="text-pretty">{{ $application->mentor_suitability }}</dd></div>
                        @endif
                    </dl>
                </section>

                <section class="flex flex-col gap-3.5 py-4">
                    <h2 class="{{ $sectionHead }}"><span class="flex items-center gap-2"><span class="{{ $chip }} {{ $letterChip['B'] }}">B</span>The study</span></h2>
                    @foreach($questions as $key => [$number, $heading, $limit])
                        @php
                            $text = $application->sectionText('concept', $key);
                            $choice = $form->choices()[$key] ?? null;
                            $answer = $choice ? $application->choice($key) : null;
                        @endphp
                        <details class="group rounded-lg border border-gray-100 open:border-transparent" @if($loop->index < 4) open @endif>
                            <summary class="flex cursor-pointer list-none items-center justify-between gap-3 px-3 py-2 text-[13px] font-medium group-open:px-0 group-open:py-0 [&::-webkit-details-marker]:hidden">
                                <span><span class="font-mono font-semibold text-violet-700">{{ $number }}</span> · {{ $heading }}</span>
                                <span class="flex items-center gap-2">
                                    @if($choice)<span class="text-muted-foreground">{{ $choice['options'][$answer] ?? 'Not answered' }}</span>@endif
                                    <span class="{{ $limitChip }}">{{ S::wordCount($text) }} / {{ $limit }} words</span>
                                    <x-icon name="chevron-down" class="size-3.5 text-subtle transition-transform group-open:rotate-180" />
                                </span>
                            </summary>
                            @if($text !== '')
                                <p class="prose-text mt-1.5 max-w-[72ch] text-[13.5px]">{{ $text }}</p>
                            @elseif(! $choice || $form->sectionRequired($key, $answer))
                                <p class="mt-1.5 text-[13px] italic text-muted-foreground">Not answered.</p>
                            @endif
                        </details>
                    @endforeach
                </section>

                @foreach($lettered as $key => [$letter, $heading, $limit])
                    @php $text = $application->sectionText('concept', $key); @endphp
                    <section class="flex flex-col gap-2 py-4">
                        <h2 class="{{ $sectionHead }}">
                            <span class="flex items-center gap-2"><span class="{{ $chip }} {{ $letterChip[$letter] ?? $letterChip['C'] }}">{{ $letter }}</span>{{ $heading }}</span>
                            <span class="{{ $limitChip }}">{{ S::wordCount($text) }} / {{ $limit }} words</span>
                        </h2>
                        @if($text !== '')<p class="prose-text max-w-[72ch] text-[13.5px]">{{ $text }}</p>@else<p class="text-[13px] italic text-muted-foreground">Not answered.</p>@endif
                    </section>
                @endforeach

                <section class="flex flex-col gap-2 py-4">
                    <h2 class="{{ $sectionHead }}">
                        <span class="flex items-center gap-2"><span class="{{ $chip }} {{ $letterChip['D'] }}">D</span>Budget</span>
                        <span class="font-mono text-[13.5px] tabular-nums">{{ S::tzs($application->budgetTotal('concept')) }}</span>
                    </h2>
                    @if($application->budgetLines('concept')->isNotEmpty())
                        <ul class="flex flex-col text-[13px]">
                            @foreach($application->budgetLines('concept') as $line)
                                <li class="flex justify-between gap-4 border-b border-gray-100 py-1.5 last:border-0"><span class="text-gray-700">{{ $line->item }}</span><span class="font-mono tabular-nums">{{ number_format($line->total()) }}</span></li>
                            @endforeach
                        </ul>
                    @endif
                </section>

                @if($form->declarations())
                    @php $ticked = $application->declarations(); @endphp
                    <section class="flex flex-col gap-2 pt-4">
                        <h2 class="{{ $sectionHead }}"><span class="flex items-center gap-2"><span class="{{ $chip }} {{ $letterChip['E'] }}">E</span>Declaration</span></h2>
                        <ul class="flex flex-col gap-1.5 text-[13px] text-gray-700">
                            @foreach($form->declarations() as $value => $statement)
                                @php $on = in_array($value, $ticked, true); @endphp
                                <li class="flex gap-2"><x-icon :name="$on ? 'check' : 'x'" class="mt-0.5 size-3.5 shrink-0 {{ $on ? 'text-indigo-600' : 'text-danger-ink' }}" />{{ $statement }}</li>
                            @endforeach
                        </ul>
                    </section>
                @endif
            </div>
        </x-card>

        {{-- The criteria, then the decision. --}}
        <div class="flex min-w-0 max-w-full flex-[1_1_420px] flex-col gap-4">
            <x-card title="Checked by the portal" description="From the profile and the form. GMU doesn’t tick these." icon="shield-check" icon-tone="sky" flush>
                <x-slot:actions><x-badge :tone="$metAll ? 'ok' : 'danger'" dot>{{ $met }} of {{ count($facts) }} met</x-badge></x-slot:actions>
                <table class="w-full text-left">
                    <caption class="sr-only">Eligibility facts the portal checked</caption>
                    <tbody>
                        @foreach($facts as $fact)
                            <tr class="border-b border-gray-100 align-top last:border-0">
                                <th scope="row" class="w-[34%] py-2.5 pl-4 pr-3 text-[13px] font-medium">{{ $fact['label'] }}</th>
                                <td class="py-2.5 pr-3 text-[13px] text-gray-700">{{ $fact['value'] }}<span class="block text-xs text-muted-foreground">{{ $fact['evidence'] }}</span></td>
                                <td class="py-2.5 pr-4 text-right"><x-badge :tone="$fact['ok'] ? 'ok' : 'danger'" :icon="$fact['ok'] ? 'check' : 'x'">{{ $fact['ok'] ? 'Met' : 'Not met' }}</x-badge></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </x-card>

            <x-card title="GMU’s judgement" :description="$open ? 'Yes or no, with a reason when it is no' : 'As GMU answered on ' . $latest?->created_at->format('j M Y')" icon="scale" icon-tone="violet" flush>
                <div class="flex flex-col divide-y divide-gray-100">
                    @foreach($judgements as $key => [$title, $question])
                        <div class="flex flex-col gap-2 px-4 py-3">
                            <div class="flex items-start justify-between gap-3">
                                <div class="min-w-0" id="judge-{{ $key }}">
                                    <span class="block text-[13.5px] font-medium">{{ $title }}</span>
                                    <span class="block text-[12.5px] text-muted-foreground">{{ $question }}</span>
                                </div>
                                @if(! $open && ! isset($answers[$key]))
                                    <span class="shrink-0 text-[12.5px] text-muted-foreground">Not recorded</span>
                                @else
                                <div role="radiogroup" aria-labelledby="judge-{{ $key }}" class="inline-flex shrink-0 gap-0.5 rounded-lg border border-border bg-card p-0.5">
                                    <label class="cursor-pointer">
                                        <input type="radio" class="peer sr-only" name="checks[{{ $key }}]" value="1" aria-label="Yes" x-model="answers['{{ $key }}']" @checked(($answers[$key] ?? null) === '1') @disabled(! $open)>
                                        <span class="inline-flex h-[26px] items-center rounded-md px-2.5 text-[13px] text-muted-foreground peer-checked:bg-ok-soft peer-checked:font-semibold peer-checked:text-ok-ink peer-focus-visible:ring-2 peer-focus-visible:ring-ring">Yes</span>
                                    </label>
                                    <label class="cursor-pointer">
                                        <input type="radio" class="peer sr-only" name="checks[{{ $key }}]" value="0" aria-label="No" x-model="answers['{{ $key }}']" @checked(($answers[$key] ?? null) === '0') @disabled(! $open)>
                                        <span class="inline-flex h-[26px] items-center rounded-md px-2.5 text-[13px] text-muted-foreground peer-checked:bg-warn-soft peer-checked:font-semibold peer-checked:text-warn-ink peer-focus-visible:ring-2 peer-focus-visible:ring-ring">No</span>
                                    </label>
                                </div>
                                @endif
                            </div>
                            @if($open)
                                <label class="flex flex-col gap-1" x-show="answers['{{ $key }}'] === '0'" x-cloak>
                                    <span class="text-[12.5px] text-muted-foreground">Why not, in a sentence the applicant can read</span>
                                    <textarea name="reasons[{{ $key }}]" rows="2" class="textarea border-warn-line bg-warn-soft/40 text-[13px]" x-model="reasons['{{ $key }}']" :disabled="answers['{{ $key }}'] !== '0'"></textarea>
                                    @error("reasons.$key")<span class="error-text">{{ $message }}</span>@enderror
                                </label>
                            @elseif(filled($reasons[$key] ?? null))
                                <p class="rounded-lg bg-warn-soft px-3 py-2 text-[13px] text-warn-ink">{{ $reasons[$key] }}</p>
                            @endif
                        </div>
                    @endforeach
                </div>
            </x-card>

            @if($earlier->isNotEmpty())
                <x-card title="Earlier screenings" :description="$earlier->where('result', 'return')->count() === 1 ? 'This note was returned once and corrected' : 'This note was returned ' . $earlier->where('result', 'return')->count() . ' times and corrected'" icon="history" icon-tone="indigo">
                    <ol class="flex flex-col gap-3.5 text-[13px]">
                        @foreach($earlier as $sc)
                            <li class="flex gap-2.5">
                                <span class="mt-1.5 size-2 shrink-0 rounded-full bg-gray-400" aria-hidden="true"></span>
                                <div><b class="font-medium">{{ $loop->first ? 'First sent' : 'Corrected and sent again' }}</b><span class="block text-muted-foreground">{{ $sc->submitted_at?->format('j M Y H:i') ?? 'Date not kept' }} · {{ $pi->name }}</span></div>
                            </li>
                            <li class="flex gap-2.5">
                                <span class="mt-1.5 size-2 shrink-0 rounded-full {{ ['return' => 'bg-warn', 'ineligible' => 'bg-danger'][$sc->result] ?? 'bg-primary' }}" aria-hidden="true"></span>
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
                    @error('checks')<x-alert tone="danger" class="m-4 mb-0">{{ $message }}</x-alert>@enderror
                    @error('result')<x-alert tone="danger" class="m-4 mb-0">{{ $message }}</x-alert>@enderror

                    <div class="flex items-center gap-3 border-b border-gray-100 px-4 py-3.5" :class="canEligible && ! mode ? 'bg-blue-50/60' : ''">
                        <span class="grid size-8 shrink-0 place-items-center rounded-lg text-white" :class="canEligible ? 'bg-primary' : 'bg-gray-300'" aria-hidden="true"><x-icon name="check" class="size-4" /></span>
                        <div class="flex min-w-0 flex-1 flex-col">
                            <b class="text-[13.5px] font-semibold">Mark eligible</b>
                            <span class="text-[12.5px] text-muted-foreground">Goes to reviewer assignment. {{ $pi->name }} is told it passed screening.</span>
                            <span class="text-[12.5px] text-muted-foreground" x-show="! canEligible" x-cloak>{{ $metAll ? 'Answer yes to every judgement first.' : 'The portal’s checks are not all met.' }}</span>
                        </div>
                        <x-button type="submit" name="result" value="eligible" variant="primary" x-bind:disabled="! canEligible">Mark eligible</x-button>
                    </div>

                    <div class="flex flex-col gap-3 border-b border-gray-100 px-4 py-3.5" :class="mode === 'return' ? 'bg-amber-50/50' : ''">
                        <div class="flex items-center gap-3">
                            <span class="grid size-8 shrink-0 place-items-center rounded-lg bg-warn text-white" aria-hidden="true"><x-icon name="rotate-ccw" class="size-4" /></span>
                            <div class="flex min-w-0 flex-1 flex-col">
                                <b class="text-[13.5px] font-semibold">Return to applicant</b>
                                <span class="text-[12.5px] text-muted-foreground">Choose what to fix. {{ $pi->name }} corrects it and sends it again.</span>
                            </div>
                            <x-button variant="outline" x-show="mode !== 'return'" x-on:click="mode = 'return'">Return to applicant</x-button>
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
                                <x-button type="submit" name="result" value="return" variant="primary">Return to {{ $pi->name }}</x-button>
                            </div>
                        </div>
                    </div>

                    <div class="flex flex-col gap-3 px-4 py-3.5" :class="mode === 'ineligible' ? 'bg-red-50/50' : ''">
                        <div class="flex items-center gap-3">
                            <span class="grid size-8 shrink-0 place-items-center rounded-lg bg-danger text-white" aria-hidden="true"><x-icon name="x-circle" class="size-4" /></span>
                            <div class="flex min-w-0 flex-1 flex-col">
                                <b class="text-[13.5px] font-semibold">Close as not eligible</b>
                                <span class="text-[12.5px] text-muted-foreground">The note leaves the call. {{ $pi->name }} is told the reason.</span>
                            </div>
                            <x-button variant="outline" class="text-danger-ink" x-show="mode !== 'ineligible'" x-on:click="openIneligible()">Close as not eligible</x-button>
                        </div>
                        <div class="flex flex-col gap-2.5 rounded-lg border border-danger-line bg-danger-soft p-3" x-show="mode === 'ineligible'" x-cloak>
                            <b class="text-[13.5px] font-semibold text-danger-ink">Close {{ $application->reference }} as not eligible?</b>
                            <span class="text-[13px] text-gray-700">This can’t be undone. {{ $pi->name }} will read this reason:</span>
                            <textarea name="note" rows="3" class="textarea bg-card text-[13px]" x-model="reason" :disabled="mode !== 'ineligible'" aria-label="Reason the applicant will read"></textarea>
                            @error('screening_note')<span class="error-text" x-show="mode === 'ineligible'">{{ $message }}</span>@enderror
                            <div class="flex justify-end gap-2">
                                <x-button variant="ghost" x-on:click="mode = null">Cancel</x-button>
                                <x-button type="submit" name="result" value="ineligible" variant="danger">Close as not eligible</x-button>
                            </div>
                        </div>
                    </div>
                </x-card>
            @else
                <x-card title="Screening record" description="Kept in the history and the audit register" icon="check" icon-tone="blue">
                    <div class="flex flex-col gap-3 text-[13px]">
                        <div><b class="text-[13.5px] font-semibold">{{ \Illuminate\Support\Str::ucfirst(SeedScreening::RESULTS[$latest->result]) }}</b><span class="block text-muted-foreground">{{ $latest->created_at->format('j M Y H:i') }} · {{ $latest->screener?->name }}</span></div>
                        @if($latest->sections)<p class="text-gray-700">Asked to correct <b class="font-medium">{{ implode(', ', $latest->sectionLabels()) }}</b>.</p>@endif
                        @if($latest->note)<blockquote class="rounded-lg bg-muted px-3 py-2 text-gray-700">{{ $latest->note }}</blockquote>@endif
                        @if($application->status === S::SCREENED)
                            <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-warn-line bg-warn-soft px-3 py-2.5">
                                <span class="text-warn-ink">Next: GMU assigns at least {{ W::MIN_REVIEWERS }} reviewers.</span>
                                <x-button variant="primary" :href="route('seed.submissions.show', $application)">Assign reviewers</x-button>
                            </div>
                        @elseif($application->status === S::DRAFT)
                            <p class="rounded-lg border border-warn-line bg-warn-soft px-3 py-2.5 text-warn-ink">With {{ $pi->name }} to correct and send again.</p>
                        @else
                            <x-button variant="outline" :href="route('seed.submissions.show', $application)">Open the submission record</x-button>
                        @endif
                    </div>
                </x-card>
            @endif
        </div>
    </form>
</div>
@endsection
