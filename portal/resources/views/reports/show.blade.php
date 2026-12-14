@extends('layouts.app')

{{--
    A donor report, from the owner's external grant pages design ("Report"): the file, GMU's
    review, and the submission to the donor. The lead PI uploads and sends it to GMU; GMU
    approves it or asks for a revision, then records when it went to the donor. Everyone
    else reads a line saying whose turn it is. Each action saves through the report's one
    update, so the existing rules (who may approve, the notices) apply unchanged.
--}}

@php
    use App\Support\DonorLook;
    $user = auth()->user();
    $award = $report->award;
    [$key, $stLabel, $stTone] = DonorLook::reportStatus($report);
    $isGmu = $user->isGmuStaff();
    $canUpdate = $user->can('update', $report);
    $canVerify = $user->can('verify', $report);
    $action = 'inline-flex h-8 items-center justify-center gap-1.5 whitespace-nowrap rounded-md px-3 text-[13px] font-medium text-white shadow-xs ' . DonorLook::action($user);
    $lead = $award?->proposal?->leadPi;
    $kind = strtoupper(pathinfo((string) $report->file_path, PATHINFO_EXTENSION));
    $kind = ['DOC' => 'Word', 'DOCX' => 'Word', 'XLS' => 'Excel', 'XLSX' => 'Excel', 'CSV' => 'CSV', 'PDF' => 'PDF'][$kind] ?? $kind;

    // Whose turn it is.
    $turn = match (true) {
        ! $isGmu && $canUpdate && in_array($key, ['notstarted', 'overdue'], true) => 'upload',
        ! $isGmu && $canUpdate && $key === 'draft' => 'send',
        ! $isGmu && $canUpdate && $key === 'revision' => 'revise',
        $isGmu && $key === 'gmureview' && ($canVerify || $canUpdate) => 'review',
        $isGmu && $key === 'ready' && $canUpdate => 'record',
        default => null,
    };
    $wait = match ($key) {
        'notstarted' => 'Waiting on the lead PI, ' . ($lead?->name ?? 'not set') . ', to upload a draft. Reminders go out 30, 14 and 7 days before the due date.',
        'overdue' => 'This report was due on ' . DonorLook::date($report->due_date) . '. Waiting on the lead PI, ' . ($lead?->name ?? 'not set') . ', to upload it.',
        'draft' => 'The lead PI is still working on the draft.',
        'gmureview' => 'With GMU for review and quality check' . ($report->submitted_date ? ' since ' . DonorLook::date($report->submitted_date) : '') . '.' . ($isGmu && ! $canVerify ? ' It is approved by the GMU Coordinator or the Finance Officer, and never by the person who submitted it.' : ''),
        'revision' => 'GMU asked for changes. Waiting on the lead PI.',
        'ready' => 'Approved by GMU' . ($report->verified_at ? ' on ' . DonorLook::date($report->verified_at) : '') . '. GMU records the date it is sent to the donor.',
        'sent' => 'Sent to ' . ($award?->donor?->name ?? 'the donor') . ' on ' . DonorLook::date($report->sent_to_donor_on) . '.' . ($report->donor_acknowledgement ? ' Donor acknowledgement: ' . $report->donor_acknowledgement . '.' : ''),
        default => '',
    };
    // The fields every save carries unchanged; an action changes only its own.
    $keep = ['report_type' => $report->report_type, 'title' => $report->title, 'due_date' => $report->due_date?->toDateString()];
@endphp

@section('title', $report->title)
@section('context', 'Donor funding · ' . ($isGmu ? 'Reports' : 'My reports') . ' · ' . $report->reference())
@section('band', DonorLook::band($user))

