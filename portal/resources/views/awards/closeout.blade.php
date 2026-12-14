@extends('layouts.app')

{{--
    An award's closeout, from the owner's external grant pages design ("Closeout"): what is
    still open, the checklist, the final reconciliation and the lessons learned, then the
    sign-off. GMU and Finance work on it; everyone else reads it. Once signed off it is read
    only and kept for audit.
--}}

@php
    use App\Support\Days;
    use App\Support\DonorLook;
    use App\Models\AwardCloseout;

    $user = auth()->user();
    $signed = $closeout->status === 'completed';
    $editable = $canEdit && ! $signed;
    $cur = strtoupper($award->currency ?: 'USD');
    $done = $closeout->completedSteps();
    $total = count(AwardCloseout::STEPS);
    [$stLabel, $stTone] = match (true) {
        $signed => ['Closed', 'ok'],
        $done > 0 || $closeout->status === 'in_progress' => ['In closeout', 'warn'],
        default => ['Ended, awaiting closeout', 'neutral'],
    };
    $openReports = $award->reports->whereIn('status', ['pending', 'rejected'])->sortBy('due_date');
    $openSubs = $award->subAwards->whereNotIn('status', ['completed', 'terminated']);
    $daysSince = $readiness['days_since_end'];
    $wait = $signed
        ? 'Closeout was signed off' . ($closeout->completed_at ? ' on ' . DonorLook::date($closeout->completed_at) : '') . ($closeout->completedBy ? ' by ' . $closeout->completedBy->name : '') . '. This record is read only and kept for audit.'
        : 'GMU and Finance are closing this award out. You will be asked for any final reports.';
    $value = fn ($field, $fallback = null) => old($field, $closeout->{$field} ?? $fallback);
@endphp

@section('title', 'Closeout: ' . $award->title)
@section('context', 'Donor funding · Awards · ' . $award->reference() . ' · Closeout')
@section('band', DonorLook::band($user))

@section('content')
<header class="mb-[18px] flex flex-col gap-2">
    <div class="flex flex-wrap items-center gap-2">
        <a href="{{ route('awards.show', $award) }}" class="font-mono text-xs text-muted-foreground hover:text-primary">{{ $award->reference() }}</a>
        <x-badge :tone="$stTone" dot>{{ $stLabel }}</x-badge>
    </div>
    <div class="max-w-[820px]">
        <h1 class="text-[22px] font-semibold leading-[30px] tracking-tight">Closeout: {{ $award->title }}</h1>
        <p class="text-[13.5px] text-muted-foreground">{{ collect([$award->donor?->name, $award->proposal?->leadPi ? 'lead PI ' . $award->proposal->leadPi->name : null, DonorLook::period($award->start_date, $award->end_date)])->filter()->implode(' · ') }}</p>
    </div>
</header>

@if($editable)
    <div class="mb-[18px] flex flex-wrap gap-2">
        <button type="submit" form="closeout-form" class="inline-flex h-8 items-center justify-center gap-1.5 whitespace-nowrap rounded-md px-3 text-[13px] font-medium text-white shadow-xs {{ DonorLook::action($user) }}">Save progress</button>
        <x-button :href="route('awards.show', $award)">Back to the award</x-button>
    </div>
@else
    <div role="status" class="mb-[18px] flex items-start gap-2.5 rounded-[10px] bg-gray-100 px-3.5 py-2.5 text-[13.5px] text-gray-700">
        <x-icon name="info" class="mt-0.5 size-4 shrink-0" />
        <span class="min-w-0 flex-1">{{ $wait }}</span>
    </div>
@endif

