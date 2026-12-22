{{-- The reports their awards owe the donor, each with its due date as a block: red once it is late, grey once it is sent. --}}
@php use App\Support\DonorLook; @endphp
<x-staff-list :title="$title" :description="$counts['overdue'] ? $counts['overdue'] . ($counts['overdue'] === 1 ? ' is' : ' are') . ' overdue. Send what is late to GMU first.' : ($counts['due'] ? $counts['due'] . ' due in the next 30 days' : 'Reports owed to donors for the awards you lead')"
    :tabs="collect($tabs)->mapWithKeys(fn ($tab, $key) => [$here($key ?: null) => $tab])->all()" :active="$here($view ?: null)"
    :action="route('reports.index')" :keep="['view' => $view, 'award_id' => request('award_id')]" placeholder="Report, award or donor" :total="$counts['all']">
    @if($reports->isEmpty())
        <x-staff-empty icon="clipboard-list" :title="$searching ? 'No reports match' : 'No reports due'">
            @if($searching) Nothing matches these filters. <a href="{{ route('reports.index') }}" class="font-medium text-primary hover:underline">Show all reports</a>
            @else Reports appear here once GMU records an award you lead. Each one comes from the award’s reporting schedule, with its due date and period. @endif
        </x-staff-empty>
    @else
        <ul class="overflow-hidden rounded-[18px] border border-border bg-card shadow-lift">
            @foreach($reports as $report)
                @php [$key, $sLabel, $sTone] = DonorLook::reportStatus($report); @endphp
                <li class="{{ $loop->last ? '' : 'border-b border-gray-100' }}">
                    <a href="{{ route('reports.show', $report) }}" class="group flex items-center gap-4 px-5 py-4 hover:bg-muted">
                        <x-date-block :date="$report->due_date" :tone="$key === 'overdue' ? 'danger' : (in_array($key, ['sent', 'ready'], true) ? 'grey' : 'blue')" />
                        <span class="min-w-0 flex-1 leading-snug">
                            <b class="block text-[15px] font-semibold group-hover:text-primary">{{ $report->title }}</b>
                            <span class="mt-0.5 block text-[13px] text-muted-foreground">{{ collect([DonorLook::reportType($report->report_type), DonorLook::months($report->period_start, $report->period_end), $report->award?->donor?->acronym ?: $report->award?->donor?->name])->filter()->implode(' · ') }}</span>
                            @if($report->sent_to_donor_on)<span class="mt-0.5 block text-[12.5px] text-muted-foreground">Sent on {{ DonorLook::date($report->sent_to_donor_on) }}</span>@endif
                        </span>
                        <x-badge :tone="$sTone" dot>{{ $sLabel }}</x-badge>
                        <x-icon name="arrow-right" class="size-4 shrink-0 text-subtle max-sm:hidden" />
                    </a>
                </li>
            @endforeach
        </ul>
        @if($reports->hasPages())<div class="mt-5">{{ $reports->links() }}</div>@endif
    @endif
</x-staff-list>