@section('content')
<header class="mb-[18px] flex flex-col gap-2">
    <div class="flex flex-wrap items-center gap-2">
        <span class="font-mono text-xs text-muted-foreground">{{ $report->reference() }}</span>
        <x-badge :tone="$stTone" dot>{{ $stLabel }}</x-badge>
    </div>
    <div class="max-w-[820px]">
        <h1 class="text-[22px] font-semibold leading-[30px] tracking-tight">{{ $report->title }}</h1>
        <p class="text-[13.5px] text-muted-foreground">
            @if($award)
                <a href="{{ route('awards.show', $award) }}" class="font-mono text-primary hover:underline">{{ $award->reference() }}</a> · {{ $award->title }}@if($award->donor) · {{ $award->donor->name }}@endif
            @else
                No award linked
            @endif
        </p>
    </div>
</header>

@if($turn)
    <div class="mb-[18px] flex flex-wrap items-start gap-2">
        @switch($turn)
            @case('upload')
                <a href="{{ route('reports.edit', $report) }}#file" class="{{ $action }}"><x-icon name="upload" class="size-4" />Upload the draft</a>
                @break
            @case('send')
                <form method="POST" action="{{ route('reports.update', $report) }}">
                    @csrf @method('PUT')
                    @foreach($keep as $name => $value)<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endforeach
                    <input type="hidden" name="status" value="submitted">
                    <button type="submit" class="{{ $action }}">Send to GMU for review</button>
                </form>
                <x-button :href="route('reports.edit', $report) . '#file'" icon="upload">Replace file</x-button>
                @break
            @case('revise')
                <a href="{{ route('reports.edit', $report) }}#file" class="{{ $action }}"><x-icon name="upload" class="size-4" />Upload revised report</a>
                @break
            @case('review')
                @if($canVerify)
                    <form method="POST" action="{{ route('reports.update', $report) }}">
                        @csrf @method('PUT')
                        @foreach($keep as $name => $value)<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endforeach
                        <input type="hidden" name="status" value="approved">
                        <button type="submit" class="{{ $action }}">Approve for sending</button>
                    </form>
                @endif
                @if($canUpdate)
                    <div x-data="{ open: {{ $errors->has('gmu_comments') ? 'true' : 'false' }} }" class="relative">
                        <x-button x-on:click="open = ! open">Request revision</x-button>
                        <form x-cloak x-show="open" x-on:click.outside="open = false" method="POST" action="{{ route('reports.update', $report) }}"
                              class="absolute left-0 top-9 z-20 w-80 space-y-3 rounded-lg border border-border bg-card p-3 shadow-pop">
                            @csrf @method('PUT')
                            @foreach($keep as $name => $value)<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endforeach
                            <input type="hidden" name="status" value="rejected">
                            <x-field label="What needs to change" name="gmu_comments" help="The lead PI reads this, in the portal and by email">
                                <textarea id="gmu_comments" name="gmu_comments" rows="4" class="textarea" required>{{ old('gmu_comments', $report->gmu_comments) }}</textarea>
                            </x-field>
                            <x-button type="submit" variant="primary" class="w-full">Send back to the lead PI</x-button>
                        </form>
                    </div>
                @endif
                @break
            @case('record')
                <div x-data="{ open: {{ $errors->has('sent_to_donor_on') ? 'true' : 'false' }} }" class="relative">
                    <button type="button" class="{{ $action }}" x-on:click="open = ! open">Record as sent to donor</button>
                    <form x-cloak x-show="open" x-on:click.outside="open = false" method="POST" action="{{ route('reports.update', $report) }}"
                          class="absolute left-0 top-9 z-20 w-80 space-y-3 rounded-lg border border-border bg-card p-3 shadow-pop">
                        @csrf @method('PUT')
                        @foreach($keep as $name => $value)<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endforeach
                        <input type="hidden" name="status" value="approved">
                        <x-field label="Date sent" name="sent_to_donor_on">
                            <input id="sent_to_donor_on" type="date" name="sent_to_donor_on" class="input" max="{{ now()->toDateString() }}" value="{{ old('sent_to_donor_on', now()->toDateString()) }}" required>
                        </x-field>
                        <x-field label="Donor acknowledgement" name="donor_acknowledgement" optional help="A reference or the date the donor confirmed receipt">
                            <input id="donor_acknowledgement" name="donor_acknowledgement" class="input" value="{{ old('donor_acknowledgement') }}">
                        </x-field>
                        <x-button type="submit" variant="primary" class="w-full">Record as sent</x-button>
                    </form>
                </div>
                @break
        @endswitch
        @if($isGmu && $canUpdate)
            <x-button :href="route('reports.edit', $report)" icon="pencil">Edit report</x-button>
        @endif
    </div>
