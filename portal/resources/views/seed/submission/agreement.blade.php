{{-- Agreement and Awarded: issue it, then the PI accepts online, then GMU files the signed copy. --}}
@php
    use App\Support\SeedGrant as S;
    use App\Models\Seed\SeedReview;
    use App\Services\SeedGrant\Workflow as W;
@endphp
<div class="flex flex-wrap items-start gap-5">
    <div class="flex min-w-0 flex-[1_1_600px] flex-col gap-4">
            @if($s === S::APPROVED)
                @php $conditions = $application->approvals->where('decision', 'conditions')->sortByDesc('id')->first()?->note; @endphp
                <form method="POST" action="{{ route('seed.submissions.issue-agreement', $application) }}" class="{{ $action }} max-w-[640px]">
                    @csrf
                    <header class="{{ $actionHead }}"><h2 class="text-[15px] font-semibold text-amber-900">Grant agreement</h2><p class="text-[13px] text-amber-800">Approved for {{ S::tzs($application->approved_amount) }}</p></header>
                    <div class="flex flex-col gap-3.5 px-[18px] py-4">
                        <p class="text-[13.5px] leading-relaxed text-gray-700">Issuing it drafts the agreement from the approved proposal and asks the PI to accept online.</p>
                        @if($conditions)<div class="rounded-[10px] bg-muted px-3.5 py-3 text-[13px] leading-normal"><b class="font-semibold">Conditions from the DG:</b> {{ $conditions }}</div>@endif
                        <button type="submit" class="{{ $ink }}">Issue agreement</button>
                    </div>
                </form>
            @endif

            @if(in_array($s, [S::AGREEMENT_ISSUED, S::AGREEMENT_ACCEPTED, S::AWARDED], true))
                @php
                    [$agBox, $agHead, $agTitle, $agSub, $agNote] = match ($s) {
                        S::AWARDED => ['border-award-line', 'border-award-line bg-award-soft', 'text-award-ink', 'text-award-ink', 'Signed copy uploaded ' . $application->signed_agreement_uploaded_at?->format('j M Y')],
                        S::AGREEMENT_ACCEPTED => ['border-warn-line shadow-lift', 'border-warn-line bg-warn-soft', 'text-amber-900', 'text-amber-800', 'Accepted by the PI on ' . $application->agreement_accepted_at?->format('j M Y') . '. Upload the fully signed copy.'],
                        default => ['border-border', 'border-border bg-muted', 'text-foreground', 'text-muted-foreground', 'Waiting for the PI to accept it online.'],
                    };
                @endphp
                <section class="max-w-[640px] overflow-hidden rounded-2xl border bg-card {{ $agBox }}">
                    <header class="border-b px-[18px] py-3.5 {{ $agHead }}"><h2 class="text-[15px] font-semibold {{ $agTitle }}">Grant agreement</h2><p class="text-[13px] {{ $agSub }}">{{ $agNote }}</p></header>
                    <div class="flex flex-col gap-3 px-[18px] py-4">
                        <a href="{{ route('seed.applications.agreement', $application) }}" class="flex items-center gap-2.5 rounded-[10px] border border-border px-3.5 py-3 text-[13.5px] font-medium hover:bg-gray-50"><x-icon name="file-text" class="size-4 text-muted-foreground" /><span class="flex-1">Open the agreement</span><span class="font-mono text-xs text-muted-foreground">{{ $application->reference }}</span></a>
                        @if(in_array($s, [S::AGREEMENT_ACCEPTED, S::AWARDED], true))
                            <form method="POST" action="{{ route('seed.submissions.signed-agreement', $application) }}" enctype="multipart/form-data" class="flex flex-col gap-2.5 border-t border-gray-100 pt-3"
                                  x-data="{ file: '', tried: false }" @submit="tried = true; if (! file) $event.preventDefault()">
                                @csrf
                                <span class="text-[13px] font-medium">Signed copy (PDF)</span>
                                <label class="relative flex cursor-pointer items-center gap-2.5 rounded-[10px] border-[1.5px] border-dashed bg-gray-50 p-3.5 text-[13px] text-gray-700" :class="tried && ! file ? 'border-danger' : 'border-gray-300'">
                                    <x-icon name="upload" class="size-4" />
                                    <span class="min-w-0 flex-1 truncate" x-text="file || 'Choose the signed PDF'">Choose the signed PDF</span>
                                    <input type="file" name="file" accept=".pdf" class="absolute size-px opacity-0" @change="file = $event.target.files[0]?.name || ''">
                                </label>
                                <span class="text-[12.5px] text-danger-ink" x-show="tried && ! file" x-cloak>Choose the signed PDF first.</span>
                                <button type="submit" class="{{ $ink }} inline-flex items-center justify-center gap-2">{{ $s === S::AWARDED ? 'Replace signed copy' : 'Upload signed copy' }}</button>
                            </form>
                        @endif
                    </div>
                </section>
            @endif

    </div>
</div>
