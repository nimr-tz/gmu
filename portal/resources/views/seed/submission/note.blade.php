{{--
    The concept note, one section at a time (the owner, 15 Dec 2026: "they can just
    see the title of the budget and work on them"). An outline on the left, lettered
    as the call document letters them, with B's questions under B (folded until B is
    chosen); the chosen part
    fills the right. No previous/next footer: the outline is the way round (the owner, 15 Dec 2026).
    The whole outline is always shown and stays in view while the text scrolls; a
    click takes you straight to that part (the owner, 15 Dec 2026).
    Expects $application.
--}}
@php
    use App\Support\SeedGrant as S;

    $form = $application->call->form();
    $pi   = $application->pi;

    $questions = [];
    $lettered  = [];
    foreach ($form->sections('concept') as $key => [$heading, , $limit]) {
        if (preg_match('/^(\d+)\.\s*(.+)$/u', $heading, $m)) {
            $text = $application->sectionText('concept', $key);
            $choice = $form->choices()[$key] ?? null;
            $answer = $choice ? $application->choice($key) : null;
            $questions['B' . $m[1]] = [
                'title' => $m[2], 'limit' => $limit, 'text' => $text, 'words' => S::wordCount($text),
                'choice' => $choice ? ($choice['options'][$answer] ?? 'Not answered') : null,
                'needed' => ! $choice || $form->sectionRequired($key, $answer),
            ];
        } elseif (preg_match('/^([A-Z])\.\s*(.+)$/u', $heading, $m)) {
            $text = $application->sectionText('concept', $key);
            $lettered[$m[1]] = ['title' => \Illuminate\Support\Str::ucfirst($m[2]), 'limit' => $limit, 'text' => $text, 'words' => S::wordCount($text)];
        }
    }
    $references = $application->references('concept');
    $declared   = $application->declarations();
    $hasMentor  = $form->mentorWords() !== null;

    // The outline, in the call's order: titles only (the owner, 15 Dec 2026).
    $outline = ['A' => ['A', $hasMentor ? 'Applicant and mentor' : 'Applicant and team']];
    $outline['B'] = ['B', 'The study'];
    foreach ($lettered as $letter => $l) {
        $outline[$letter] = [$letter, $l['title']];
    }
    $outline['D'] = ['D', 'Budget'];
    if ($form->declarations()) {
        $outline['E'] = ['E', 'Declaration'];
    }
    if (filled($references)) {
        $outline['R'] = ['R', 'References'];
    }

    // Section A as a team: the PI leads; the mentor advises; co-investigators work with them.
    // Co-investigators are written as "Name, role; Name, role", so each becomes their own entry.
    $initials = fn (?string $name) => collect(preg_split('/\s+/', trim(preg_replace('/^(Dr|Mr|Mrs|Ms|Prof|Eng)\.?\s+/i', '', (string) $name))))
        ->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('') ?: '?';
    $coText = $form->coInvestigatorWords() !== null ? trim((string) $application->conceptField('co_investigators')) : '';
    $cos = [];
    foreach (array_filter(array_map('trim', preg_split('/[;\n]+/', rtrim($coText, '. ')))) as $co) {
        $cos[] = array_pad(array_map('trim', explode(',', $co, 2)), 2, '');
    }
    // Everyone below the PI, in the order they hang from the lead: the mentor first.
    $branches = [];
    if ($hasMentor) {
        $branches[] = ['mentor', $application->mentor_name ?: 'Not named', collect([$application->mentor_designation, $application->mentor_centre])->filter()->implode(' · ')];
    }
    foreach ($cos as [$coName, $coRole]) {
        $branches[] = ['co', $coName, $coRole];
    }
    $teamSize = 1 + count($cos) + ($hasMentor && $application->mentor_name ? 1 : 0);

    // Each letter keeps its hue on its chip.
    $hue = [
        'A' => 'bg-blue-100 text-blue-700',
        'B' => 'bg-violet-100 text-violet-700',
        'C' => 'bg-sky-100 text-sky-700',
        'D' => 'bg-pink-100 text-pink-700',
        'E' => 'bg-indigo-100 text-indigo-700',
        'R' => 'bg-gray-200 text-gray-700',
    ];
    $chip  = 'inline-grid size-[22px] shrink-0 place-items-center rounded-md text-xs font-bold';
    $words = 'inline-flex h-5 shrink-0 items-center rounded-md px-1.5 text-[11.5px] font-medium tabular-nums';
    $head  = 'flex flex-wrap items-start justify-between gap-3';
