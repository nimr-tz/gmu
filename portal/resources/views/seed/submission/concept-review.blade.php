{{--
    Step 3, concept review, as agreed with the owner on 15 Dec 2026: GMU picks Reviewer A and B
    together; each has 48 hours from then, shown as a timer, and a note whose reviewer runs out of
    time comes back here for someone else; GMU's decision stays locked until both reviews are in; GMU then decides, with the rank in view. The concept note stays on
    the left so GMU can read it while picking reviewers and again when deciding. Double-blind: the
    reviewers never see Section A; GMU does, for the name check.
    GMU's own mark for mentorship is open all along, waiting for neither reviewer.
    Expects the page's shared values plus $slots, $reviewsIn, $score (SeedApplication::conceptScore), $standing (its rank), $pool and $flags (SubmissionsController).
--}}
@php
    use App\Support\SeedGrant as S;
    use App\Models\Seed\SeedReview;
    use App\Services\SeedGrant\Workflow as W;

    $rounds   = $application->rounds->where('stage', 'concept')->sortByDesc('number')->values();
    $round    = $rounds->first();
    $live     = $round && $round->isOpen() && $s === S::CONCEPT_REVIEW;
    $panel    = collect($slots)->filter();
    $waitingOn = $live ? $panel->reject(fn ($a) => $a->submittedIn($round)) : collect();
    $empty    = collect($slots)->filter(fn ($a) => $a === null)->keys()->values();
    $canPick  = $isCurrent && $empty->isNotEmpty() && ($s === S::SCREENED || $live);
    $firstEnd = $waitingOn->filter->due_at->sortBy('due_at')->first();
    $ranOut   = $live ? $application->stageAssignments('concept')->filter(fn ($a) => $a->released_at && $a->released_at >= $round->created_at && $empty->contains($a->label))->sortBy('released_at')->keyBy('label')->sortKeys() : collect();
    $said     = $reviewsIn ? collect($reviewsIn)->map(fn ($r, $l) => 'Reviewer ' . $l . ($form->scored('concept') && $r->total !== null ? ' gave it ' . S::trimNumber($r->total) : ' has commented'))->implode(' and ') . '.' : null;
    $criteria = $form->criteria('concept');
    $questions = $form->conceptQuestions();
    $codes    = $form->sectionCodes('concept');
    $outOf    = S::trimNumber($form->maxTotal('concept'));
    $band     = 'flex flex-wrap items-center justify-between gap-4 rounded-[14px] border px-[22px] py-[18px]';
    $bandKey  = 'text-xs font-semibold uppercase tracking-[0.06em]';
    $sidebar  = 'flex min-w-0 max-w-full flex-[1_1_400px] flex-col gap-4 lg:sticky lg:top-16 lg:max-h-[calc(100vh-5rem)] lg:overflow-y-auto lg:overscroll-contain lg:pb-2 lg:pr-1 [&>*]:shrink-0';
    // Who reviewed in a round: whoever is on the panel now, plus anyone who submitted a review in it.
    $inRound  = fn ($r) => $application->stageAssignments('concept')
        ->filter(fn ($a) => ($r->isOpen() && $a->isActive()) || $a->submittedIn($r))
        ->sortBy('label')->values();
@endphp

