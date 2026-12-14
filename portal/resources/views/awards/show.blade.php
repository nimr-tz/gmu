@extends('layouts.app')

{{--
    An award, from the owner's external grant pages design ("Award" and its phone view): health
    and status, the key figures, the budget by line and the expenditure behind it, then reports,
    deadlines, partners, amendments, ethics and monitoring. GMU, Finance and the lead PI each get
    their own action; everyone else reads a line saying where the award stands.
--}}

@php
    use App\Support\Days;
    use App\Support\DonorLook;
    use App\Models\SubAward;
    use App\Models\AwardAmendment;

    $user = auth()->user();
    [$hKey, $hLabel, $hTone] = DonorLook::awardHealth($award);
    [$stLabel, $stTone] = DonorLook::awardStatus($award);
    $ended = DonorLook::awardEnded($award);
    $running = in_array($hKey, ['ontrack', 'atrisk', 'offtrack'], true);
    $cur = strtoupper($award->currency ?: 'USD');
    $money = fn ($n) => DonorLook::money($n, $award->currency);
    $num = fn ($n) => number_format((float) $n, fmod((float) $n, 1.0) == 0.0 ? 0 : 2);
    $action = 'inline-flex h-8 items-center justify-center gap-1.5 whitespace-nowrap rounded-md px-3 text-[13px] font-medium text-white shadow-xs ' . DonorLook::action($user);
    $lead = $award->proposal?->leadPi;
    $onTeam = ! $user->isGmuStaff();
    // A closed or terminated award is read only on this page: kept for audit.
    $locked = in_array($award->status, ['completed', 'terminated'], true);
    $may = [];
    foreach (['manageBudget', 'manageCompliance', 'manageSubAwards', 'update', 'manageEthics', 'manageMonitoring'] as $ability) {
        $may[$ability] = ! $locked && $user->can($ability, $award);
    }

    // Money and time.
    $allocated = (float) $award->budgets->sum('allocated_amount');
    $spent = (float) $award->budgets->sum('spent_amount');
    $burn = $allocated > 0 ? round($spent / $allocated * 100) : 0;
    $totalDays = $award->start_date && $award->end_date ? max(1, $award->start_date->diffInDays($award->end_date)) : 0;
    $timeUsed = $totalDays ? (int) round(max(0, min(100, $award->start_date->diffInDays(now(), false) / $totalDays * 100))) : 0;
    $daysLeft = Days::until($award->end_date);
    $monthsLeft = $award->end_date ? (int) floor(now()->diffInMonths($award->end_date->copy()->endOfDay(), false)) : null;

    // What is late, due or lapsing, for the health line and the tiles.
    $overdue = $award->reports->filter(fn ($r) => $r->status === 'pending' && Days::isPast($r->due_date))->sortBy('due_date');
    $dueSoon = $award->complianceCalendar->filter(fn ($c) => in_array($c->status, ['upcoming', 'overdue'], true) && $c->due_date && Days::until($c->due_date) <= 14)->sortBy('due_date');
    $lapsing = $award->ethicsRenewals->filter(fn ($e) => $e->expiry_date && Days::until($e->expiry_date) >= 0 && Days::until($e->expiry_date) <= 60)->sortBy('expiry_date')->first();
    $reasons = collect([
        $overdue->count() === 1 ? 'The ' . lcfirst($overdue->first()->title) . ' was due on ' . DonorLook::date($overdue->first()->due_date) . ' and has not been filed.' : null,
        $overdue->count() > 1 ? $overdue->count() . ' reports are overdue, the earliest due on ' . DonorLook::date($overdue->first()->due_date) . '.' : null,
        $burn > 110 ? 'Spending is at ' . $burn . '% of the allocated budget.' : null,
        $hKey !== 'offtrack' && $dueSoon->count() === 1 ? $dueSoon->first()->title . ' is due on ' . DonorLook::date($dueSoon->first()->due_date) . '.' : null,
        $hKey !== 'offtrack' && $dueSoon->count() > 1 ? $dueSoon->count() . ' deliverables are due by ' . DonorLook::date($dueSoon->last()->due_date) . '.' : null,
        $hKey === 'atrisk' && $burn > 90 && $burn <= 110 ? $burn . '% of the budget is spent with ' . (100 - $timeUsed) . '% of the time left.' : null,
        $lapsing ? 'The ethics approval ' . $lapsing->ethics_number . ' expires in ' . Days::until($lapsing->expiry_date) . ' days.' : null,
    ])->filter()->implode(' ');

    $risk = ['red' => 'High', 'yellow' => 'Medium'][$award->traffic_light] ?? 'Low';
    $readinessBand = ucfirst($readiness['band']);

    // Who acts: GMU edits and monitors, Finance records spending, the team files reports, GMU closes out.
    $closeout = $award->closeout;
    $buttons = collect();
    if ($ended && $user->can('manageCloseout', $award)) {
        $buttons->push(['primary', $closeout && $closeout->completedSteps() > 0 ? 'Continue closeout' : 'Start closeout', route('awards.closeout', $award), null, 'check']);
    }
    if ($may['update']) {
        $buttons->push(['secondary', 'Edit award', route('awards.edit', $award), null, 'pencil']);
    }
    if ($running && $user->can('manageMonitoring', $award)) {
        $buttons->push(['primary', 'Record a monitoring visit', null, 'visit', 'plus']);
    }
    if ($running && $user->can('manageBudget', $award)) {
        $buttons->push(['primary', 'Add expenditure', null, 'spend', 'plus']);
    }
    if ($running && $onTeam && $user->can('create', App\Models\Report::class)) {
        $buttons->push(['primary', 'Upload a report', route('reports.create', ['award_id' => $award->id]), null, 'upload']);
    }
    $primaryShown = false;
    $buttons = $buttons->map(function ($b) use (&$primaryShown) {
        if ($b[0] === 'primary') { $b[0] = $primaryShown ? 'secondary' : 'primary'; $primaryShown = true; }
        return $b;
    });
    $wait = match (true) {
        $award->status === 'completed' => 'This award closed' . ($closeout?->completed_at ? ' on ' . DonorLook::date($closeout->completed_at) : '') . '. It is read only and kept for audit.',
        $award->status === 'suspended' => 'GMU has suspended this award. Speak to GMU before spending against it or sending anything to the donor.',
        $award->status === 'terminated' => 'This award was terminated. It is read only and kept for audit.',
        $ended => 'The award ended on ' . DonorLook::date($award->end_date) . '. GMU is running closeout; you will be asked for any final reports.',
        default => 'GMU, Finance and the lead PI keep this award up to date. You can read everything on it.',
    };

    // Each card's add panel: open after a failed save of that panel.
    $panel = fn ($name, $extra = '') => "{ adding: " . (old('_form') === $name ? 'true' : 'false') . "$extra }";
    $opener = fn ($name) => "if (\$event.detail === '$name') { adding = true; \$nextTick(() => \$el.scrollIntoView({ behavior: 'smooth', block: 'start' })) }";
    $grid = 'grid gap-4 grid-cols-[repeat(auto-fit,minmax(min(420px,100%),1fr))]';

    $reportPill = fn ($r) => array_slice(DonorLook::reportStatus($r), 1);
    $deliverablePill = function ($c) {
        $d = Days::until($c->due_date);
        return match (true) {
            $c->status === 'submitted' => ['Done', 'ok'],
            $c->status === 'waived' => ['Waived', 'neutral'],
            $d < 0 => ['Overdue', 'danger'],
            $c->deliverable_type === 'ethics_renewal' && $d <= 60 => ['Renew within ' . $d . ' ' . Str::plural('day', $d), 'warn'],
            $d <= 14 => [$d === 0 ? 'Due today' : 'Due in ' . $d . ' ' . Str::plural('day', $d), 'warn'],
            default => ['Upcoming', 'neutral'],
        };
    };
