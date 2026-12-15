{{-- Who the application waits on, when it is not GMU. Expects $s, $application, $due. --}}
@php
    use App\Support\SeedGrant as S;
    use App\Models\Seed\SeedReview;
    use App\Services\SeedGrant\Workflow as W;
@endphp
            @php
                $info = match ($s) {
                    S::WITH_DRCP => ['With the DRCP', 'Waiting for their decision. The PI is not told until the Director General decides.', 'warn'],
                    S::WITH_DG => ['With the Director General', 'Waiting for the final decision.', 'warn'],
                    S::CONCEPT_REVISION, S::PROPOSAL_REVISION => ['With the applicant', 'Response due ' . $due($application->latestRound()?->response_due_at) . '. A new round opens with the same reviewers when they respond.', 'warn'],
                    S::INELIGIBLE => ['Not eligible', trim(($application->screening_note ?: 'Closed at screening.') . ' The applicant has been told why.'), 'danger'],
                    S::CONCEPT_DECLINED => ['Not shortlisted', 'Closed. The applicant has been told, with the reviewers’ comments by letter only.', 'danger'],
                    S::NOT_RECOMMENDED => ['Not recommended', 'Below the funding line. The applicant has been told, with the reviewers’ comments by letter only.', 'danger'],
                    S::SHORTLISTED => ['With the applicant', 'Invited to write the full proposal' . ($application->call->proposal_deadline ? ', due ' . $application->call->proposal_deadline->format('j M Y') : '') . '.', 'ok'],
                    S::DRAFT => ($returned = $application->screenings->last())
                        ? ['Returned for correction', 'GMU asked ' . $application->pi->name . ' on ' . $returned->created_at->format('j M Y') . ' to correct ' . ($returned->sections ? implode('; ', $returned->sectionLabels()) : 'the note') . '.' . ($returned->note ? ' GMU’s note: ' . $returned->note : ''), 'warn']
                        : ['Concept note draft', 'Not sent yet.', 'neutral'],
                    default => null,
                };
                $infoTone = ['warn' => ['border-warn-line bg-warn-soft', 'text-warn-ink'], 'danger' => ['border-danger-line bg-danger-soft', 'text-danger-ink'], 'ok' => ['border-ok-line bg-ok-soft', 'text-ok-ink'], 'neutral' => ['border-border bg-muted', 'text-gray-700']];
            @endphp
            @if($info && ! $open)
                <div class="rounded-[14px] border px-[18px] py-4 {{ $infoTone[$info[2]][0] }}"><p class="text-sm font-semibold {{ $infoTone[$info[2]][1] }}">{{ $info[0] }}</p><p class="mt-1 text-[13.5px] leading-normal text-gray-700">{{ $info[1] }}</p></div>
            @endif
