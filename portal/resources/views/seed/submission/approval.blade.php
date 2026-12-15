{{-- Approval: GMU, then the DRCP, then the DG. The chain on the left, GMU's sign-off on the right. --}}
@php
    use App\Support\SeedGrant as S;
    use App\Models\Seed\SeedReview;
    use App\Services\SeedGrant\Workflow as W;
@endphp
@php $levelName = ['gmu' => 'GMU', 'drcp' => 'The DRCP', 'dg' => 'The Director General']; @endphp
<div class="flex flex-wrap items-start gap-5">
    <div class="flex min-w-0 flex-[1_1_600px] flex-col gap-4">
        <x-card title="Approval" description="Only proposals recommended in the ranking go up the chain" icon="shield-check" icon-tone="indigo" flush>
            <ol class="flex flex-col px-4 py-2">
                @foreach($form->approvalLevels() as $level)
                    @php $ap = $application->approvals->where('level', $level)->sortByDesc('id')->first(); @endphp
                    <li class="flex items-start gap-3 py-3">
                        <span class="mt-0.5 grid size-6 shrink-0 place-items-center rounded-full {{ $ap ? ($ap->decision === 'rejected' ? 'bg-danger text-white' : 'bg-pass text-white') : 'border border-input bg-card text-subtle' }}">
                            @if($ap)<x-icon :name="$ap->decision === 'rejected' ? 'x' : 'check'" class="size-3" />@else<span class="font-mono text-[10px]">{{ $loop->iteration }}</span>@endif
                        </span>
                        <div class="min-w-0 flex-1">
                            <p class="text-[13.5px] font-semibold">{{ $levelName[$level] }}</p>
                            @if($ap)
                                <p class="text-[12.5px] text-muted-foreground">{{ \App\Models\Seed\SeedApproval::DECISIONS[$ap->decision] }} · {{ $ap->created_at->format('j M Y') }}{{ $ap->decider ? ' · ' . $ap->decider->name : '' }}</p>
                                @if($ap->note)<p class="mt-1.5 rounded-lg bg-muted px-3 py-2 text-[13px] text-gray-700">{{ $ap->note }}</p>@endif
                            @else
                                <p class="text-[12.5px] text-muted-foreground">Not yet</p>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ol>
        </x-card>
    </div>
    @if($isCurrent)
        <aside class="flex min-w-[300px] flex-[0_1_380px] flex-col gap-4 xl:sticky xl:top-20">
            @if($s === S::RECOMMENDED)
                <form method="POST" action="{{ route('seed.approvals.decide', $application) }}" class="{{ $action }}">
                    @csrf
                    <input type="hidden" name="level" value="gmu">
                    <input type="hidden" name="decision" value="approved">
                    <header class="{{ $actionHead }}"><h2 class="text-[15px] font-semibold text-amber-900">Send for approval</h2><p class="text-[13px] text-amber-800">Records GMU’s sign-off{{ $later->isNotEmpty() ? ' and sends it on: ' . $later->implode(', then ') : '' }}</p></header>
                    <div class="flex flex-col gap-3.5 px-[18px] py-4">
                        @if($means)
                            <div class="flex flex-col gap-1 rounded-[10px] bg-blue-50 px-3.5 py-3 text-[13px]">
                                <div class="flex justify-between"><span>Mean score</span><b class="font-mono font-semibold">{{ $means['total'] }} / {{ S::trimNumber($maxTotal) }}</b></div>
                                @foreach($form->minimums() as $key => $min)
                                    <div class="flex justify-between text-gray-700"><span>{{ $form->criteria()[$key][0] }} (at least {{ S::trimNumber($min) }})</span><span class="font-mono">{{ $means[$key] ?? '—' }} / {{ S::trimNumber($form->criteria()[$key][2]) }}</span></div>
                                @endforeach
                                <p class="pt-1 font-semibold text-ok-ink">{{ $meets ? 'Meets the funding threshold.' : 'Below the funding threshold.' }}</p>
                            </div>
                        @endif
                        <label class="flex flex-col gap-1.5"><span class="text-[13px] font-medium">Note <span class="font-normal text-muted-foreground">(optional)</span></span><textarea name="note" class="textarea" rows="2">{{ old('note') }}</textarea></label>
                        <button type="submit" class="{{ $ink }} inline-flex items-center justify-center gap-2">{{ $sendLabel }}<x-icon name="arrow-right" class="size-4" /></button>
                        <p class="text-center text-xs text-muted-foreground">You can also send several from the <a href="{{ route('seed.ranking', ['call' => $application->seed_call_id]) }}" class="font-medium text-ok-ink hover:underline">ranking</a>.</p>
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