@endphp

@section('title', $award->title)
@section('context', 'Donor funding · ' . ($onTeam ? 'My awards' : 'Awards') . ' · ' . $award->reference())
@section('band', DonorLook::band($user))

@section('content')
<header class="mb-[18px] flex flex-col gap-2">
    <div class="flex flex-wrap items-center gap-2">
        @if($running)<x-badge :tone="$hTone" dot>{{ $hLabel }}</x-badge>@endif
        <span class="font-mono text-xs text-muted-foreground">{{ $award->reference() }}</span>
        <x-badge :tone="$stTone" dot>{{ $stLabel }}</x-badge>
    </div>
    <div class="max-w-[820px]">
        <h1 class="text-[22px] font-semibold leading-[30px] tracking-tight">{{ $award->title }}</h1>
        <p class="text-[13.5px] text-muted-foreground">
            {{ collect([$award->donor?->name, 'contract ' . $award->contract_number, $award->reporting_frequency ? Str::of($award->reporting_frequency)->replace('_', '-')->ucfirst() . ' reporting' : null])->filter()->implode(' · ') }}
            @if($award->proposal)
                · from <a href="{{ route('proposals.show', $award->proposal) }}" class="text-primary hover:underline">{{ $award->proposal->reference() }}</a>
            @endif
            @if($award->signed_contract)
                · <a href="{{ route('awards.contract', $award) }}" class="text-primary hover:underline">Signed contract</a>
            @endif
        </p>
    </div>
</header>

@if($buttons->isNotEmpty())
    <div class="mb-[18px] flex flex-wrap gap-2">
        @foreach($buttons as [$kind, $label, $href, $form, $icon])
            @if($kind === 'primary')
                @if($href)
                    <a href="{{ $href }}" class="{{ $action }}"><x-icon :name="$icon" class="size-4" />{{ $label }}</a>
                @else
                    <button type="button" class="{{ $action }}" x-data x-on:click="$dispatch('open-form', '{{ $form }}')"><x-icon :name="$icon" class="size-4" />{{ $label }}</button>
                @endif
            @elseif($href)
                <x-button :href="$href" :icon="$icon">{{ $label }}</x-button>
            @else
                <x-button :icon="$icon" x-data x-on:click="$dispatch('open-form', '{{ $form }}')">{{ $label }}</x-button>
            @endif
        @endforeach
    </div>
@else
    <div role="status" class="mb-[18px] flex items-start gap-2.5 rounded-[10px] bg-gray-100 px-3.5 py-2.5 text-[13.5px] text-gray-700">
        <x-icon name="info" class="mt-0.5 size-4 shrink-0" />
        <span class="min-w-0 flex-1">{{ $wait }}</span>
        @if($closeout && $closeout->completedSteps() > 0)
            <a href="{{ route('awards.closeout', $award) }}" class="text-[13px] font-medium text-primary hover:underline">Closeout record</a>
        @endif
        @if($locked && $user->can('update', $award))
            <a href="{{ route('awards.edit', $award) }}" class="text-[13px] font-medium text-primary hover:underline">Edit award</a>
        @endif
    </div>
@endif

@if($running)
    @php
        $banner = [
            'ontrack'  => ['bg-ok-soft text-ok-ink', 'On track.', 'Reports are up to date, nothing is due in the next 14 days and spending is in line with the budget.'],
            'atrisk'   => ['bg-warn-soft text-warn-ink', 'At risk.', $reasons],
            'offtrack' => ['bg-danger-soft text-danger-ink', 'Off track.', $reasons],
        ][$hKey];
    @endphp
    <div role="status" class="mb-[18px] flex items-start gap-2.5 rounded-[10px] px-3.5 py-2.5 text-[13.5px] leading-5 {{ $banner[0] }}">
        <x-icon :name="$hKey === 'ontrack' ? 'check' : 'alert-triangle'" class="mt-0.5 size-4 shrink-0" />
        <span class="min-w-0 flex-1"><b class="font-semibold">{{ $banner[1] }}</b> {{ $banner[2] }}</span>
    </div>