@else
    <div role="status" class="mb-[18px] flex flex-wrap items-start gap-2.5 rounded-[10px] bg-gray-100 px-3.5 py-2.5 text-[13.5px] text-gray-700">
        <x-icon name="info" class="mt-0.5 size-4 shrink-0" />
        <span class="min-w-0 flex-1">{{ $wait }}</span>
        @if($canUpdate)
            <a href="{{ route('reports.edit', $report) }}" class="text-[13px] font-medium text-primary hover:underline">Edit report</a>
        @endif
    </div>
@endif

<div class="flex flex-wrap items-start gap-4">
    <div class="flex min-w-0 flex-[999_1_560px] flex-col gap-4">
        <x-card title="Report file">
            @if($report->file_path)
                <div class="flex flex-wrap items-center gap-3">
                    <span class="grid size-9 shrink-0 place-items-center rounded-lg border border-border bg-muted text-gray-600"><x-icon name="file-text" class="size-4" /></span>
                    <div class="flex min-w-0 flex-1 flex-col">
                        <span class="truncate text-sm font-medium">{{ basename($report->file_path) }}</span>
                        <span class="text-[12.5px] text-muted-foreground">{{ collect([$kind, $report->submittedBy ? 'uploaded by ' . $report->submittedBy->name . ($report->submitted_date ? ', ' . DonorLook::date($report->submitted_date) : '') : null])->filter()->implode(' · ') }}</span>
                    </div>
                    <x-button :href="route('reports.download', $report)" icon="download">Download</x-button>
                </div>
            @else
                <p class="text-sm text-muted-foreground">No file yet. {{ $turn === 'upload' ? 'Upload the draft when it is ready; GMU reviews it before it goes to the donor.' : 'The lead PI uploads the draft here.' }}</p>
            @endif
        </x-card>

        <x-card title="GMU review" :description="$report->verifiedBy ? 'Approved by ' . $report->verifiedBy->name . ($report->verified_at ? ', ' . DonorLook::date($report->verified_at) : '') : 'Review and quality check before it goes to the donor'">
            @if($report->gmu_comments)
                <div class="rounded-lg bg-muted px-3 py-2.5 text-[13.5px] leading-5"><span class="text-muted-foreground">GMU comments:</span> {{ $report->gmu_comments }}</div>
            @else
                <p class="text-sm text-muted-foreground">{{ in_array($key, ['gmureview', 'ready', 'sent'], true) ? 'No comments from GMU.' : 'GMU reviews the report once the lead PI sends it.' }}</p>
            @endif
        </x-card>

        @can('view-analytics')
            {{-- The AI tools' report quality check (kept from the earlier page; not on the design board). --}}
            <div x-data="{ text: '', busy: false, issues: null, suggestions: '', failed: false,
                    async check() {
                        this.busy = true; this.failed = false;
                        try {
                            const response = await fetch(@js(route('ai.report-quality', $report)), {
                                method: 'POST',
                                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
                                body: JSON.stringify({ text: this.text }),
                            });
                            if (! response.ok) throw new Error();
                            const data = await response.json();
                            this.issues = data.rule_issues || [];
                            this.suggestions = data.ai_suggestions || '';
                        } catch (e) { this.failed = true; }
                        this.busy = false;
                    } }">
                <x-card title="Narrative check" description="Paste the report’s narrative to check it before it goes to the donor">
                    <div class="flex flex-col gap-3">
                        <label for="quality-text" class="sr-only">Report narrative</label>
                        <textarea id="quality-text" x-model="text" rows="4" class="textarea" placeholder="Paste the narrative here"></textarea>
                        <div class="flex flex-wrap items-center gap-3">
                            <x-button x-on:click="check()" x-bind:disabled="busy || text.trim().length < 50" icon="sparkles">Check the narrative</x-button>
                            <span class="text-[12.5px] text-muted-foreground" x-show="text.trim().length < 50">At least 50 characters</span>
                            <span class="text-[12.5px] text-muted-foreground" x-show="busy" x-cloak>Checking…</span>
                        </div>
                        <x-alert tone="danger" x-show="failed" x-cloak>The check could not be completed. Try again.</x-alert>
                        <template x-if="issues !== null && ! failed">
                            <ul class="flex flex-col gap-2" aria-live="polite">
                                <template x-for="issue in issues">
                                    <li class="flex items-start gap-2.5 text-[13.5px]">
                                        <span class="inline-flex h-[22px] shrink-0 items-center rounded-md px-2 text-xs font-medium"
                                              :class="issue.level === 'high' ? 'bg-danger-soft text-danger-ink' : (issue.level === 'medium' ? 'bg-warn-soft text-warn-ink' : 'bg-gray-100 text-gray-700')"
                                              x-text="issue.level === 'high' ? 'High' : (issue.level === 'medium' ? 'Medium' : 'Low')"></span>
                                        <span class="pt-0.5" x-text="issue.message"></span>
                                    </li>
                                </template>
                                <li x-show="issues.length === 0" class="text-[13.5px] text-gray-700">The rule checks found nothing to fix.</li>
                                <li x-show="suggestions" class="whitespace-pre-line rounded-lg bg-muted px-3 py-2.5 text-[13.5px] text-gray-700" x-text="suggestions"></li>
                            </ul>
                        </template>
                    </div>
                </x-card>
            </div>
        @endcan

        <x-card title="Submission to donor">
            <dl class="grid gap-x-4 gap-y-3.5 sm:grid-cols-3">
                <div class="min-w-0"><dt class="text-[12.5px] text-muted-foreground">Date sent</dt><dd class="text-sm font-medium {{ $report->sent_to_donor_on ? '' : 'text-muted-foreground' }}">{{ $report->sent_to_donor_on ? DonorLook::date($report->sent_to_donor_on) : 'Not sent' }}</dd></div>
                <div class="min-w-0"><dt class="text-[12.5px] text-muted-foreground">Donor acknowledgement</dt><dd class="text-sm font-medium {{ $report->donor_acknowledgement ? '' : 'text-muted-foreground' }}">{{ $report->donor_acknowledgement ?: 'None yet' }}</dd></div>
                <div class="min-w-0"><dt class="text-[12.5px] text-muted-foreground">Sent by</dt><dd class="text-sm font-medium">{{ $report->sentBy?->name ?? ($report->sent_to_donor_on ? 'GMU' : '—') }}</dd></div>
            </dl>
        </x-card>
    </div>

    <div class="flex min-w-0 flex-[1_1_300px] flex-col gap-4">
        <x-card title="Key facts">
            <dl class="flex flex-col gap-3">
                @foreach([
                    'Award' => $award ? $award->reference() : '—',
                    'Type' => DonorLook::reportType($report->report_type),
                    'Due' => DonorLook::date($report->due_date),
                    'Period covered' => DonorLook::months($report->period_start, $report->period_end),
                    'Submitted to GMU' => $report->submitted_date ? DonorLook::date($report->submitted_date) : 'Not yet',
                    'Sent to donor' => $report->sent_to_donor_on ? DonorLook::date($report->sent_to_donor_on) : 'Not sent',
                ] as $label => $value)
                    <div class="flex items-baseline justify-between gap-3">
                        <dt class="text-[13px] text-muted-foreground">{{ $label }}</dt>
                        <dd class="text-right text-[13.5px] font-medium {{ $label === 'Award' ? 'font-mono text-xs' : '' }}">{{ $value }}</dd>
                    </div>
                @endforeach
            </dl>
        </x-card>
    </div>
</div>
@endsection
