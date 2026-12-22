{{--
    Concept review or scored review ($viewStage): the rounds on the left; on the right,
    when this is the current step, what GMU does: reviewers, sending, the decision.
--}}
@php
    use App\Support\SeedGrant as S;
    use App\Models\Seed\SeedReview;
    use App\Services\SeedGrant\Workflow as W;
@endphp
<div class="flex flex-wrap items-start gap-5">
    <div class="flex min-w-0 flex-[1_1_600px] flex-col gap-[18px]">
                @forelse($application->rounds->where('stage', $viewStage)->sortByDesc('number') as $round)
                    @php
                        $roundAssignments = $application->stageAssignments($round->stage)->filter(fn ($a) => $a->removed_at === null || $round->reviews->contains('seed_reviewer_assignment_id', $a->id));
                        $inCount = $round->reviews->filter->isSubmitted()->count();
                    @endphp
                    <section class="flex flex-col gap-3">
                        <div class="flex flex-wrap items-baseline justify-between gap-2">
                            <h2 class="text-[15px] font-semibold">{{ $round->stage === 'proposal' ? 'Full proposal' : 'Concept note' }} · round {{ $round->number }}</h2>
                            <span class="text-[13px] {{ $round->isOpen() ? 'text-review-ink' : 'text-muted-foreground' }}">
                                @if($round->isOpen()) Reviews due {{ $round->due_at?->format('j M Y') }} · {{ $inCount }} of {{ $roundAssignments->count() }} in
                                @else Decided {{ $round->decided_at?->format('j M Y') }}: {{ \App\Models\Seed\SeedReviewRound::DECISIONS[$round->decision] }} @endif
                            </span>
                        </div>
                        <div class="grid gap-3.5 md:grid-cols-2">
                            @foreach($roundAssignments as $a)
                                @php $review = $round->reviews->firstWhere('seed_reviewer_assignment_id', $a->id); @endphp
                                <article class="flex flex-col gap-3 rounded-[14px] border border-border bg-card p-[18px]">
                                    <div class="flex items-start justify-between gap-3">
                                        <div class="flex items-center gap-2.5">
                                            <span class="grid size-8 place-items-center rounded-full font-mono text-[13px] font-semibold {{ $avatar[$a->label] ?? 'bg-gray-100 text-gray-700' }}">{{ $a->label }}</span>
                                            <span class="leading-tight"><span class="block text-sm font-semibold">Reviewer {{ $a->label }}</span><span class="block text-xs text-muted-foreground">{{ $a->reviewer->name }} · seen by GMU only</span></span>
                                        </div>
                                        @if($review?->isSubmitted())
                                            <span class="inline-flex h-[22px] items-center whitespace-nowrap rounded-md px-2 text-xs font-medium {{ $recBadge[$review->recommendation] ?? 'bg-gray-100 text-gray-700' }}">{{ SeedReview::RECOMMENDATIONS[$review->recommendation] }}</span>
                                        @elseif($a->coi_status === 'conflict')
                                            <span class="inline-flex h-[22px] items-center whitespace-nowrap rounded-md bg-danger-soft px-2 text-xs font-medium text-danger-ink">Conflict declared</span>
                                        @elseif($a->coi_status === 'pending')
                                            <span class="inline-flex h-[22px] items-center whitespace-nowrap rounded-md bg-warn-soft px-2 text-xs font-medium text-warn-ink">Declaration pending</span>
                                        @else
                                            <span class="inline-flex h-[22px] items-center whitespace-nowrap rounded-md px-2 text-xs font-medium {{ $round->isOverdue() ? 'bg-danger-soft text-danger-ink' : 'bg-gray-100 text-gray-700' }}">{{ $round->isOverdue() ? 'Overdue' : 'Not submitted' }}</span>
                                        @endif
                                    </div>
                                    @if($review?->isSubmitted())
                                        @if($round->stage === 'proposal' && $review->scores)
                                            <div>
                                                <p class="font-mono text-[22px] tabular-nums">{{ $review->total }}<span class="text-[13px] text-muted-foreground"> / {{ S::trimNumber($maxTotal) }}</span></p>
                                                <p class="mt-0.5 text-xs leading-normal text-muted-foreground">@foreach($form->criteria() as $key => [$name, , $max]){{ \Illuminate\Support\Str::before($name, ' and') }} {{ $review->score($key) }}/{{ S::trimNumber($max) }}@if(! $loop->last) · @endif @endforeach</p>
                                            </div>
                                        @endif
                                        <p class="text-pretty text-[13.5px] leading-relaxed text-gray-800">{{ $review->comments }}</p>
                                        @if($review->confidential_note)
                                            <div class="flex gap-2.5 rounded-[10px] bg-gray-100 px-3 py-2.5 text-[13px] leading-normal text-gray-700"><x-icon name="lock" class="mt-0.5 size-3.5 shrink-0" /><span><b class="font-semibold text-foreground">Confidential to GMU.</b> {{ $review->confidential_note }}</span></div>
                                        @endif
                                    @elseif($a->coi_status === 'conflict')
                                        @if($a->coi_note)<p class="text-[13px] text-muted-foreground">{{ $a->coi_note }}</p>@endif
                                    @elseif($a->coi_status === 'none' && $round->isOpen())
                                        <p class="text-[13px] text-muted-foreground">Declared no conflict. Review due {{ $round->due_at?->format('j M Y') }}.</p>
                                    @endif
                                </article>
                            @endforeach
                        </div>
                        @if($round->responded_at && $round->response)
                            <div class="overflow-hidden rounded-[14px] border border-border"><header class="border-b border-border bg-muted px-4 py-2.5 text-[13.5px] font-semibold">Applicant’s response <span class="font-normal text-muted-foreground">· {{ $round->responded_at?->format('j M Y') }}</span></header><p class="whitespace-pre-line bg-card px-4 py-3.5 text-[13.5px] leading-relaxed">{{ $round->response }}</p></div>
                        @endif
                    </section>
                @empty
                    <div class="rounded-[14px] border border-dashed border-gray-300 px-5 py-10 text-center">
                        <p class="text-[14.5px] font-semibold">No review rounds yet</p>
                        <p class="mt-1 text-[13px] text-muted-foreground">{{ $viewStage === $stage && $isCurrent ? 'Assign at least ' . W::MIN_REVIEWERS . ' reviewers on the right, then send it out.' : 'No round was opened at this step.' }}</p>
                    </div>
                @endforelse
    </div>
    @if($isCurrent)
        <aside class="flex min-w-[300px] flex-[0_1_380px] flex-col gap-4 xl:sticky xl:top-20">
            @if($canAssign)
                <section class="overflow-hidden rounded-[14px] border border-border bg-card">
                    <header class="flex items-center justify-between gap-2 border-b border-border bg-muted px-4 py-3"><h3 class="text-sm font-semibold">Reviewers · {{ $stageShort }}</h3><span class="text-[12.5px] {{ $active < W::MIN_REVIEWERS ? 'text-warn-ink' : 'text-muted-foreground' }}">{{ $active }} of {{ W::MIN_REVIEWERS }} needed</span></header>
                    <ul class="flex flex-col px-4 py-2">
                        @forelse($application->stageAssignments($stage) as $a)
                            <li class="flex items-center gap-3 border-b border-gray-100 py-[9px] last:border-0">
                                <span class="grid size-[30px] shrink-0 place-items-center rounded-full font-mono text-[12.5px] font-semibold {{ $a->isActive() ? ($avatar[$a->label] ?? 'bg-gray-100 text-gray-700') : 'bg-danger-soft text-danger-ink' }}">{{ $a->label }}</span>
                                <span class="min-w-0 flex-1 leading-tight">
                                    <span class="block truncate text-[13.5px] font-medium {{ $a->removed_at ? 'line-through opacity-70' : '' }}">{{ $a->reviewer->name }}</span>
                                    <span class="block text-xs {{ $a->removed_at || $a->coi_status === 'conflict' ? 'text-danger-ink' : ($a->coi_status === 'pending' ? 'text-amber-800' : 'text-muted-foreground') }}">
                                        @if($a->removed_at) Removed
                                        @elseif($a->coi_status === 'pending') Declaration pending
                                        @elseif($a->coi_status === 'none') No conflict · {{ $a->coi_declared_at?->format('j M Y') }}
                                        @else Conflict declared @endif
                                    </span>
                                    @if($a->isActive())
                                        @if($flag = $flags[$a->reviewer_id] ?? null)<span class="mt-0.5 block text-xs {{ $flag['tone'] === 'danger' ? 'text-danger-ink' : 'text-warn-ink' }}">{{ $flag['text'] }}</span>@endif
                                    @endif
                                </span>
                                @if($a->removed_at === null)
                                    <form method="POST" action="{{ route('seed.submissions.unassign', [$application, $a]) }}" onsubmit="return confirm('Remove {{ addslashes($a->reviewer->name) }} from this review?')">
                                        @csrf @method('DELETE')
                                        <button type="submit" aria-label="Remove {{ $a->reviewer->name }}" class="grid size-7 place-items-center rounded-md text-subtle hover:bg-gray-100 hover:text-foreground"><x-icon name="x" class="size-3.5" /></button>
                                    </form>
                                @endif
                            </li>
                        @empty
                            <li class="py-2 text-[13px] text-muted-foreground">No reviewers yet.</li>
                        @endforelse
                    </ul>
                    <form method="POST" action="{{ route('seed.submissions.assign', $application) }}" class="flex flex-wrap gap-2 px-4 pb-3 pt-1"
                          x-data="{ who: '', flags: @js($flags->only($candidates->pluck('id'))->all() ?: (object) []) }">
                        @csrf
                        <label for="reviewer_id" class="sr-only">Add a reviewer</label>
                        <select id="reviewer_id" name="reviewer_id" class="select h-[34px] min-w-0 flex-1 text-[13px]" x-model="who" required>
                            <option value="">Add a reviewer…</option>
                            @foreach($candidates as $c)
                                <option value="{{ $c->id }}">{{ $c->name }}{{ $c->research_center ? ' · ' . $c->research_center : '' }}{{ isset($flags[$c->id]) ? ($flags[$c->id]['tone'] === 'danger' ? ' · flagged' : ' · shares a name') : '' }}</option>
                            @endforeach
                        </select>
                        <button type="submit" class="inline-flex h-[34px] items-center gap-1.5 rounded-lg border border-input bg-card px-3 text-[13px] font-medium hover:bg-gray-100"><x-icon name="plus" class="size-3.5" />Add</button>
                        <div class="w-full" aria-live="polite">
                            <p class="rounded-lg px-2.5 py-2 text-xs" x-show="flags[who]" x-cloak :class="flags[who]?.tone === 'danger' ? 'bg-danger-soft text-danger-ink' : 'bg-warn-soft text-warn-ink'" x-text="flags[who]?.text"></p>
                        </div>
                    </form>
                    <p class="px-4 pb-3.5 text-xs leading-normal text-muted-foreground">Reviewers are anonymous to the applicant and declare conflicts before they can see the application. Applicants in this call, the DRCP and the DG are not listed. Anyone who looks like this application’s mentor or a co-investigator is flagged: check before you add them.</p>
                </section>
            @endif

            @if(in_array($s, [S::SCREENED, S::PROPOSAL_SUBMITTED], true))
                @php $short = $active < W::MIN_REVIEWERS; @endphp
                <form method="POST" action="{{ route('seed.submissions.start-review', $application) }}" class="{{ $action }}">
                    @csrf
                    <header class="{{ $actionHead }}"><h2 class="text-[15px] font-semibold text-amber-900">Send to reviewers</h2><p class="text-[13px] text-amber-800">Needs at least {{ W::MIN_REVIEWERS }} reviewers. They are told by email and in the portal.</p></header>
                    <div class="flex flex-col gap-3 px-[18px] py-4">
                        <label class="flex flex-col gap-1.5"><span class="text-[13px] font-medium">Reviews due</span><input type="date" name="due_at" class="input" value="{{ old('due_at', now()->addDays(W::REVIEW_DAYS)->toDateString()) }}"></label>
                        <button type="submit" class="{{ $ink }}" @disabled($short)>Open round {{ $roundNo }}</button>
                        @if($short)<p class="text-center text-[12.5px] text-muted-foreground">Add {{ W::MIN_REVIEWERS - $active }} more {{ str('reviewer')->plural(W::MIN_REVIEWERS - $active) }} first.</p>@endif
                    </div>
                </form>
            @endif

            @if($open)
                @php
                    $chainText = collect($form->approvalLevels())->map(fn ($l) => ['gmu' => 'GMU', 'drcp' => 'the DRCP', 'dg' => 'the Director General'][$l])->implode(', then ');
                    $afterText = [
                        'revise'  => 'The applicant gets your note and the reviewers’ comments by letter only, and responds by the date you set.',
                        'advance' => $stage === 'concept'
                            ? 'The applicant is invited to write the full proposal' . ($application->call->proposal_deadline ? ', due ' . $application->call->proposal_deadline->format('j M Y') : '') . '.'
                            : 'It goes to approval: ' . $chainText . '.',
                        'decline' => 'The application closes. The applicant is told, with the reviewers’ comments by letter only.',
                    ];
                @endphp
                <form method="POST" action="{{ route('seed.submissions.decide', $application) }}" class="{{ $action }}"
                      x-data="{ decision: @js(old('decision', 'revise')), note: @js(old('decision_note', '')), tried: false, after: @js($afterText) }"
                      @submit="tried = true; if (decision === 'revise' && ! note.trim()) $event.preventDefault()">
                    @csrf
                    <header class="{{ $actionHead }}"><h2 class="text-[15px] font-semibold text-amber-900">Your decision for round {{ $open->number }}</h2><p class="text-[13px] text-amber-800">{{ $roundDone ? 'All reviews are in.' : $open->reviews->filter->isSubmitted()->count() . ' of ' . $application->activeAssignments()->count() . ' reviews in.' }}</p></header>
                    <div class="flex flex-col gap-3.5 px-[18px] py-4">
                        @if($stage === 'proposal' && $means)
                            <div class="flex flex-col gap-1 rounded-[10px] px-3.5 py-3 text-[13px] {{ $meets ? 'bg-blue-50' : 'bg-danger-soft text-danger-ink' }}">
                                <div class="flex justify-between"><span>Mean score</span><b class="font-mono font-semibold">{{ $means['total'] }} / {{ S::trimNumber($maxTotal) }}</b></div>
                                @foreach($form->minimums() as $key => $min)
                                    <div class="flex justify-between {{ $meets ? 'text-gray-700' : '' }}"><span>{{ $form->criteria()[$key][0] }} (at least {{ S::trimNumber($min) }})</span><span class="font-mono">{{ $means[$key] ?? '—' }} / {{ S::trimNumber($form->criteria()[$key][2]) }}</span></div>
                                @endforeach
                                <p class="pt-1 font-semibold {{ $meets ? 'text-ok-ink' : '' }}">{{ $meets ? 'Meets the funding threshold.' : 'Below the funding threshold; it cannot be recommended.' }}</p>
                            </div>
                        @endif
                        <fieldset class="flex flex-col gap-2">
                            <legend class="sr-only">Decision</legend>
                            @foreach([
                                'revise'  => ['Ask the applicant to revise', 'Opens a new round with the same reviewers when they respond', false],
                                'advance' => [$stage === 'concept' ? 'Shortlist' : 'Recommend for funding', $stage === 'concept' ? 'Invite a full proposal' : 'Goes to approval', false],
                                'decline' => [$stage === 'concept' ? 'Do not shortlist' : 'Do not recommend', '', true],
                            ] as $value => [$label, $sub, $danger])
                                <label class="flex cursor-pointer items-start gap-3 rounded-[10px] border-[1.5px] px-[13px] py-[11px]"
                                       :class="decision === '{{ $value }}' ? '{{ $danger ? 'border-danger bg-danger-soft/40' : 'border-foreground bg-gray-50' }}' : 'border-input bg-card'">
                                    <input type="radio" name="decision" value="{{ $value }}" x-model="decision" class="radio mt-0.5 {{ $danger ? 'text-danger-ink' : 'text-foreground' }}">
                                    <span class="leading-snug"><span class="block text-sm font-semibold {{ $danger ? 'text-danger-ink' : '' }}">{{ $label }}</span>@if($sub)<span class="block text-[12.5px] text-muted-foreground">{{ $sub }}</span>@endif</span>
                                </label>
                            @endforeach
                        </fieldset>
                        <label class="flex flex-col gap-1.5">
                            <span class="text-[13px] font-medium">Note to the applicant <span class="font-normal text-muted-foreground" x-text="decision === 'revise' ? '(required)' : '(optional)'"></span></span>
                            <textarea name="decision_note" class="textarea" rows="4" x-model="note" :class="tried && decision === 'revise' && ! note.trim() && 'border-danger'"></textarea>
                            <span class="text-[12.5px] text-danger-ink" x-show="tried && decision === 'revise' && ! note.trim()" x-cloak>Write a note to the applicant.</span>
                            <span class="text-xs text-muted-foreground">Reviewer names stay hidden from the applicant.</span>
                        </label>
                        <label class="flex flex-col gap-1.5" x-show="decision === 'revise'">
                            <span class="text-[13px] font-medium">Response due</span>
                            <input type="date" name="response_due_at" class="input" value="{{ old('response_due_at', now()->addDays(W::RESPONSE_DAYS)->toDateString()) }}" :disabled="decision !== 'revise'">
                        </label>
                        <p class="rounded-[10px] bg-muted px-3.5 py-3 text-[13px] leading-normal text-gray-700"><b class="font-semibold text-foreground">What happens next:</b> <span x-text="after[decision]">{{ $afterText['revise'] }}</span></p>
                        <button type="submit" class="{{ $ink }}">Record decision</button>
                    </div>
                </form>
            @endif

            @php
                $info = match ($s) {
                    S::WITH_DRCP => ['With the DRCP', 'Waiting for their decision. The PI is not told until the Director General decides.', 'warn'],
                    S::WITH_DG => ['With the Director General', 'Waiting for the final decision.', 'warn'],
                    S::CONCEPT_REVISION, S::PROPOSAL_REVISION => ['With the applicant', 'Response due ' . $due($application->latestRound()?->response_due_at) . '. A new round opens with the same reviewers when they respond.', 'warn'],
                    S::INELIGIBLE => ['Not eligible', trim(($application->screening_note ?: 'Closed at screening.') . ' The applicant has been told why.'), 'danger'],
                    S::CONCEPT_DECLINED => ['Not shortlisted', 'Closed. The applicant has been told, with the reviewers’ comments by letter only.', 'danger'],
                    S::NOT_RECOMMENDED => ['Not recommended', 'Below the funding line. The applicant has been told, with the reviewers’ comments by letter only.', 'danger'],
                    S::SHORTLISTED => ['With the applicant', 'Invited to write the full proposal' . ($application->call->proposal_deadline ? ', due ' . $application->call->proposal_deadline->format('j M Y') : '') . '.', 'ok'],
                    S::DRAFT => ['Returned for correction', 'Back with the applicant to fix and resubmit.', 'neutral'],
                    default => null,
                };
                $infoTone = ['warn' => ['border-warn-line bg-warn-soft', 'text-warn-ink'], 'danger' => ['border-danger-line bg-danger-soft', 'text-danger-ink'], 'ok' => ['border-ok-line bg-ok-soft', 'text-ok-ink'], 'neutral' => ['border-border bg-muted', 'text-gray-700']];
            @endphp
            @if($info && ! $open)
                <div class="rounded-[14px] border px-[18px] py-4 {{ $infoTone[$info[2]][0] }}"><p class="text-sm font-semibold {{ $infoTone[$info[2]][1] }}">{{ $info[0] }}</p><p class="mt-1 text-[13.5px] leading-normal text-gray-700">{{ $info[1] }}</p></div>
            @endif
        </aside>
    @endif
</div>
