{{--
    The donor report form's sections, shared by Record and Update (the owner's design,
    "Update report"): the report, its file, then GMU's review and the submission to the
    donor, which GMU fills in. Expects $awards and $selectedAward when recording, $report
    when updating.
--}}
@php
    use App\Support\DonorLook;
    $report ??= null;
    $selectedAward ??= null;
    $user = auth()->user();
    $isGmu = $user->isGmuStaff();
    $status = old('status', $report?->status ?? 'pending');
    // GMU moves a report through review; the lead PI keeps it as a draft or sends it to GMU.
    $statuses = $isGmu
        ? ['pending' => 'With the lead PI', 'submitted' => 'With GMU review', 'under_review' => 'Under GMU review', 'rejected' => 'Revision requested', 'approved' => 'Ready to send']
        : ['pending' => 'Keep as a draft', 'submitted' => 'Send to GMU for review'];
    if ($isGmu && $status !== 'under_review') {
        unset($statuses['under_review']);
    }
    if ($isGmu && $status !== 'approved' && ! ($report ? $user->can('verify', $report) : $user->hasAnyRole(['coordinator', 'finance_officer']))) {
        unset($statuses['approved']);
    }
@endphp

<x-card title="Report">
    <div class="grid gap-4 sm:grid-cols-2">
        @if(! $report)
            <x-field label="Award" name="award_id" required class="sm:col-span-2">
                <select id="award_id" name="award_id" class="select" required @error('award_id') aria-invalid="true" @enderror>
                    <option value="">Choose the award</option>
                    @foreach($awards as $award)
                        <option value="{{ $award->id }}" @selected((string) old('award_id', $selectedAward?->id) === (string) $award->id)>{{ $award->reference() }} · {{ $award->title }}</option>
                    @endforeach
                </select>
            </x-field>
        @else
            <div class="space-y-1.5 sm:col-span-2">
                <span class="label">Award</span>
                <p class="text-sm">@if($report->award)<a href="{{ route('awards.show', $report->award) }}" class="text-primary hover:underline">{{ $report->award->reference() }} · {{ $report->award->title }}</a>@else — @endif</p>
            </div>
        @endif
        <x-field label="Title" name="title" required class="sm:col-span-2">
            <input id="title" name="title" class="input" value="{{ old('title', $report?->title) }}" placeholder="Annual technical report, year 2" required maxlength="255" @error('title') aria-invalid="true" @enderror>
        </x-field>
        <x-field label="Type" name="report_type" required>
            <select id="report_type" name="report_type" class="select" required>
                @foreach(['technical', 'financial', 'combined'] as $type)
                    <option value="{{ $type }}" @selected(old('report_type', $report?->report_type ?? 'technical') === $type)>{{ DonorLook::reportType($type) }}</option>
                @endforeach
            </select>
        </x-field>
        <x-field label="Due date" name="due_date" required>
            <input id="due_date" type="date" name="due_date" class="input" value="{{ old('due_date', $report?->due_date?->toDateString()) }}" required @error('due_date') aria-invalid="true" @enderror>
        </x-field>
        <x-field label="Period from" name="period_start">
            <input id="period_start" type="date" name="period_start" class="input" value="{{ old('period_start', $report?->period_start?->toDateString()) }}" @error('period_start') aria-invalid="true" @enderror>
        </x-field>
        <x-field label="Period to" name="period_end" help="The period must end after it starts">
            <input id="period_end" type="date" name="period_end" class="input" value="{{ old('period_end', $report?->period_end?->toDateString()) }}" @error('period_end') aria-invalid="true" @enderror>
        </x-field>
        <x-field label="Status" name="status" required>
            <select id="status" name="status" class="select" required>
                @foreach($statuses as $value => $label)
                    <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </x-field>
    </div>
</x-card>

<x-card title="Report file" id="file" class="scroll-mt-4">
    <x-field :label="$report?->file_path ? 'Replace the file' : 'File'" name="file_path" help="PDF, Word or Excel">
        @if($report?->file_path)
            <p class="mb-2 text-[13px] text-gray-700">On file: <a href="{{ route('reports.download', $report) }}" class="text-primary hover:underline">{{ basename($report->file_path) }}</a></p>
        @endif
        <label class="flex min-h-11 cursor-pointer items-center gap-2.5 rounded-lg border border-dashed border-input px-3 py-2 hover:bg-muted @error('file_path') border-danger @enderror"
               x-data="{ name: '' }">
            <x-icon name="upload" class="text-muted-foreground" />
            <span class="flex-1 text-[13.5px] text-gray-700" x-text="name || 'Choose a file'">Choose a file</span>
            <input id="file_path" type="file" name="file_path" accept=".pdf,.doc,.docx,.xls,.xlsx,.csv" class="sr-only" x-on:change="name = $event.target.files[0]?.name || ''">
        </label>
    </x-field>
</x-card>

@if($isGmu)
    <x-card title="GMU review" description="Filled in by GMU">
        <x-field label="Comments" name="gmu_comments" help="The lead PI reads these when a revision is requested">
            <textarea id="gmu_comments" name="gmu_comments" rows="3" class="textarea">{{ old('gmu_comments', $report?->gmu_comments) }}</textarea>
        </x-field>
    </x-card>

    @if($report)
        <x-card title="Submission to donor" description="Filled in by GMU">
            <div class="grid gap-4 sm:grid-cols-2">
                <x-field label="Date sent" name="sent_to_donor_on">
                    <input id="sent_to_donor_on" type="date" name="sent_to_donor_on" class="input" value="{{ old('sent_to_donor_on', $report->sent_to_donor_on?->toDateString()) }}">
                </x-field>
                <x-field label="Donor acknowledgement" name="donor_acknowledgement">
                    <input id="donor_acknowledgement" name="donor_acknowledgement" class="input" value="{{ old('donor_acknowledgement', $report->donor_acknowledgement) }}" maxlength="255">
                </x-field>
            </div>
        </x-card>
    @endif
@endif