<div class="mb-4 grid gap-3 grid-cols-[repeat(auto-fit,minmax(180px,1fr))]">
    <div class="flex min-w-0 flex-col gap-1 rounded-xl border border-border bg-muted px-4 py-3.5">
        <span class="text-[12.5px] text-muted-foreground">{{ $daysSince > 0 ? 'Ended' : 'Ends' }}</span>
        <span class="text-xl font-semibold leading-7 tracking-tight">{{ DonorLook::date($award->end_date) }}</span>
        <span class="text-[12.5px] text-muted-foreground">@php $until = Days::until($award->end_date); @endphp{{ $until < 0 ? abs($until) . ' ' . Str::plural('day', abs($until)) . ' ago' : ($until === 0 ? 'Today' : 'In ' . $until . ' ' . Str::plural('day', $until)) }}</span>
    </div>
    <div class="flex min-w-0 flex-col gap-1 rounded-xl border border-border bg-muted px-4 py-3.5">
        <span class="text-[12.5px] text-muted-foreground">Reports outstanding</span>
        <span class="text-xl font-semibold leading-7 tracking-tight">{{ $openReports->count() }}</span>
        <span class="truncate text-[12.5px] text-muted-foreground">{{ $openReports->first()?->title ?? 'All filed' }}</span>
    </div>
    <div class="flex min-w-0 flex-col gap-1 rounded-xl border border-border bg-muted px-4 py-3.5">
        <span class="text-[12.5px] text-muted-foreground">Open sub-awards</span>
        <span class="text-xl font-semibold leading-7 tracking-tight">{{ $openSubs->count() }}</span>
        <span class="truncate text-[12.5px] text-muted-foreground">{{ $openSubs->isEmpty() ? 'None open' : $openSubs->pluck('partner_name')->implode(', ') }}</span>
    </div>
    <div class="flex min-w-0 flex-col gap-1 rounded-xl border border-violet-100 bg-violet-50 px-4 py-3.5">
        <span class="text-[12.5px] text-muted-foreground">Unspent balance</span>
        <span class="font-mono text-lg font-semibold leading-7 tracking-tight">{{ DonorLook::money($readiness['balance'], $award->currency) }}</span>
        <span class="text-[12.5px] text-muted-foreground">of {{ DonorLook::money($readiness['allocated'], $award->currency) }} allocated</span>
    </div>
</div>