@endif

{{-- Key figures. --}}
@php
    $tiles = [
        ['Total budget', $money($award->total_budget), $award->donor?->name ?? 'No donor', true, true],
        ['Spent', $money($spent), $burn . '% of budget · ' . $timeUsed . '% of time', true, false],
        ['Period', DonorLook::period($award->start_date, $award->end_date), $daysLeft < 0 ? 'Ended ' . abs($daysLeft) . ' ' . Str::plural('day', abs($daysLeft)) . ' ago' : ($monthsLeft >= 1 ? $monthsLeft . ' ' . Str::plural('month', $monthsLeft) . ' left' : $daysLeft . ' ' . Str::plural('day', $daysLeft) . ' left'), false, false],
        ['Lead PI', $lead?->name ?? 'Not set', $lead?->research_center ?? $lead?->department ?? '—', false, false],
        $running ? ['Compliance risk', $risk, $overdue->count() ? $overdue->count() . ' overdue ' . Str::plural('report', $overdue->count()) : ($dueSoon->count() ? $dueSoon->count() . ' due in 14 days' : 'Nothing overdue'), false, false] : ['Compliance risk', '—', $stLabel, false, false],
        ['Audit readiness', $readiness['score'] . ' of 100', $readinessBand, false, false],
    ];

@endphp
<div class="mb-4 grid gap-3 grid-cols-[repeat(auto-fit,minmax(180px,1fr))]">
    @foreach($tiles as [$label, $value, $note, $mono, $tint])
        <div class="flex min-w-0 flex-col gap-1 rounded-xl border px-4 py-3.5 {{ $tint ? 'border-violet-100 bg-violet-50' : 'border-border bg-muted' }}">
            <span class="text-[12.5px] text-muted-foreground">{{ $label }}</span>
            <span class="{{ $mono ? 'font-mono text-lg leading-7' : (mb_strlen($value) > 18 ? 'text-[15px] leading-7' : 'text-xl leading-7') }} font-semibold tracking-tight">{{ $value }}</span>
            <span class="text-[12.5px] text-muted-foreground">{{ $note }}</span>
        </div>
    @endforeach
</div>