@endphp

<x-card title="The concept note" :description="'As ' . $pi->name . ' sent it · one section at a time'" icon="file-text" icon-tone="blue" flush class="shadow-lift"
        x-data="{ p: 'A', bOpen: false,
                  // The study opens with its first question; pressed again, it folds and keeps your place.
                  toggleB(first) { if (! this.p.startsWith('B')) { this.bOpen = true; this.show(first) } else { this.bOpen = ! this.bOpen } },
                  show(k) { if (! k.startsWith('B')) this.bOpen = false; this.p = k; this.$nextTick(() => { const r = this.$refs.text.getBoundingClientRect(); if (r.top < 56 || r.top > innerHeight * 0.6) this.$refs.text.scrollIntoView({ block: 'start', behavior: 'smooth' }) }) } }">
    <x-slot:actions><span class="text-[12.5px] text-muted-foreground">Call {{ $application->call->code }} form</span></x-slot:actions>

    <div class="grid md:grid-cols-[272px_minmax(0,1fr)]">
        {{-- The outline --}}
        <nav aria-label="Sections of the concept note" class="p-2.5 md:pr-0">
          {{-- An inset ink panel that stays in view while the text scrolls (the owner, 15 Dec 2026). --}}
          <div class="rounded-xl bg-foreground p-2 text-white md:sticky md:top-14 md:max-h-[calc(100vh-4.5rem)] md:overflow-y-auto md:overscroll-contain">
            <ol class="flex flex-col gap-0.5">
                @foreach($outline as $key => [$letter, $title])
                    @php $target = $key === 'B' ? array_key_first($questions) : $key; @endphp
                    <li>
                        <button type="button" @click="{{ $key === 'B' ? "toggleB('$target')" : "show('$target')" }}" @if($key === 'B') :aria-expanded="bOpen.toString()" @endif
                                :aria-current="{{ $key === 'B' ? "p.startsWith('B')" : "p === '$key'" }} ? 'true' : 'false'"
                                class="flex w-full items-center gap-2.5 rounded-lg px-2.5 py-2 text-left transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                :class="[{{ $key === 'B' ? "p.startsWith('B')" : "p === '$key'" }} ? 'bg-white/15' : 'text-gray-300 hover:bg-white/10 hover:text-white']">
                            <span class="{{ $chip }} {{ $hue[$letter] ?? $hue['C'] }}">@if($key === 'R')<x-icon name="book" class="size-3" />@else{{ $letter }}@endif</span>
                            <span class="min-w-0 flex-1 text-[13px] font-semibold leading-tight">{{ $title }}</span>
                            @if($key === 'B')<x-icon name="chevron-down" class="size-4 text-gray-400 transition-transform" x-bind:class="bOpen && 'rotate-180'" />@endif
                        </button>
                        @if($key === 'B')
                            {{-- Folded until B is chosen, so the other sections stay in sight (the owner, 15 Dec 2026). --}}
                            <ol class="mb-1 mt-0.5 flex flex-col gap-px pl-[30px]" aria-label="Questions in section B" x-show="bOpen" x-cloak>
                                @foreach($questions as $qk => $qn)
                                    @php $flag = ($qn['text'] === '' && $qn['needed']) || $qn['words'] > $qn['limit']; @endphp
                                    <li>
                                        <button type="button" @click="show('{{ $qk }}')" :aria-current="p === '{{ $qk }}' ? 'true' : 'false'"
                                                class="flex w-full items-start gap-2 rounded-md px-2 py-1.5 text-left text-[12.5px] leading-snug transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white/60"
                                                :class="p === '{{ $qk }}' ? 'bg-white/15 font-medium text-white' : 'text-gray-300 hover:bg-white/10 hover:text-white'">
                                            <span class="w-6 shrink-0 pt-px font-mono text-[11.5px] font-semibold text-violet-300">{{ $qk }}</span>
                                            <span class="min-w-0 flex-1">{{ $qn['title'] }}</span>
                                            @if($flag)<span class="mt-1.5 size-1.5 shrink-0 rounded-full bg-danger" title="{{ $qn['text'] === '' ? 'Not answered' : 'Over the word limit' }}"></span>@endif
                                        </button>
                                    </li>
                                @endforeach
                            </ol>
                        @endif
                    </li>
                @endforeach
            </ol>
          </div>
        </nav>

        {{-- The chosen part --}}
        <div class="flex min-w-0 scroll-mt-16 flex-col gap-4 p-5" x-ref="text">
            {{-- A --}}
            <section x-show="p === 'A'" class="flex flex-col gap-4">
                <h3 class="text-[15px] font-semibold">A · {{ $outline['A'][1] }}</h3>
                {{-- The team as a tree (the owner, 15 Dec 2026): the PI leads in solid blue; the mentor
                     and co-investigators branch from them, each in their own colour. --}}
                <div class="flex flex-col">
                    <div class="relative flex items-start gap-4 rounded-xl bg-primary p-4 text-white shadow-lift">
                        <span class="grid size-12 shrink-0 place-items-center rounded-full bg-white/20 text-[15px] font-semibold ring-2 ring-white/40" aria-hidden="true">{{ $initials($pi->name) }}</span>
                        <div class="min-w-0 flex-1">
                            <span class="flex flex-wrap items-center gap-x-2 gap-y-1 text-[12px] font-medium text-blue-100">Principal investigator · leads the study
                                <span class="rounded-full bg-white/15 px-2 py-px text-[11.5px] text-white">Team of {{ $teamSize }}</span></span>
                            <span class="block text-[17px] font-semibold leading-snug">{{ $pi->name }}</span>
                            @if($pi->designation || $pi->research_center)<span class="block text-[13px] text-blue-100">{{ collect([$pi->designation, $pi->research_center])->filter()->implode(' · ') }}</span>@endif
                            @if($prior = $form->priorGrant())
                                <span class="mt-2 inline-flex flex-wrap items-baseline gap-x-1.5 rounded-md bg-white/10 px-2 py-1 text-[12px] text-blue-50">
                                    Earlier grant over USD {{ number_format($prior['usd']) }}:
                                    <b class="font-semibold text-white">{{ ['no' => 'No', 'yes' => 'Yes'][$application->priorLargeGrant()] ?? 'Not answered' }}</b>
                                    @if($application->priorLargeGrant() === 'yes' && $application->conceptField('prior_grant_details'))· {{ $application->conceptField('prior_grant_details') }}@endif
                                </span>
                            @endif
                        </div>
                    </div>

                    @if($branches)
                        <ul class="ml-[39px]" aria-label="The team under the principal investigator">
                            @foreach($branches as [$kind, $name, $detail])
                                @php $mentor = $kind === 'mentor'; @endphp
                                <li class="relative pb-0 pl-8 pt-3">
                                    {{-- The spine down from the lead, and this person's branch off it. --}}
                                    <span class="absolute left-0 top-0 w-0.5 bg-gray-200 {{ $loop->last ? 'h-[calc(0.75rem+30px)]' : 'bottom-0' }}" aria-hidden="true"></span>
                                    <span class="absolute left-0 top-[calc(0.75rem+29px)] w-7 border-t-2 {{ $mentor ? 'border-dashed border-violet-300' : 'border-sky-300' }}" aria-hidden="true"></span>
                                    <div class="rounded-xl border {{ $mentor ? 'border-violet-200 bg-violet-50' : 'border-sky-200 bg-sky-50/60' }}">
                                        <div class="flex items-start gap-3 px-3.5 py-2.5">
                                            <span class="grid size-10 shrink-0 place-items-center rounded-full text-[13px] font-semibold text-white {{ $mentor ? 'bg-violet-500' : 'bg-sky-500' }}" aria-hidden="true">{{ $initials($name) }}</span>
                                            <div class="min-w-0 flex-1">
                                                <span class="block text-[12px] font-medium {{ $mentor ? 'text-violet-700' : 'text-sky-700' }}">{{ $mentor ? 'Scientific mentor · advises' : 'Co-investigator' }}</span>
                                                <span class="block text-[14px] font-semibold leading-snug">{{ $name }}</span>
                                                @if($detail)<span class="block text-[12.5px] text-gray-600">{{ $detail }}</span>@endif
                                            </div>
                                        </div>
                                        @if($mentor && $application->mentor_suitability)
                                            <div class="border-t border-violet-200 px-3.5 py-2.5">
                                                <span class="block text-[12px] font-medium text-violet-700">Why this mentor</span>
                                                <p class="prose-text mt-0.5 max-w-[78ch] text-[13px] text-gray-800">{{ $application->mentor_suitability }}</p>
                                            </div>
                                        @endif
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                    @if($form->coInvestigatorWords() !== null && $cos === [])
                        <p class="ml-[39px] mt-3 border-l-2 border-dashed border-gray-200 pl-8 text-[13px] text-muted-foreground">No co-investigators named.</p>
                    @endif
                </div>
            </section>

            {{-- B, one question at a time --}}
            @foreach($questions as $qk => $qn)
                <section x-show="p === '{{ $qk }}'" x-cloak class="flex flex-col gap-3">
                    <header class="{{ $head }}">
                        <h3 class="text-[15px] font-semibold leading-snug"><span class="font-mono text-violet-700">{{ $qk }}</span> · {{ $qn['title'] }}</h3>
                        <span class="flex items-center gap-2">
                            @if($qn['choice'])<span class="text-[12.5px] text-muted-foreground">{{ $qn['choice'] }}</span>@endif
                            <span class="{{ $words }} {{ $qn['words'] > $qn['limit'] ? 'bg-danger-soft text-danger-ink' : 'bg-violet-100 text-violet-700' }}">{{ $qn['words'] }} / {{ $qn['limit'] }} words</span>
                        </span>
                    </header>
                    @if($qn['text'] !== '')
                        <p class="prose-text max-w-[78ch] text-[13.5px]">{{ $qn['text'] }}</p>
                    @elseif($qn['needed'])
                        <p class="text-[13px] italic text-muted-foreground">Not answered.</p>
                    @else
                        <p class="text-[13px] text-muted-foreground">Not needed for this answer.</p>
                    @endif
                </section>
            @endforeach

            {{-- The lettered sections (C, and any the call adds) --}}
            @foreach($lettered as $letter => $l)
                <section x-show="p === '{{ $letter }}'" x-cloak class="flex flex-col gap-3">
                    <header class="{{ $head }}">
                        <h3 class="text-[15px] font-semibold">{{ $letter }} · {{ $l['title'] }}</h3>
                        <span class="{{ $words }} {{ $l['words'] > $l['limit'] ? 'bg-danger-soft text-danger-ink' : ($hue[$letter] ?? $hue['C']) }}">{{ $l['words'] }} / {{ $l['limit'] }} words</span>
                    </header>
                    @if($l['text'] !== '')<p class="prose-text max-w-[78ch] text-[13.5px]">{{ $l['text'] }}</p>@else<p class="text-[13px] italic text-muted-foreground">Not answered.</p>@endif
                </section>
            @endforeach

            {{-- D · Budget --}}
            @php $lines = $application->budgetLines('concept'); @endphp
            <section x-show="p === 'D'" x-cloak class="flex flex-col gap-3">
                <header class="{{ $head }}">
                    <h3 class="text-[15px] font-semibold">D · Budget</h3>
                    <span class="font-mono text-[15px] font-semibold tabular-nums text-pink-700">{{ S::tzs($application->budgetTotal('concept')) }}</span>
                </header>
                @if($lines->isNotEmpty())
                    @php
                        $sum = max(1, $application->budgetTotal('concept'));
                        $lineHues = ['bg-sky-500', 'bg-violet-500', 'bg-blue-600', 'bg-pink-500', 'bg-indigo-500', 'bg-fuchsia-500'];
                    @endphp
                    {{-- How the total splits, line by line. --}}
                    <div class="flex h-2.5 overflow-hidden rounded-full bg-muted" aria-hidden="true">
                        @foreach($lines as $line)
                            <span class="{{ $lineHues[$loop->index % count($lineHues)] }} h-full" style="width: {{ round($line->total() / $sum * 100, 2) }}%"></span>
                        @endforeach
                    </div>
                    <div class="overflow-hidden rounded-xl border border-border">
                        <table class="w-full text-[13.5px]">
                            <caption class="sr-only">Budget lines, with each line's share of the total</caption>
                            <thead class="bg-muted text-[12px] text-muted-foreground">
                                <tr>
                                    <th scope="col" class="py-2.5 pl-4 pr-3 text-left font-medium">Item</th>
                                    <th scope="col" class="whitespace-nowrap py-2.5 pr-3 text-right font-medium">TZS</th>
                                    <th scope="col" class="whitespace-nowrap py-2.5 pr-4 text-left font-medium">Share</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($lines as $line)
                                    @php $share = $line->total() / $sum * 100; $lineHue = $lineHues[$loop->index % count($lineHues)]; @endphp
                                    <tr class="border-t border-gray-100 even:bg-muted/40">
                                        <td class="py-3 pl-4 pr-3"><span class="flex items-center gap-2"><span class="size-2.5 shrink-0 rounded-sm {{ $lineHue }}" aria-hidden="true"></span>{{ $line->item }}</span></td>
                                        <td class="whitespace-nowrap py-3 pr-3 text-right font-mono font-medium tabular-nums">{{ number_format($line->total()) }}</td>
                                        <td class="py-3 pr-4">
                                            <span class="flex items-center gap-2.5">
                                                <span class="h-1.5 w-14 overflow-hidden rounded-full bg-muted lg:w-20"><span class="block h-full rounded-full {{ $lineHue }}" style="width: {{ round($share, 2) }}%"></span></span>
                                                <span class="w-10 text-right font-mono text-[12px] tabular-nums text-gray-600">{{ number_format($share, 0) }}%</span>
                                            </span>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                            <tfoot>
                                <tr class="border-t border-pink-200 bg-pink-50">
                                    <th scope="row" class="py-3 pl-4 pr-3 text-left font-semibold text-pink-900">Total requested</th>
                                    <td class="whitespace-nowrap py-3 pr-3 text-right font-mono font-semibold tabular-nums text-pink-700">{{ number_format($application->budgetTotal('concept')) }}</td>
                                    <td></td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                @else
                    <p class="text-[13px] italic text-muted-foreground">No budget lines.</p>
                @endif
            </section>

            {{-- E · Declaration --}}
            @if($form->declarations())
                <section x-show="p === 'E'" x-cloak class="flex flex-col gap-3">
                    <h3 class="text-[15px] font-semibold">E · Declaration</h3>
                    <ul class="flex flex-col gap-2.5 text-[13.5px]">
                        @foreach($form->declarations() as $value => $statement)
                            @php $on = in_array($value, $declared, true); @endphp
                            <li class="flex gap-2.5">
                                <span class="mt-0.5 grid size-[18px] shrink-0 place-items-center rounded-full text-white {{ $on ? 'bg-pass' : 'bg-danger' }}"><x-icon :name="$on ? 'check' : 'x'" class="size-3" /></span>
                                <span class="text-gray-700">{{ $statement }}</span>
                            </li>
                        @endforeach
                    </ul>
                    @if($application->concept_submitted_at)
                        <p class="mt-1 rounded-lg bg-indigo-50 px-3 py-2 text-[12.5px] italic text-indigo-700">Declared by {{ $pi->name }} on {{ $application->concept_submitted_at->format('j M Y H:i') }}, when the note was sent.</p>
                    @endif
                </section>
            @endif

            {{-- References: optional, outside the word and page limits --}}
            @if(filled($references))
                <section x-show="p === 'R'" x-cloak class="flex flex-col gap-3">
                    <h3 class="text-[15px] font-semibold">References</h3>
                    <p class="prose-text whitespace-pre-line text-[13.5px]">{{ $references }}</p>
                </section>
            @endif
        </div>
    </div>
</x-card>