<div class="flex flex-wrap items-start gap-4">
    <form id="closeout-form" method="POST" action="{{ route('awards.closeout.update', $award) }}" class="flex min-w-0 flex-[999_1_560px] flex-col gap-4">
        @csrf @method('PATCH')

        <x-card title="Closeout checklist" :description="$done . ' of ' . $total . ' done'">
            <div class="-my-2.5">
                @foreach(AwardCloseout::STEPS as $column => $label)
                    @php $at = $closeout->{$column}; @endphp
                    <label class="flex items-start gap-3 border-b border-gray-100 py-2.5 last:border-b-0 {{ $editable ? 'cursor-pointer' : '' }}">
                        <input type="checkbox" name="steps[]" value="{{ $column }}" class="checkbox mt-0.5" @checked($at) @disabled(! $editable)>
                        <span class="flex min-w-0 flex-col">
                            <span class="text-sm font-medium {{ $at ? 'text-muted-foreground line-through' : '' }}">{{ $label }}</span>
                            <span class="text-[12.5px] text-muted-foreground">{{ $at ? 'Done ' . DonorLook::date($at) : 'Not done yet' }}</span>
                        </span>
                    </label>
                @endforeach
            </div>
        </x-card>

        <x-card title="Final reconciliation">
            <div class="grid gap-4 sm:grid-cols-3">
                <x-field :label="'Total spent, ' . $cur" name="total_expenditure">
                    <input id="total_expenditure" type="number" step="0.01" min="0" name="total_expenditure" class="input font-mono text-[13px]" value="{{ $value('total_expenditure', $readiness['spent']) }}" @readonly(! $editable)>
                </x-field>
                <x-field :label="'Unspent balance, ' . $cur" name="unspent_balance">
                    <input id="unspent_balance" type="number" step="0.01" name="unspent_balance" class="input font-mono text-[13px]" value="{{ $value('unspent_balance', $readiness['balance']) }}" @readonly(! $editable)>
                </x-field>
                <x-field :label="'Returned to donor, ' . $cur" name="funds_returned">
                    <input id="funds_returned" type="number" step="0.01" min="0" name="funds_returned" class="input font-mono text-[13px]" value="{{ $value('funds_returned') }}" @readonly(! $editable)>
                </x-field>
                <x-field label="Date returned" name="funds_returned_on">
                    <input id="funds_returned_on" type="date" name="funds_returned_on" class="input" value="{{ old('funds_returned_on', $closeout->funds_returned_on?->toDateString()) }}" @readonly(! $editable)>
                </x-field>
                <x-field label="Archive reference" name="archive_reference" class="sm:col-span-2" help="Where the project file is kept">
                    <input id="archive_reference" name="archive_reference" class="input font-mono text-[13px]" value="{{ $value('archive_reference') }}" placeholder="e.g. ARC-2026-031" @readonly(! $editable)>
                </x-field>
            </div>
        </x-card>

        <x-card title="Lessons learned" description="Shared with future teams through the proposal library">
            <div class="grid gap-4 sm:grid-cols-2">
                <x-field label="What went well" name="what_went_well" class="sm:col-span-2">
                    <textarea id="what_went_well" name="what_went_well" rows="3" class="textarea" @readonly(! $editable)>{{ $value('what_went_well') }}</textarea>
                </x-field>
                <x-field label="What was difficult" name="what_was_difficult" class="sm:col-span-2">
                    <textarea id="what_was_difficult" name="what_was_difficult" rows="3" class="textarea" @readonly(! $editable)>{{ $value('what_was_difficult') }}</textarea>
                </x-field>
                <x-field label="Recommendations" name="recommendations">
                    <textarea id="recommendations" name="recommendations" rows="3" class="textarea" @readonly(! $editable)>{{ $value('recommendations') }}</textarea>
                </x-field>
                <x-field label="Donor feedback" name="donor_feedback">
                    <textarea id="donor_feedback" name="donor_feedback" rows="3" class="textarea" @readonly(! $editable)>{{ $value('donor_feedback') }}</textarea>
                </x-field>
            </div>
        </x-card>
    </form>

    <div class="flex min-w-0 flex-[1_1_340px] flex-col gap-4">
        @php
            $steps = [
                ['Checklist complete', $done . ' of ' . $total . ' steps done', $done === $total],
                ['Lessons learned recorded', $closeout->hasLessons() ? 'Recorded' : 'What went well, what was difficult or recommendations', $closeout->hasLessons()],
                ['Signed off', $signed ? DonorLook::date($closeout->completed_at) . ($closeout->completedBy ? ' · ' . $closeout->completedBy->name : '') : 'Closes the award and archives it', $signed],
            ];
        @endphp
        <x-card title="Sign-off">
            <ol class="m-0 list-none p-0">
                @foreach($steps as [$label, $note, $isDone])
                    <li class="relative flex gap-3 {{ $loop->last ? '' : 'pb-3.5' }}">
                        @unless($loop->last)<span class="absolute -bottom-1.5 left-1.5 top-[18px] w-0.5 bg-gray-200" aria-hidden="true"></span>@endunless
                        <span class="mt-[3px] size-3.5 shrink-0 rounded-full border-2 {{ $isDone ? 'border-primary bg-primary' : 'border-gray-300 bg-card' }}" aria-hidden="true"></span>
                        <div class="flex min-w-0 flex-col">
                            <span class="text-[13.5px] font-medium">{{ $label }}</span>
                            <span class="text-[12.5px] text-muted-foreground">{{ $note }}</span>
                        </div>
                    </li>
                @endforeach
            </ol>
            @if($editable)
                <form method="POST" action="{{ route('awards.closeout.complete', $award) }}" class="mt-4 flex flex-col gap-2"
                      x-data x-on:submit="if (! confirm('Sign off closeout? This archives the project and marks the award closed.')) $event.preventDefault()">
                    @csrf
                    <p class="text-[12.5px] text-muted-foreground">{{ $closeout->readyToComplete() ? 'Everything is in place. Signing off closes the award and tells the lead PI.' : 'Opens when every step is ticked and the lessons are recorded. Save your progress first.' }}</p>
                    <x-button type="submit" variant="primary" class="w-full" :disabled="! $closeout->readyToComplete()">Sign off closeout</x-button>
                </form>
            @endif
        </x-card>
    </div>
</div>
@endsection