<div class="flex flex-col gap-4">
    {{-- Budget by line. --}}
    <div x-data="{{ $panel('budget') }}">
        <x-card title="Budget by line" :description="'Allocated against spent, in ' . $cur" flush>
            @if($may['manageBudget'])
                <x-slot:actions><x-button variant="ghost" icon="plus" x-on:click="adding = ! adding">Add budget line</x-button></x-slot:actions>
            @endif
            @if($may['manageBudget'])
                <x-add-panel name="budget" :action="route('awards.budgets.store', $award)" submit="Add budget line">
                    <x-field label="Budget line" name="category" for="budget-category" required>
                        <input id="budget-category" name="category" class="input" value="{{ old('category') }}" placeholder="Personnel, equipment, travel…" required>
                    </x-field>
                    <x-field :label="'Allocated, ' . $cur" name="allocated_amount" for="budget-allocated" required>
                        <input id="budget-allocated" name="allocated_amount" type="number" step="0.01" min="0" class="input font-mono" value="{{ old('allocated_amount') }}" required>
                    </x-field>
                    <x-field label="Notes" name="notes" for="budget-notes" optional>
                        <input id="budget-notes" name="notes" class="input" value="{{ old('_form') === 'budget' ? old('notes') : '' }}">
                    </x-field>
                </x-add-panel>
            @endif
            @if($award->budgets->isEmpty())
                <x-empty icon="layers" title="No budget lines yet">Add the lines from the donor budget so spending can be tracked against them.</x-empty>
            @else
                <div class="overflow-x-auto">
                    <table class="data-table min-w-[640px]">
                        <thead><tr>
                            <th class="w-[30%]">Budget line</th>
                            <th class="text-right">Allocated</th>
                            <th class="text-right">Spent</th>
                            <th class="text-right">Remaining</th>
                            <th class="w-[22%]">Use</th>
                            @if($may['manageBudget'])<th class="w-10"><span class="sr-only">Remove</span></th>@endif
                        </tr></thead>
                        <tbody>
                            @foreach($award->budgets as $line)
                                @php $pct = $line->utilisation(); @endphp
                                <tr>
                                    <td class="font-medium">{{ Str::ucfirst($line->category) }}</td>
                                    <td class="num">{{ $num($line->allocated_amount) }}</td>
                                    <td class="num">{{ $num($line->spent_amount) }}</td>
                                    <td class="num text-muted-foreground">{{ $num($line->allocated_amount - $line->spent_amount) }}</td>
                                    <td>
                                        <div class="flex items-center gap-2.5">
                                            <x-meter :value="$pct" :tone="$pct > 100 ? 'danger' : ($pct >= 90 ? 'warn' : 'primary')" class="flex-1" :label="'Use of ' . $line->category" />
                                            <span class="w-10 text-right font-mono text-xs">{{ round($pct) }}%</span>
                                        </div>
                                    </td>
                                    @if($may['manageBudget'])
                                        <td class="text-right">
                                            <form method="POST" action="{{ route('awards.budgets.destroy', [$award, $line]) }}" x-data x-on:submit="if (! confirm('Remove the {{ e($line->category) }} line?')) $event.preventDefault()">
                                                @csrf @method('DELETE')
                                                <x-button type="submit" variant="ghost" size="icon-sm" icon="x" :aria-label="'Remove ' . $line->category" />
                                            </form>
                                        </td>
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot>
                            <tr class="bg-muted font-medium">
                                <td>Total, {{ $cur }}</td>
                                <td class="num">{{ $num($allocated) }}</td>
                                <td class="num">{{ $num($spent) }}</td>
                                <td class="num">{{ $num($allocated - $spent) }}</td>
                                <td>
                                    <div class="flex items-center gap-2.5">
                                        <x-meter :value="$burn" :tone="DonorLook::meterTone($hTone)" class="flex-1" label="Use of the whole budget" />
                                        <span class="w-10 text-right font-mono text-xs">{{ $burn }}%</span>
                                    </div>
                                </td>
                                @if($may['manageBudget'])<td></td>@endif
                            </tr>
                        </tfoot>
                    </table>
                </div>
            @endif
        </x-card>
    </div>

    {{-- Expenditure ledger. --}}
    @php $entries = $award->expenditures->sortByDesc('transaction_date')->values(); @endphp
    <div x-data="{{ $panel('spend', ', all: false') }}" x-on:open-form.window="{{ $opener('spend') }}" class="scroll-mt-4">
        <x-card title="Expenditure ledger" :description="$entries->isEmpty() ? 'The evidence behind what each line has spent' : 'Latest entries · ' . $entries->count() . ' in all'" flush>
            @if($may['manageBudget'])
                <x-slot:actions><x-button variant="ghost" icon="plus" x-on:click="adding = ! adding">Add expenditure</x-button></x-slot:actions>
            @endif
            @if($may['manageBudget'])
                <x-add-panel name="spend" :action="route('awards.expenditures.store', $award)" submit="Add expenditure">
                    <x-field label="Date" name="transaction_date" for="spend-date" required>
                        <input id="spend-date" type="date" name="transaction_date" class="input" max="{{ now()->toDateString() }}" value="{{ old('transaction_date') }}" required>
                    </x-field>
                    <x-field label="Budget line" name="award_budget_id" for="spend-line">
                        <select id="spend-line" name="award_budget_id" class="select">
                            <option value="">Not assigned to a line</option>
                            @foreach($award->budgets as $line)
                                <option value="{{ $line->id }}" @selected((string) old('award_budget_id') === (string) $line->id)>{{ Str::ucfirst($line->category) }}</option>
                            @endforeach
                        </select>
                    </x-field>
                    <x-field :label="'Amount, ' . $cur" name="amount" for="spend-amount" required>
                        <input id="spend-amount" name="amount" type="number" step="0.01" min="0.01" class="input font-mono" value="{{ old('_form') === 'spend' ? old('amount') : '' }}" required>
                    </x-field>
                    <x-field label="Description" name="description" for="spend-description" required class="sm:col-span-2">
                        <input id="spend-description" name="description" class="input" value="{{ old('description') }}" required>
                    </x-field>
                    <x-field label="Voucher" name="reference" for="spend-voucher" help="Traceable to the finance record">
                        <input id="spend-voucher" name="reference" class="input font-mono" value="{{ old('_form') === 'spend' ? old('reference') : '' }}" placeholder="PV-2026-0001">
                    </x-field>
                </x-add-panel>
            @endif
            @if($entries->isEmpty())
                <x-empty icon="file-text" title="Nothing recorded">Budget lines show what was spent; the ledger is the evidence behind it, entry by entry.</x-empty>
            @else
                <div class="overflow-x-auto">
                    <table class="data-table min-w-[720px]">
                        <thead><tr>
                            <th class="w-[14%]">Date</th>
                            <th class="w-[20%]">Budget line</th>
                            <th>Description</th>
                            <th class="w-[15%] text-right">Amount, {{ $cur }}</th>
                            <th class="w-[15%]">Voucher</th>
                            @if($may['manageBudget'])<th class="w-10"><span class="sr-only">Remove</span></th>@endif
                        </tr></thead>
                        <tbody>
                            @foreach($entries as $i => $entry)
                                <tr @if($i >= 8) x-cloak x-show="all" @endif>
                                    <td class="whitespace-nowrap">{{ DonorLook::date($entry->transaction_date) }}</td>
                                    <td>{{ $entry->budgetLine ? Str::ucfirst($entry->budgetLine->category) : 'Not assigned' }}</td>
                                    <td>{{ $entry->description }}</td>
                                    <td class="num">{{ $num($entry->amount) }}</td>
                                    <td>
                                        @if($entry->reference)
                                            <span class="font-mono text-xs text-gray-700">{{ $entry->reference }}</span>
                                        @else
                                            <x-badge tone="danger">No voucher</x-badge>
                                        @endif
                                    </td>
                                    @if($may['manageBudget'])
                                        <td class="text-right">
                                            <form method="POST" action="{{ route('awards.expenditures.destroy', [$award, $entry]) }}" x-data x-on:submit="if (! confirm('Remove this entry from the ledger?')) $event.preventDefault()">
                                                @csrf @method('DELETE')
                                                <x-button type="submit" variant="ghost" size="icon-sm" icon="x" aria-label="Remove this entry" />
                                            </form>
                                        </td>
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
            @if($entries->count() > 8)
                <x-slot:footer>
                    <button type="button" class="font-medium text-primary hover:underline" x-on:click="all = ! all" x-text="all ? 'Show the latest 8' : 'Show all {{ $entries->count() }} entries'">Show all {{ $entries->count() }} entries</button>
                </x-slot:footer>
            @endif
        </x-card>
    </div>

    <div class="{{ $grid }}">
        {{-- Reports: what is late or due in the next 90 days first, the whole schedule on request. --}}
        @php
            $schedule = $award->reports->sortBy('due_date')->values();
            $focus = $schedule->filter(fn ($r) => ! $r->sent_to_donor_on && $r->due_date && Days::until($r->due_date) <= 90)->take(6);
            if ($focus->count() < 3) {
                $focus = $focus->merge($schedule->filter(fn ($r) => ! $r->sent_to_donor_on && ! $focus->contains($r))->take(3 - $focus->count()));
            }
            $focusIds = $focus->pluck('id')->all();
        @endphp
        <div x-data="{ all: false }">
            <x-card title="Reports" :description="$schedule->isEmpty() ? null : ($schedule->count() > count($focusIds) ? 'Late or due soon · ' . $schedule->count() . ' in the schedule' : $schedule->count() . ' in the schedule')" flush class="h-full">
                @if(! $locked && $user->can('create', App\Models\Report::class))
                    <x-slot:actions><x-button variant="ghost" icon="plus" :href="route('reports.create', ['award_id' => $award->id])">Add report</x-button></x-slot:actions>
                @endif
                @if($schedule->isEmpty())
                    <x-empty icon="clipboard-list" title="No reports scheduled">The reporting schedule is made when the award is recorded, from its reporting frequency.</x-empty>
                @else
                    <div class="overflow-x-auto">
                        <table class="data-table min-w-[440px]">
                            <thead><tr><th>Report</th><th class="w-[30%]">Status</th><th class="w-[22%]">Sent to donor</th></tr></thead>
                            <tbody>
                                @foreach($schedule as $report)
                                    @php [$rLabel, $rTone] = $reportPill($report); @endphp
                                    <tr @unless(in_array($report->id, $focusIds, true)) x-cloak x-show="all" @endunless>
                                        <td>
                                            <div class="flex min-w-0 flex-col">
                                                <a href="{{ route('reports.show', $report) }}" class="font-medium text-foreground hover:text-primary">{{ $report->title }}</a>
                                                <span class="text-[12.5px] text-muted-foreground">{{ DonorLook::months($report->period_start, $report->period_end) }} · due {{ DonorLook::date($report->due_date) }}</span>
                                            </div>
                                        </td>
                                        <td><x-badge :tone="$rTone" dot>{{ $rLabel }}</x-badge></td>
                                        <td class="whitespace-nowrap {{ $report->sent_to_donor_on ? '' : 'text-muted-foreground' }}">{{ $report->sent_to_donor_on ? DonorLook::date($report->sent_to_donor_on) : 'Not sent' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
                @if($schedule->count() > count($focusIds))
                    <x-slot:footer>
                        <button type="button" class="font-medium text-primary hover:underline" x-on:click="all = ! all" x-text="all ? 'Show late and due soon only' : 'Show all {{ $schedule->count() }} reports'">Show all {{ $schedule->count() }} reports</button>
                    </x-slot:footer>
                @endif
            </x-card>
        </div>

        {{-- Compliance calendar. --}}
        <div x-data="{{ $panel('deliverable') }}">
            <x-card title="Compliance calendar" description="Deliverables other than reports" flush class="h-full">
                @if($may['manageCompliance'])
                    <x-slot:actions><x-button variant="ghost" icon="plus" x-on:click="adding = ! adding">Add deliverable</x-button></x-slot:actions>
                @endif
                @if($may['manageCompliance'])
                    <x-add-panel name="deliverable" :action="route('awards.compliance.store', $award)" submit="Add deliverable">
                        <x-field label="Deliverable" name="title" for="deliverable-title" required class="sm:col-span-2 xl:col-span-3">
                            <input id="deliverable-title" name="title" class="input" value="{{ old('_form') === 'deliverable' ? old('title') : '' }}" required>
                        </x-field>
                        <x-field label="Kind" name="deliverable_type" for="deliverable-type" required>
                            <select id="deliverable-type" name="deliverable_type" class="select">
                                @foreach(['technical_report' => 'Technical report', 'financial_report' => 'Financial report', 'ethics_renewal' => 'Ethics renewal', 'audit' => 'Audit', 'site_visit' => 'Site visit', 'other' => 'Other'] as $value => $label)
                                    <option value="{{ $value }}" @selected(old('deliverable_type') === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </x-field>
                        <x-field label="Due" name="due_date" for="deliverable-due" required>
                            <input id="deliverable-due" type="date" name="due_date" class="input" value="{{ old('_form') === 'deliverable' ? old('due_date') : '' }}" required>
                        </x-field>
                    </x-add-panel>
                @endif
                @if($award->complianceCalendar->isEmpty())
                    <x-empty icon="calendar" title="Nothing scheduled">Briefings, audits, site visits and ethics renewals the donor expects appear here.</x-empty>
                @else
                    <div class="overflow-x-auto">
                        <table class="data-table min-w-[420px]">
                            <thead><tr><th class="w-1/2">Deliverable</th><th>Due</th><th>Status</th>@if($may['manageCompliance'])<th class="w-24"><span class="sr-only">Mark done</span></th>@endif</tr></thead>
                            <tbody>
                                @foreach($award->complianceCalendar->sortBy('due_date') as $item)
                                    @php [$cLabel, $cTone] = $deliverablePill($item); @endphp
                                    <tr>
                                        <td class="font-medium">{{ $item->title }}</td>
                                        <td class="whitespace-nowrap">{{ DonorLook::date($item->due_date) }}</td>
                                        <td><x-badge :tone="$cTone" dot>{{ $cLabel }}</x-badge></td>
                                        @if($may['manageCompliance'])
                                            <td class="text-right">
                                                @if(! in_array($item->status, ['submitted', 'waived'], true))
                                                    <form method="POST" action="{{ route('awards.compliance.update', [$award, $item]) }}">
                                                        @csrf @method('PATCH')
                                                        <input type="hidden" name="status" value="submitted">
                                                        <x-button type="submit" variant="ghost" size="sm">Mark done</x-button>
                                                    </form>
                                                @endif
                                            </td>
                                        @endif
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-card>
        </div>
    </div>

    {{-- Sub-awards to partners. --}}
    <div x-data="{{ $panel('sub') }}">
        <x-card title="Sub-awards to partners" description="Money passed to partners; NIMR stays accountable to the donor for it" flush>
            @if($may['manageSubAwards'])
                <x-slot:actions><x-button variant="ghost" icon="plus" x-on:click="adding = ! adding">Add sub-award</x-button></x-slot:actions>
            @endif
            @if($may['manageSubAwards'])
                <x-add-panel name="sub" :action="route('awards.sub-awards.store', $award)" submit="Add sub-award" multipart>
                    <x-field label="Partner" name="partner_name" for="sub-partner" required>
                        <input id="sub-partner" name="partner_name" class="input" value="{{ old('partner_name') }}" required>
                    </x-field>
                    <x-field label="Kind of partner" name="partner_type" for="sub-type" required>
                        <select id="sub-type" name="partner_type" class="select">
                            @foreach(SubAward::PARTNER_TYPES as $value => $label)
                                <option value="{{ $value }}" @selected(old('partner_type') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </x-field>
                    <x-field label="Town or country" name="country" for="sub-country" optional>
                        <input id="sub-country" name="country" class="input" value="{{ old('country') }}">
                    </x-field>
                    <x-field :label="'Amount, ' . $cur" name="amount" for="sub-amount" required>
                        <input id="sub-amount" name="amount" type="number" step="0.01" min="0" class="input font-mono" value="{{ old('_form') === 'sub' ? old('amount') : '' }}" required>
                    </x-field>
                    <x-field :label="'Disbursed so far, ' . $cur" name="disbursed_amount" for="sub-disbursed" optional>
                        <input id="sub-disbursed" name="disbursed_amount" type="number" step="0.01" min="0" class="input font-mono" value="{{ old('disbursed_amount') }}">
                    </x-field>
                    <x-field label="Status" name="status" for="sub-status">
                        <select id="sub-status" name="status" class="select">
                            @foreach(['draft' => 'Draft', 'active' => 'Active', 'completed' => 'Completed', 'suspended' => 'Suspended'] as $value => $label)
                                <option value="{{ $value }}" @selected((old('_form') === 'sub' ? old('status') : 'active') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </x-field>
                    <x-field label="Start" name="start_date" for="sub-start" required>
                        <input id="sub-start" type="date" name="start_date" class="input" value="{{ old('_form') === 'sub' ? old('start_date') : '' }}" required>
                    </x-field>
                    <x-field label="End" name="end_date" for="sub-end" required>
                        <input id="sub-end" type="date" name="end_date" class="input" value="{{ old('_form') === 'sub' ? old('end_date') : '' }}" required>
                    </x-field>
                    <x-field label="Partner reports" name="reporting_frequency" for="sub-reporting">
                        <select id="sub-reporting" name="reporting_frequency" class="select">
                            @foreach(['quarterly' => 'Quarterly', 'monthly' => 'Monthly', 'semi_annual' => 'Every 6 months', 'annual' => 'Yearly'] as $value => $label)
                                <option value="{{ $value }}" @selected(old('_form') === 'sub' && old('reporting_frequency') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </x-field>
                    <x-field label="Due diligence done on" name="due_diligence_completed_on" for="sub-dd" optional>
                        <input id="sub-dd" type="date" name="due_diligence_completed_on" class="input" value="{{ old('due_diligence_completed_on') }}">
                    </x-field>
                    <x-field label="Signed agreement" name="agreement_file" for="sub-file" optional class="sm:col-span-2">
                        <input id="sub-file" type="file" name="agreement_file" class="input py-1">
                    </x-field>
                </x-add-panel>
            @endif
            @if($award->subAwards->isEmpty())
                <x-empty icon="building" title="No sub-awards">Money passed to a partner institution is recorded here, with its due diligence and agreement.</x-empty>
            @else
                <div class="overflow-x-auto">
                    <table class="data-table min-w-[820px]">
                        <thead><tr>
                            <th class="w-[26%]">Partner</th>
                            <th>Period</th>
                            <th>Due diligence</th>
                            <th>Agreement</th>
                            <th class="text-right">Disbursed, {{ $cur }}</th>
                            @if($may['manageSubAwards'])<th class="w-10"><span class="sr-only">Remove</span></th>@endif
                        </tr></thead>
                        <tbody>
                            @foreach($award->subAwards as $sub)
                                <tr>
                                    <td>
                                        <div class="flex min-w-0 flex-col">
                                            <span class="font-medium">{{ $sub->partner_name }}</span>
                                            <span class="text-[12.5px] text-muted-foreground">{{ collect([SubAward::PARTNER_TYPES[$sub->partner_type] ?? 'Sub-award', $sub->country])->filter()->implode(' · ') }}</span>
                                        </div>
                                    </td>
                                    <td class="whitespace-nowrap text-gray-700">{{ DonorLook::period($sub->start_date, $sub->end_date) }}</td>
                                    <td>
                                        @if($sub->due_diligence_completed_on)
                                            <x-badge tone="ok" dot>Done {{ $sub->due_diligence_completed_on->format('M Y') }}</x-badge>
                                        @elseif($sub->status === 'active')
                                            <x-badge tone="danger" dot>Not done</x-badge>
                                        @else
                                            <x-badge dot>Not yet</x-badge>
                                        @endif
                                    </td>
                                    <td>
                                        @if($sub->agreement_file)
                                            <a href="{{ route('awards.sub-awards.agreement', [$award, $sub]) }}" class="inline-flex items-center gap-1 text-primary hover:underline"><x-icon name="download" class="size-3.5" />Signed</a>
                                        @else
                                            <span class="text-muted-foreground">Not on file</span>
                                        @endif
                                    </td>
                                    <td class="num whitespace-nowrap">{{ $num($sub->disbursed_amount ?? 0) }} <span class="text-muted-foreground">of {{ $num($sub->amount) }}</span></td>
                                    @if($may['manageSubAwards'])
                                        <td class="text-right">
                                            <form method="POST" action="{{ route('awards.sub-awards.destroy', [$award, $sub]) }}" x-data x-on:submit="if (! confirm('Remove the sub-award to {{ e($sub->partner_name) }}?')) $event.preventDefault()">
                                                @csrf @method('DELETE')
                                                <x-button type="submit" variant="ghost" size="icon-sm" icon="x" :aria-label="'Remove ' . $sub->partner_name" />
                                            </form>
                                        </td>
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-card>
    </div>

    <div class="{{ $grid }}">
        {{-- Amendments and no-cost extensions. --}}
        <div x-data="{{ $panel('amendment') }}">
            <x-card title="Amendments and no-cost extensions" flush class="h-full">
                @if($may['update'])
                    <x-slot:actions><x-button variant="ghost" icon="plus" x-on:click="adding = ! adding">Record an amendment</x-button></x-slot:actions>
                @endif
                @if($may['update'])
                    <x-add-panel name="amendment" :action="route('awards.amendments.store', $award)" submit="Record amendment" multipart>
                        <x-field label="Change" name="type" for="amd-type" required>
                            <select id="amd-type" name="type" class="select">
                                @foreach(AwardAmendment::TYPES as $value => $label)
                                    <option value="{{ $value }}" @selected(old('type') === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </x-field>
                        <x-field label="New end date" name="new_end_date" for="amd-end" optional>
                            <input id="amd-end" type="date" name="new_end_date" class="input" value="{{ old('new_end_date') }}">
                        </x-field>
                        <x-field :label="'New total, ' . $cur" name="new_budget" for="amd-budget" optional>
                            <input id="amd-budget" type="number" step="0.01" min="0" name="new_budget" class="input font-mono" value="{{ old('new_budget') }}">
                        </x-field>
                        <x-field label="Why it was asked for" name="reason" for="amd-reason" required class="sm:col-span-2 xl:col-span-3">
                            <input id="amd-reason" name="reason" class="input" value="{{ old('reason') }}" required>
                        </x-field>
                        <x-field label="Donor reference" name="reference" for="amd-ref" optional>
                            <input id="amd-ref" name="reference" class="input font-mono" value="{{ old('_form') === 'amendment' ? old('reference') : '' }}">
                        </x-field>
                        <x-field label="Status" name="status" for="amd-status">
                            <select id="amd-status" name="status" class="select">
                                @foreach(['draft' => 'Draft', 'submitted' => 'With the donor', 'approved' => 'Approved by the donor', 'rejected' => 'Not approved'] as $value => $label)
                                    <option value="{{ $value }}" @selected(old('_form') === 'amendment' && old('status') === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </x-field>
                        <x-field label="Approved on" name="donor_approved_on" for="amd-approved" optional>
                            <input id="amd-approved" type="date" name="donor_approved_on" class="input" value="{{ old('donor_approved_on') }}">
                        </x-field>
                        <x-field label="Approval letter" name="approval_file" for="amd-file" optional class="sm:col-span-2">
                            <input id="amd-file" type="file" name="approval_file" class="input py-1">
                        </x-field>
                        <p class="help sm:col-span-2 xl:col-span-3">An approved amendment changes the award; an extension remakes the reporting schedule.</p>
                    </x-add-panel>
                @endif
                @if($award->amendments->isEmpty())
                    <x-empty icon="file-text" title="No amendments">Extensions, budget realignments and changes of scope appear here with the donor’s approval behind them.</x-empty>
                @else
                    <div class="overflow-x-auto">
                        <table class="data-table min-w-[480px]">
                            <thead><tr><th class="w-[44%]">Change</th><th>Donor reference</th><th>Approved</th><th>Letter</th></tr></thead>
                            <tbody>
                                @foreach($award->amendments as $amendment)
                                    @php
                                        $effect = collect([
                                            $amendment->new_end_date ? 'New end date ' . DonorLook::date($amendment->new_end_date) . ($amendment->previous_end_date ? ', was ' . DonorLook::date($amendment->previous_end_date) : '') : null,
                                            $amendment->new_budget !== null && $amendment->budgetDelta() ? 'New total ' . $money($amendment->new_budget) . ', was ' . $money($amendment->previous_budget) : null,
                                        ])->filter()->implode(' · ') ?: Str::limit($amendment->reason, 70);
                                    @endphp
                                    <tr>
                                        <td>
                                            <div class="flex min-w-0 flex-col">
                                                <span class="font-medium">{{ $amendment->typeName() }}</span>
                                                <span class="text-[12.5px] text-muted-foreground">{{ $effect }}</span>
                                            </div>
                                        </td>
                                        <td class="font-mono text-xs text-gray-700">{{ $amendment->reference ?: '—' }}</td>
                                        <td class="whitespace-nowrap">
                                            @if($amendment->status === 'approved')
                                                {{ DonorLook::date($amendment->donor_approved_on) }}
                                            @else
                                                <x-badge :tone="$amendment->status === 'rejected' ? 'danger' : ($amendment->status === 'submitted' ? 'warn' : 'neutral')" dot>{{ ['draft' => 'Draft', 'submitted' => 'With the donor', 'rejected' => 'Not approved'][$amendment->status] ?? Str::headline($amendment->status) }}</x-badge>
                                            @endif
                                        </td>
                                        <td>
                                            @if($amendment->approval_file)
                                                <a href="{{ route('awards.amendments.approval', [$award, $amendment]) }}" class="whitespace-nowrap text-primary hover:underline">Approval letter</a>
                                            @else
                                                <span class="text-muted-foreground">—</span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-card>
        </div>

        {{-- Ethics and protocols. --}}
        <div x-data="{{ $panel('ethics') }}">
            <x-card title="Ethics and protocols" flush class="h-full">
                @if($may['manageEthics'])
                    <x-slot:actions><x-button variant="ghost" icon="plus" x-on:click="adding = ! adding">Add protocol</x-button></x-slot:actions>
                @endif
                @if($may['manageEthics'])
                    <x-add-panel name="ethics" :action="route('awards.ethics.store', $award)" submit="Add protocol" multipart>
                        <input type="hidden" name="renewal_status" value="valid">
                        <x-field label="Protocol number" name="ethics_number" for="eth-number" required>
                            <input id="eth-number" name="ethics_number" class="input font-mono" value="{{ old('ethics_number') }}" required>
                        </x-field>
                        <x-field label="Issued by" name="issuing_body" for="eth-body" class="sm:col-span-1 xl:col-span-2">
                            <input id="eth-body" name="issuing_body" class="input" value="{{ old('issuing_body', 'National Health Research Ethics Committee') }}">
                        </x-field>
                        <x-field label="Expires" name="expiry_date" for="eth-expiry" required>
                            <input id="eth-expiry" type="date" name="expiry_date" class="input" value="{{ old('expiry_date') }}" required>
                        </x-field>
                        <x-field label="Certificate" name="certificate_file" for="eth-file" optional class="sm:col-span-1 xl:col-span-2">
                            <input id="eth-file" type="file" name="certificate_file" class="input py-1">
                        </x-field>
                    </x-add-panel>
                @endif
                @if($award->ethicsRenewals->isEmpty())
                    <x-empty icon="file-text" title="No protocol recorded">The ethics approval for this study goes here. An auditor will ask for it.</x-empty>
                @else
                    <div class="overflow-x-auto">
                        <table class="data-table min-w-[480px]">
                            <thead><tr><th class="w-[30%]">Protocol</th><th>Issued by</th><th>Expires</th><th>Certificate</th></tr></thead>
                            <tbody>
                                @foreach($award->ethicsRenewals->sortBy('expiry_date') as $renewal)
                                    @php $d = Days::until($renewal->expiry_date); @endphp
                                    <tr>
                                        <td class="font-mono text-xs">{{ $renewal->ethics_number }}</td>
                                        <td class="text-gray-700">{{ $renewal->issuing_body ?: '—' }}</td>
                                        <td class="whitespace-nowrap">
                                            @if($d < 0)
                                                <x-badge tone="danger" dot>Expired {{ DonorLook::date($renewal->expiry_date) }}</x-badge>
                                            @elseif($d <= 60)
                                                <x-badge tone="warn" dot>{{ DonorLook::date($renewal->expiry_date) }}</x-badge>
                                            @else
                                                {{ DonorLook::date($renewal->expiry_date) }}
                                            @endif
                                        </td>
                                        <td>
                                            @if($renewal->certificate_file)
                                                <a href="{{ route('awards.ethics.certificate', [$award, $renewal]) }}" class="text-primary hover:underline">Certificate</a>
                                            @else
                                                <span class="text-muted-foreground">—</span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-card>
        </div>
    </div>

    {{-- Monitoring visits. --}}
    <div x-data="{{ $panel('visit') }}" x-on:open-form.window="{{ $opener('visit') }}" class="scroll-mt-4">
        <x-card title="Monitoring visits">
            @if($may['manageMonitoring'])
                <x-slot:actions><x-button variant="ghost" icon="plus" x-on:click="adding = ! adding">Record a visit</x-button></x-slot:actions>
            @endif
            @if($may['manageMonitoring'])
                <x-add-panel name="visit" :action="route('awards.monitoring.store', $award)" submit="Record visit" class="-mx-5 -mt-5 mb-5">
                    <x-field label="Visit date" name="visit_date" for="visit-date" required>
                        <input id="visit-date" type="date" name="visit_date" class="input" max="{{ now()->toDateString() }}" value="{{ old('visit_date') }}" required>
                    </x-field>
                    <x-field label="Where" name="location" for="visit-location" optional class="sm:col-span-1 xl:col-span-2">
                        <input id="visit-location" name="location" class="input" value="{{ old('location') }}">
                    </x-field>
                    <x-field label="Findings" name="findings" for="visit-findings" required help="At least 20 characters" class="sm:col-span-2 xl:col-span-3">
                        <textarea id="visit-findings" name="findings" rows="3" class="textarea" required>{{ old('findings') }}</textarea>
                    </x-field>
                    <x-field label="Recommendations" name="recommendations" for="visit-recs" optional class="sm:col-span-2 xl:col-span-3">
                        <textarea id="visit-recs" name="recommendations" rows="2" class="textarea">{{ old('_form') === 'visit' ? old('recommendations') : '' }}</textarea>
                    </x-field>
                </x-add-panel>
            @endif
            @php $visits = $award->monitoringVisits->sortByDesc('visit_date')->values(); @endphp
            @if($visits->isEmpty())
                <p class="text-sm text-muted-foreground">No visits recorded yet. Each visit’s findings and recommendations are kept here for the donor and the auditors.</p>
            @else
                <ol class="m-0 list-none p-0">
                    @foreach($visits as $visit)
                        <li class="relative flex gap-3 {{ $loop->last ? '' : 'pb-3.5' }}">
                            @unless($loop->last)<span class="absolute -bottom-1.5 left-1.5 top-[18px] w-0.5 bg-gray-200" aria-hidden="true"></span>@endunless
                            <span class="mt-[3px] size-3.5 shrink-0 rounded-full border-2 border-primary bg-primary" aria-hidden="true"></span>
                            <div class="flex min-w-0 flex-1 flex-col">
                                <span class="text-sm font-medium">{{ DonorLook::date($visit->visit_date) }}@if($visit->location) · {{ $visit->location }}@endif</span>
                                <span class="text-[13.5px] leading-5 text-gray-700">Findings: {{ $visit->findings }}@if($visit->recommendations) Recommendation: {{ $visit->recommendations }}@endif</span>
                                @if($visit->report_file)
                                    <a href="{{ route('awards.monitoring.report', [$award, $visit]) }}" class="mt-0.5 text-[13px] text-primary hover:underline">Visit report</a>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ol>
            @endif
        </x-card>
    </div>
</div>
@endsection