<div class="flex flex-wrap items-start gap-5" x-data x-on:countdown-done.window="setTimeout(() => window.location.reload(), 1200)">
    <div class="flex min-w-0 flex-[999_1_600px] flex-col gap-4">

        {{-- Where it stands, with the big timer while reviewers are working. --}}
        @if($isCurrent)
            @if($s === S::SCREENED)
                <div class="{{ $band }} border-dashed border-gray-300 bg-muted">
                    <div><p class="{{ $bandKey }} text-muted-foreground">No reviewers yet</p><p class="mt-0.5 text-[13.5px] text-gray-700">Read the note below and pick Reviewer A and B on the right. Both get it at once and have {{ W::REVIEW_HOURS }} hours each.</p></div>
                    <span class="font-mono text-[44px] font-semibold leading-none tracking-tight text-gray-300 tabular-nums">{{ W::REVIEW_HOURS }}:00:00</span>
                </div>
            @elseif($live && $reviewsIn)
                <div class="{{ $band }} border-blue-200 bg-blue-50">
                    <div><p class="{{ $bandKey }} text-ok-ink">Both reviews are in</p><p class="mt-0.5 text-[13.5px] text-gray-700">{{ $said }} Your decision is open on the right.</p></div>
                    <span class="font-mono text-[34px] font-semibold leading-none text-ok-ink tabular-nums">2 of 2</span>
                </div>
            @elseif($live && $ranOut->isNotEmpty())
                <div class="{{ $band }} border-danger-line bg-danger-soft">
                    <div><p class="{{ $bandKey }} text-danger-ink">Pick a new Reviewer {{ $ranOut->keys()->join(' and ') }}</p>
                        <p class="mt-0.5 text-[13.5px] text-gray-700">@foreach($ranOut as $a){{ $a->reviewer->name }} did not submit in {{ W::REVIEW_HOURS }} hours, by {{ $a->due_at->format('j M Y H:i') }} EAT. @endforeach The note is back with you: pick someone else on the right.@if($firstEnd) Reviewer {{ $firstEnd->label }} still has it, until {{ $firstEnd->due_at->format('j M Y H:i') }} EAT.@endif</p></div>
                </div>
            @elseif($live)
                <div class="{{ $band }} border-violet-200 bg-violet-50">
                    <div><p class="{{ $bandKey }} text-violet-700">With reviewers</p>
                        <p class="mt-0.5 text-[13.5px] text-gray-700">
                            @if($firstEnd)
                                @php $together = $waitingOn->count() === 2 && $waitingOn->pluck('due_at')->map->format('YmdHi')->unique()->count() === 1; @endphp
                                {{ $together ? 'Both reviewers’ time ends' : ($waitingOn->count() === 2 ? 'Time ends first for Reviewer ' . $firstEnd->label . ',' : 'Reviewer ' . $firstEnd->label . '’s time ends') }} at {{ $firstEnd->due_at->format('j M Y H:i') }} EAT. If they have not submitted, the note comes back here for someone else.
                            @endif
                            @if($empty->isNotEmpty()) Reviewer {{ $empty->join(' and ') }}’s place is empty: pick someone on the right.@endif
                        </p></div>
                    @if($firstEnd)
                        <x-countdown :to="$firstEnd->due_at" hours :tones="['text-violet-700', 'text-warn-ink', 'text-danger-ink']" class="text-[44px] font-semibold leading-none tracking-tight" />
                    @endif
                </div>
            @elseif(in_array($s, [S::CONCEPT_REVISION], true) && $round?->decision === 'revise')
                <div class="{{ $band }} border-warn-line bg-warn-soft">
                    <div><p class="{{ $bandKey }} text-warn-ink">Sent back for revision by GMU</p>
                        <p class="mt-0.5 text-[13.5px] text-gray-700">{{ $round->decided_at?->format('j M Y H:i') }} EAT. {{ $pi->name }} has the reviewers’ comments, by letter. When they send the revision, it goes to the same two reviewers with a fresh {{ W::REVIEW_HOURS }} hours each. Nothing for GMU to do until then.</p></div>
                    <span class="text-[22px] font-semibold text-warn-ink">With the applicant</span>
                </div>
            @endif
        @endif

        {{-- The reviewers, round by round, newest first. --}}
        @foreach($rounds as $r)
            @php $people = $inRound($r); $gone = $application->stageAssignments('concept')->filter(fn ($a) => $a->removed_at && $r->isOpen() && $a->updated_at >= $r->created_at); @endphp
            <section class="flex flex-col gap-3">
                <div class="flex flex-wrap items-baseline justify-between gap-2">
                    <h2 class="text-[15px] font-semibold">Round {{ $r->number }}</h2>
                    <span class="text-[13px] text-muted-foreground">
                        @if($r->isOpen()) {{ $r->reviews->filter->isSubmitted()->count() }} of 2 reviews in
                        @else Decided by GMU {{ $r->decided_at?->format('j M Y') }}: {{ ['revise' => 'Revision requested', 'advance' => 'Shortlisted', 'decline' => 'Not shortlisted'][$r->decision] ?? '' }} @endif
                    </span>
                </div>
                <div class="grid gap-3.5 md:grid-cols-2">
                    @foreach($people as $a)
                        @php $review = $a->submittedIn($r); $working = $r->isOpen() && ! $review && $a->isActive(); @endphp
                        <article class="flex flex-col gap-3 rounded-[14px] border border-border bg-card p-[18px]">
                            <div class="flex items-start justify-between gap-3">
                                <div class="flex items-center gap-2.5">
                                    <span class="grid size-8 place-items-center rounded-full font-mono text-[13px] font-semibold {{ $avatar[$a->label] ?? 'bg-gray-100 text-gray-700' }}">{{ $a->label }}</span>
                                    <span class="leading-tight"><span class="block text-sm font-semibold">Reviewer {{ $a->label }}</span><span class="block text-xs text-muted-foreground">{{ $a->reviewer->name }} · seen by GMU only</span></span>
                                </div>
                                @if($working && $a->opened_at)
                                    <span class="inline-flex h-[22px] items-center whitespace-nowrap rounded-md bg-violet-50 px-2 text-xs font-medium text-violet-700">Reading</span>
                                @elseif($working)
                                    <span class="inline-flex h-[22px] items-center whitespace-nowrap rounded-md bg-gray-100 px-2 text-xs font-medium text-gray-700">Not opened yet</span>
                                @endif
                            </div>
                            @if($working && $a->due_at)
                                <div>
                                    <x-countdown :to="$a->due_at" hours :tones="['text-violet-700', 'text-warn-ink', 'text-danger-ink']" class="text-[26px] font-semibold" />
                                    <p class="text-[12.5px] text-muted-foreground">Sent {{ $a->sent_at?->format('j M H:i') }}{{ $a->opened_at ? ' · opened ' . $a->opened_at->format('j M H:i') : '' }} · time ends {{ $a->due_at->format('j M H:i') }} EAT</p>
                                </div>
                            @endif
                            @if($review)
                                @if($criteria && $review->total !== null)
                                    <div>
                                        <p class="font-mono text-[22px] tabular-nums">{{ S::trimNumber($review->total) }}<span class="text-[13px] text-muted-foreground"> / {{ $outOf }}</span></p>
                                        <p class="mt-0.5 text-xs leading-normal text-muted-foreground">@foreach($criteria as $key => [$name, , $max]){{ \Illuminate\Support\Str::before($name, ' and') }} {{ $review->score($key) ?? '—' }}/{{ S::trimNumber($max) }}@if(! $loop->last) · @endif @endforeach</p>
                                        @if($review->question_scores)
                                            {{-- What each answer earned, for GMU to compare the two reviewers --}}
                                            <details class="group mt-2.5">
                                                <summary class="inline-flex cursor-pointer list-none items-center gap-1 text-[12.5px] font-medium text-muted-foreground hover:text-foreground [&::-webkit-details-marker]:hidden"><x-icon name="chevron-right" class="size-3.5 transition-transform group-open:rotate-90" />Marks for each answer</summary>
                                                <ul class="mt-2 flex flex-col divide-y divide-gray-100 rounded-[10px] border border-border">
                                                    @foreach($questions as $key => $q)
                                                        <li class="flex items-start gap-2.5 px-3 py-2 text-[12.5px] leading-snug">
                                                            <span class="w-7 shrink-0 font-mono font-medium text-muted-foreground">{{ $codes[$q['section']][0] }}</span>
                                                            <span class="min-w-0 flex-1 text-gray-700">{{ $q['question'] }}</span>
                                                            <span class="shrink-0 font-mono"><b class="font-semibold">{{ $review->mark($key) === null ? '–' : S::trimNumber($review->mark($key)) }}</b><span class="text-muted-foreground"> / {{ S::trimNumber($q['max']) }}</span></span>
                                                        </li>
                                                    @endforeach
                                                </ul>
                                            </details>
                                        @endif
                                    </div>
                                @endif
                                <p class="whitespace-pre-line text-pretty text-[13.5px] leading-relaxed text-gray-800">{{ $review->comments }}</p>
                                @if($review->confidential_note)
                                    <div class="flex gap-2.5 rounded-[10px] bg-gray-100 px-3 py-2.5 text-[13px] leading-normal text-gray-700"><x-icon name="lock" class="mt-0.5 size-3.5 shrink-0" /><span><b class="font-semibold text-foreground">Confidential to GMU.</b> {{ $review->confidential_note }}</span></div>
                                @endif
                                <p class="text-xs text-muted-foreground">Submitted {{ $review->submitted_at->format('j M Y H:i') }}</p>
                            @endif
                        </article>
                    @endforeach
                </div>
                @foreach($gone as $a)
                    <p class="text-[12.5px] text-muted-foreground"><x-icon name="x" class="mr-1 inline size-3.5 align-[-2px]" />{{ $a->reviewer->name }} {{ match (true) { $a->declined_at !== null => 'said they cannot review it' . ($a->decline_note ? ': “' . $a->decline_note . '”' : ''), $a->released_at !== null => 'did not submit in ' . W::REVIEW_HOURS . ' hours', default => 'was withdrawn by GMU' } }} · {{ ($a->declined_at ?? $a->removed_at)->format('j M H:i') }}</p>
                @endforeach
                @if($r->decision_note)
                    <div class="overflow-hidden rounded-[14px] border border-border"><header class="border-b border-border bg-muted px-4 py-2.5 text-[13.5px] font-semibold">GMU’s note to the applicant</header><p class="whitespace-pre-line bg-card px-4 py-3.5 text-[13.5px] leading-relaxed">{{ $r->decision_note }}</p></div>
                @endif
                @if($r->response)
                    <div class="overflow-hidden rounded-[14px] border border-border"><header class="border-b border-border bg-muted px-4 py-2.5 text-[13.5px] font-semibold">Applicant’s response <span class="font-normal text-muted-foreground">· {{ $r->responded_at?->format('j M Y') }}</span></header><p class="whitespace-pre-line bg-card px-4 py-3.5 text-[13.5px] leading-relaxed">{{ $r->response }}</p></div>
                @endif
            </section>
        @endforeach

        @if($rounds->isNotEmpty())
            <p class="flex items-center gap-2 rounded-[10px] bg-muted px-3 py-2 text-[12.5px] text-gray-700"><x-icon name="shield-check" class="size-3.5 shrink-0" />Double-blind: the reviewers read the study without the applicant, centre, mentor or team. The applicant sees them as Reviewer A and Reviewer B.</p>
        @endif

        {{-- The thing being reviewed. --}}
        @include('seed.submission.note')
    </div>

    @if($isCurrent || $form->gmuCriterion())
        <div class="{{ $sidebar }}">
            @if($form->gmuCriterion())@include('seed.submission.mentorship')@endif

            @if($isCurrent)
            {{-- Reviewers: pick both together, or the one place left empty. --}}
            <x-card title="Reviewers" :description="$canPick ? ($empty->count() === 2 ? 'Pick Reviewer A and B, then send' : 'Pick Reviewer ' . $empty->first() . ', then send') : ($live ? ($reviewsIn ? '2 of 2 in' : $round->reviews->filter->isSubmitted()->count() . ' of 2 in') : null)" icon="users" icon-tone="violet" flush>
                @error('reviewers')<x-alert tone="danger" class="m-4 mb-0">{{ $message }}</x-alert>@enderror
                @foreach(W::SLOTS as $label)
                    @error('reviewers.' . $label)<x-alert tone="danger" class="m-4 mb-0">{{ $message }}</x-alert>@enderror
                @endforeach

                @if($panel->isNotEmpty())
                    <ul class="flex flex-col px-4 py-2">
                        @foreach($panel as $label => $a)
                            @php $review = $live ? $a->submittedIn($round) : null; @endphp
                            <li class="flex items-center gap-3 border-b border-gray-100 py-2.5 last:border-0">
                                <span class="grid size-[30px] shrink-0 place-items-center rounded-full font-mono text-[12.5px] font-semibold {{ $avatar[$label] ?? 'bg-gray-100 text-gray-700' }}">{{ $label }}</span>
                                <span class="min-w-0 flex-1 leading-tight">
                                    <span class="block truncate text-[13.5px] font-medium">{{ $a->reviewer->name }}</span>
                                    <span class="block text-xs text-muted-foreground">
                                        @if($review) Submitted {{ $review->submitted_at->format('j M H:i') }}
                                        @elseif(! $live) On the panel
                                        @else {{ $a->opened_at ? 'Opened' : 'Not opened yet' }}@if($a->due_at) · <x-countdown :to="$a->due_at" hours :tones="['text-muted-foreground', 'text-warn-ink', 'font-medium text-danger-ink']" />@endif
                                        @endif
                                    </span>
                                    @if($live && ! $review && ! $a->reviewer->reviewer_agreed_at)<span class="mt-0.5 block text-xs text-warn-ink">Has not agreed the reviewer declaration yet</span>@endif
                                    @if($flag = $flags[$label] ?? null)<span class="mt-0.5 block text-xs {{ $flag['tone'] === 'danger' ? 'text-danger-ink' : 'text-warn-ink' }}">{{ $flag['text'] }}</span>@endif
                                </span>
                                @if($live && ! $review)
                                    <form method="POST" action="{{ route('seed.submissions.unassign', [$application, $a]) }}" onsubmit="return confirm(@js('Withdraw ' . $a->reviewer->name . ' as Reviewer ' . $label . '? They are told, and you then pick someone else with a fresh ' . W::REVIEW_HOURS . ' hours.'))">
                                        @csrf @method('DELETE')
                                        <x-button type="submit" size="sm">Withdraw</x-button>
                                    </form>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif

                @if($canPick)
                    <form method="POST" action="{{ route('seed.submissions.send-to-reviewers', $application) }}" class="flex flex-col gap-3 border-t border-border px-4 py-3.5 first:border-t-0"
                          x-data="{
                              empty: @js($empty),
                              pick: @js($empty->mapWithKeys(fn ($l) => [$l => old('reviewers.' . $l) ? (int) old('reviewers.' . $l) : null])),
                              pool: @js($pool),
                              q: '',
                              person(id) { return this.pool.find(p => p.id === id) },
                              next() { return this.empty.find(l => ! this.pick[l]) },
                              taken(id) { return Object.values(this.pick).includes(id) },
                              shown(p) { const t = this.q.trim().toLowerCase(); return ! t || (p.name + ' ' + p.about).toLowerCase().includes(t) },
                              get ready() { return this.empty.every(l => this.pick[l]) },
                          }">
                        @csrf
                        <div class="flex flex-col gap-2">
                            @foreach($empty as $label)
                                <button type="button" class="flex min-h-[46px] items-center gap-2.5 rounded-[10px] border-[1.5px] px-3 py-2 text-left text-[13px]"
                                        :class="pick['{{ $label }}'] ? 'border-foreground bg-gray-50' : 'border-dashed border-gray-300 text-muted-foreground'"
                                        x-on:click="pick['{{ $label }}'] = null" :aria-label="pick['{{ $label }}'] ? 'Clear Reviewer {{ $label }}' : 'Reviewer {{ $label }} is empty'">
                                    <span class="grid size-7 shrink-0 place-items-center rounded-full font-mono text-xs font-semibold {{ $avatar[$label] ?? 'bg-gray-100 text-gray-700' }}">{{ $label }}</span>
                                    <span class="min-w-0 flex-1">
                                        <span x-show="! pick['{{ $label }}']">Pick Reviewer {{ $label }} from the list</span>
                                        <span x-show="pick['{{ $label }}']" x-cloak><b class="font-semibold text-foreground" x-text="person(pick['{{ $label }}'])?.name"></b>
                                            <span class="block text-xs" x-show="person(pick['{{ $label }}'])?.flag" :class="person(pick['{{ $label }}'])?.flag?.tone === 'danger' ? 'text-danger-ink' : 'text-warn-ink'" x-text="person(pick['{{ $label }}'])?.flag?.text"></span></span>
                                    </span>
                                    <x-icon name="x" class="size-3.5 text-subtle" x-show="pick['{{ $label }}']" x-cloak />
                                </button>
                                <input type="hidden" name="reviewers[{{ $label }}]" :value="pick['{{ $label }}'] ?? ''">
                            @endforeach
                        </div>

                        @if($pool->isEmpty())
                            <x-empty icon="users" title="Nobody to pick yet" compact>Only people with the Reviewer role appear here. Give it on <a href="{{ route('admin.users.index') }}" class="font-medium text-primary hover:underline">People and roles</a>.</x-empty>
                        @else
                            <label class="relative block">
                                <span class="sr-only">Search reviewers</span>
                                <x-icon name="search" class="pointer-events-none absolute left-2.5 top-1/2 size-3.5 -translate-y-1/2 text-subtle" />
                                <input type="search" x-model="q" class="input h-8 pl-8 text-[13px]" placeholder="Search by name, centre or section">
                            </label>
                            <ul class="-mx-1 flex max-h-[340px] flex-col overflow-y-auto overscroll-contain px-1">
                                <template x-for="p in pool" :key="p.id">
                                    <li x-show="shown(p)" class="flex items-center gap-3 border-b border-gray-100 py-2.5 last:border-0" :class="p.flag && ('-mx-1 rounded-lg border-transparent px-2 ' + (p.flag.tone === 'danger' ? 'bg-danger-soft' : 'bg-warn-soft'))">
                                        <span class="min-w-0 flex-1 leading-tight">
                                            <span class="block text-[13.5px] font-medium" x-text="p.name"></span>
                                            <span class="block text-xs text-muted-foreground" x-text="(p.about ? p.about + ' · ' : '') + (p.open === 1 ? '1 open review' : p.open + ' open reviews')"></span>
                                            <span class="mt-0.5 block text-xs text-gray-700" x-show="p.ranOut">Ran out of time on this note before</span>
                                            <span class="mt-0.5 block text-xs" x-show="p.flag" :class="p.flag?.tone === 'danger' ? 'text-danger-ink' : 'text-warn-ink'" x-text="p.flag?.text"></span>
                                        </span>
                                        <x-button size="sm" x-on:click="pick[next()] = p.id" x-bind:disabled="taken(p.id) || ! next()"><span x-text="taken(p.id) ? 'Picked' : (next() ? 'Pick as ' + next() : 'Picked both')"></span></x-button>
                                    </li>
                                </template>
                                <li x-show="! pool.some(p => shown(p))" class="py-3 text-center text-[13px] text-muted-foreground">No reviewer matches “<span x-text="q"></span>”.</li>
                            </ul>
                        @endif

                        <x-button type="submit" variant="primary" size="lg" icon="send" class="w-full" x-bind:disabled="! ready">{{ $empty->count() === 2 ? 'Send to Reviewer A and B' : 'Send to Reviewer ' . $empty->first() }}</x-button>
                        <p class="text-xs leading-normal text-muted-foreground">Only people with the Reviewer role are listed. The applicant, anyone else applying in this call, the DRCP and the DG never appear. Anyone who looks like this note’s mentor or a co-investigator is flagged: check before you send. Sending tells {{ $empty->count() === 2 ? 'both reviewers' : 'the reviewer' }} by email and in the portal, and starts their {{ W::REVIEW_HOURS }} hours. A note not submitted by then comes back to you.</p>
                    </form>
                @endif
            </x-card>

            {{-- The decision: locked until both reviews are in. --}}
            @if($live && $reviewsIn)
                <x-card title="Your decision" description="Both reviews are in. Each outcome says what happens before you press it" icon="check" icon-tone="ink" flush>
                    <form method="POST" action="{{ route('seed.submissions.decide', $application) }}" x-data="{ closing: false }">
                        @csrf
                        @error('decision')<x-alert tone="danger" class="m-4 mb-0">{{ $message }}</x-alert>@enderror
                        @if($score['reviewers'] !== null)
                            <div class="flex flex-col gap-1 border-b border-gray-100 px-4 py-3.5 text-[13px]">
                                <div class="flex justify-between gap-3"><span>Reviewers’ mean</span><b class="font-mono font-semibold">{{ S::trimNumber($score['reviewers']) }} / {{ $outOf }}</b></div>
                                @if($gmuMark = $form->gmuCriterion())
                                    <div class="flex justify-between gap-3"><span>Mentorship, by GMU</span>@if($score['development'] !== null)<b class="font-mono font-semibold">{{ S::trimNumber($score['development']) }} / {{ S::trimNumber($gmuMark[2]) }}</b>@else<span class="font-medium text-warn-ink">Not marked yet</span>@endif</div>
                                    @if($score['total'] !== null)<div class="flex justify-between gap-3"><span>Total</span><b class="font-mono font-semibold">{{ S::trimNumber($score['total']) }} / {{ S::trimNumber($form->conceptMax()) }}</b></div>@endif
                                @endif
                                @if($standing)<div class="flex justify-between gap-3"><span>Rank so far</span><b class="font-semibold">{{ $standing['rank'] }} of {{ $standing['of'] }}</b></div>
                                @elseif($score['total'] === null && $gmuMark)<p class="text-muted-foreground">It is ranked once mentorship is marked. You can still decide without it.</p>@endif
                                <a href="{{ route('seed.ranking', ['call' => $call->id, 'stage' => 'concept']) }}" class="self-start font-medium text-primary hover:underline">See the ranking</a>
                            </div>
                        @endif
                        <label class="flex flex-col gap-1 border-b border-gray-100 px-4 py-3.5">
                            <span class="text-[12.5px] text-muted-foreground">Note to {{ $pi->name }} <span class="text-subtle">(optional; they also get both reviewers’ comments, by letter)</span></span>
                            <textarea name="decision_note" rows="3" class="textarea text-[13px]">{{ old('decision_note') }}</textarea>
                        </label>

                        <div class="flex items-start gap-3 border-b border-gray-100 px-4 py-3.5">
                            <span class="grid size-8 shrink-0 place-items-center rounded-lg bg-pass text-white" aria-hidden="true"><x-icon name="check" class="size-4" /></span>
                            <div class="flex min-w-0 flex-1 flex-col gap-1">
                                <div class="flex min-h-8 flex-wrap items-center justify-between gap-2"><b class="text-[13.5px] font-semibold">Shortlist</b>
                                    <x-button type="submit" name="decision" value="advance" variant="pass" icon="check">Shortlist</x-button></div>
                                <span class="text-[12.5px] text-muted-foreground">{{ $pi->name }} is invited to write the full proposal{{ $call->proposal_deadline ? ', due ' . $call->proposal_deadline->format('j M Y') : '' }}. Both reviewers’ comments go to them as points to address.</span>
                            </div>
                        </div>
                        <div class="flex items-start gap-3 border-b border-gray-100 px-4 py-3.5">
                            <span class="grid size-8 shrink-0 place-items-center rounded-lg bg-amber-500 text-white" aria-hidden="true"><x-icon name="rotate-ccw" class="size-4" /></span>
                            <div class="flex min-w-0 flex-1 flex-col gap-1">
                                <div class="flex min-h-8 flex-wrap items-center justify-between gap-2"><b class="text-[13.5px] font-semibold">Send for revision</b>
                                    <x-button type="submit" name="decision" value="revise" variant="caution" icon="rotate-ccw">Send for revision</x-button></div>
                                <span class="text-[12.5px] text-muted-foreground">{{ $pi->name }} gets both comments by letter and revises. The revision goes to Reviewer A and B with a fresh {{ W::REVIEW_HOURS }} hours each.</span>
                            </div>
                        </div>
                        <div class="flex flex-col gap-3 px-4 py-3.5" :class="closing && 'bg-danger-soft/60'">
                            <div class="flex items-start gap-3">
                                <span class="grid size-8 shrink-0 place-items-center rounded-lg bg-danger text-white" aria-hidden="true"><x-icon name="x-circle" class="size-4" /></span>
                                <div class="flex min-w-0 flex-1 flex-col gap-1">
                                    <div class="flex min-h-8 flex-wrap items-center justify-between gap-2"><b class="text-[13.5px] font-semibold">Do not shortlist</b>
                                        <x-button variant="stop" icon="x-circle" x-show="! closing" x-on:click="closing = true">Do not shortlist</x-button></div>
                                    <span class="text-[12.5px] text-muted-foreground">The application closes. {{ $pi->name }} is told, with both comments by letter.</span>
                                </div>
                            </div>
                            <div class="flex flex-col gap-2.5 rounded-lg border border-danger-line bg-danger-soft p-3" x-show="closing" x-cloak>
                                <b class="text-[13.5px] font-semibold text-danger-ink">Close {{ $application->reference }}?</b>
                                <span class="text-[13px] text-gray-700">This can’t be undone.</span>
                                <div class="flex justify-end gap-2">
                                    <x-button variant="ghost" x-on:click="closing = false">Cancel</x-button>
                                    <x-button type="submit" name="decision" value="decline" variant="stop" icon="x-circle">Close, not shortlisted</x-button>
                                </div>
                            </div>
                        </div>
                    </form>
                </x-card>
            @elseif(in_array($s, [S::SCREENED, S::CONCEPT_REVIEW], true))
                <x-card title="Your decision" description="Locked" icon="lock" icon-tone="ink">
                    <p class="text-[13.5px] text-gray-700">
                        @if($s === S::SCREENED || $panel->isEmpty()) It opens when both reviews are in.
                        @else Waiting for {{ $waitingOn->map(fn ($a) => 'Reviewer ' . $a->label)->merge($empty->map(fn ($l) => 'a new Reviewer ' . $l))->join(', ', ' and ') }}.
                        @endif
                    </p>
                    <p class="mt-2 text-xs text-muted-foreground">You then shortlist it, send it for revision or close it, with its score and rank in view.</p>
                </x-card>
            @endif
            @endif
        </div>
    @endif
</div>
