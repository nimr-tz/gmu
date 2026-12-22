{{-- Every step, in the order it happened. Expects $application. --}}
@php
    use App\Support\SeedGrant as S;
    use App\Models\Seed\SeedReview;
    use App\Services\SeedGrant\Workflow as W;
@endphp
@php $event = fn ($title, $when, $sub = null) => compact('title', 'when', 'sub'); @endphp
                @php
                    $events = collect();
                    // Every submission and every screening, kept even when GMU returned the note more than once.
                    $sent = fn ($at) => $at?->format('Y-m-d H:i:s');
                    foreach ($application->screenings as $i => $sc) {
                        if ($sc->submitted_at) $events->push($event($i === 0 ? 'Concept note submitted' : 'Corrected concept note resubmitted', $sc->submitted_at));
                        $unticked = $sc->unticked();
                        $events->push($event('Screened: ' . \App\Models\Seed\SeedScreening::RESULTS[$sc->result], $sc->created_at,
                            trim(collect([$sc->screener?->name, $unticked ? 'not ticked: ' . implode(', ', $unticked) : null])->filter()->implode(' · ') . ($sc->note ? ' — ' . $sc->note : ''))));
                    }
                    if ($application->concept_submitted_at && ! $application->screenings->contains(fn ($sc) => $sent($sc->submitted_at) === $sent($application->concept_submitted_at))) {
                        $events->push($event($application->screenings->isEmpty() ? 'Concept note submitted' : 'Corrected concept note resubmitted', $application->concept_submitted_at));
                    }
                    // GMU's decision on the concept note, made before the results went out.
                    if ($application->shortlist_at) {
                        $events->push($event($application->shortlist_choice === 'advance' ? 'GMU chose to shortlist it' : 'GMU chose not to shortlist it', $application->shortlist_at, $application->shortlister?->name));
                    }
                    foreach ($application->rounds as $r) {
                        $events->push($event(($r->stage === 'proposal' ? 'Full proposal' : 'Concept note') . ' round ' . $r->number . ' opened', $r->created_at, 'Reviews due ' . $r->due_at?->format('j M Y')));
                        if ($r->decided_at) $events->push($event($r->stage === 'concept' && $r->decision !== 'revise' && $application->shortlist_at ? 'Result released: ' . ($r->decision === 'advance' ? 'shortlisted' : 'not shortlisted') : 'Round ' . $r->number . ': ' . \App\Models\Seed\SeedReviewRound::DECISIONS[$r->decision], $r->decided_at, trim(($r->decider?->name ?? '') . ($r->decision_note ? ' — ' . $r->decision_note : ''))));
                        if ($r->responded_at) $events->push($event('Applicant responded', $r->responded_at, \Illuminate\Support\Str::limit($r->response, 160)));
                    }
                    if ($application->proposal_submitted_at) $events->push($event('Full proposal submitted', $application->proposal_submitted_at));
                    if ($application->development_marked_at) {
                        $events->push($event('Mentorship marked ' . S::trimNumber($application->development_mark) . ' out of ' . S::trimNumber($application->call->form()->gmuCriterion()[2] ?? 10), $application->development_marked_at,
                            trim(($application->developmentMarker?->name ?? '') . ($application->development_note ? ' — ' . $application->development_note : ''))));
                    }
                    foreach ($application->approvals->sortBy('id') as $ap) {
                        $events->push($event(\App\Models\Seed\SeedApproval::LEVELS[$ap->level] . ': ' . \App\Models\Seed\SeedApproval::DECISIONS[$ap->decision], $ap->created_at, trim(($ap->decider?->name ?? '') . ($ap->note ? ' — ' . $ap->note : ''))));
                    }
                    foreach ([['agreement_issued_at', 'Agreement issued'], ['agreement_accepted_at', 'Agreement accepted by the PI'], ['signed_agreement_uploaded_at', 'Signed agreement uploaded']] as [$f, $label]) {
                        if ($application->$f) $events->push($event($label, $application->$f));
                    }
                    $events = $events->sortBy(fn ($e) => $e['when'])->values();
                @endphp
                <section class="overflow-hidden rounded-[14px] border border-border">
                    <header class="border-b border-border bg-muted px-[18px] py-3"><h2 class="text-sm font-semibold">History</h2><p class="text-[13px] text-muted-foreground">Every step, in the order it happened</p></header>
                    <ol class="bg-card px-5 py-[18px]">
                        @forelse($events as $e)
                            @php $last = $loop->last; @endphp
                            <li class="flex gap-3.5">
                                <span class="flex flex-col items-center"><span class="mt-1 size-3 rounded-full {{ $last ? 'bg-office ring-[3px] ring-gray-200' : 'bg-gray-300 ring-[3px] ring-white' }}"></span><span class="my-1.5 w-px flex-1 {{ $last ? 'bg-transparent' : 'bg-border' }}"></span></span>
                                <div class="min-w-0 flex-1 pb-[18px]">
                                    <div class="flex flex-wrap justify-between gap-x-4 gap-y-1"><p class="text-sm font-medium">{{ $e['title'] }}</p><time class="whitespace-nowrap text-[12.5px] text-muted-foreground">{{ $e['when']->format('j M Y H:i') }}</time></div>
                                    @if($e['sub'])<p class="mt-0.5 text-[13px] text-muted-foreground">{{ $e['sub'] }}</p>@endif
                                </div>
                            </li>
                        @empty
                            <li class="text-sm text-muted-foreground">Nothing has happened yet.</li>
                        @endforelse
                    </ol>
                </section>

