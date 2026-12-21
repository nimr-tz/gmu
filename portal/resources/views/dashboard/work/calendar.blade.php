{{--
    Reports to donors on each award's own calendar: a column for each reporting period, a row for
    each kind of report. What waits on GMU stands out; picking it shows what to do about it.
    Expects $pile. data: DeskWork::calendar().
--}}
@php
    use App\Support\Days;
    use App\Support\DonorLook;
    $mine = $pile['rows']->keyBy(fn ($row) => $row['model']->id);
    $press = 'inline-flex h-10 items-center gap-2 rounded-xl bg-office px-4 text-[13.5px] font-semibold text-white hover:bg-office-deep';
@endphp
<div class="flex flex-1 flex-col" x-data="{ at: {{ $mine->keys()->first() }} }">
    <div class="flex flex-col gap-7 px-6 py-5">
        @foreach($pile['data'] as $c)
            <section>
                <div class="flex flex-wrap items-baseline justify-between gap-x-6 gap-y-1">
                    <h3 class="min-w-0 text-[15px] font-semibold leading-snug">{{ $c['award']->title }}</h3>
                    <p class="text-[13px] text-muted-foreground"><b class="font-semibold text-foreground">{{ $c['count'] }}</b> of {{ $c['periods']->flatten(1)->count() }} reports wait here</p>
                </div>
                <p class="mt-0.5 text-[13px] text-muted-foreground">{{ $c['award']->reference() }} · {{ $c['award']->donor?->name ?? 'No donor' }}</p>
                <div class="mt-3 overflow-x-auto pb-1">
                    <table class="w-full border-separate border-spacing-1 text-center">
                        {{-- The year each reporting period starts in --}}
                        <thead><tr><td></td>@foreach($c['periods']->groupBy(fn ($p) => ($p->first()->period_start ?? $p->first()->due_date)?->format('Y')) as $year => $in)<th scope="colgroup" colspan="{{ $in->count() }}" class="border-b border-border pb-1 text-left text-[12.5px] font-medium text-muted-foreground">{{ $year }}</th>@endforeach</tr></thead>
                        <tbody>
                            @foreach($c['types'] as $type)
                                <tr><th scope="row" class="w-[84px] pr-2 text-left text-[13px] font-medium">{{ DonorLook::reportType($type) }}</th>
                                    @foreach($c['periods'] as $period)
                                        <td class="min-w-[44px] p-0">
                                            @foreach($period->where('report_type', $type) as $r)
                                                @php
                                                    $sent = $r->sent_to_donor_on !== null;
                                                    $wait = ! $sent && Days::isPast($r->due_date) ? 'bg-danger-soft text-danger-ink hover:bg-danger-line' : 'bg-warn-soft text-warn-ink hover:bg-warn-line';
                                                    $day = $r->due_date?->format('j'); $month = $r->due_date?->format('M');
                                                @endphp
                                                @if($mine->has($r->id))
                                                    <button type="button" x-on:click="at = {{ $r->id }}" :aria-pressed="at === {{ $r->id }}" title="{{ $r->title }}, due {{ DonorLook::date($r->due_date) }}"
                                                            class="h-11 w-full rounded-lg text-[12px] font-semibold leading-tight transition-colors" :class="at === {{ $r->id }} ? 'bg-office text-white' : '{{ $wait }}'">{{ $day }}<span class="block text-[11px] font-medium">{{ $month }}</span></button>
                                                @else
                                                    <span class="grid h-11 place-items-center rounded-lg text-[12px] leading-tight {{ $sent ? 'bg-pass-soft text-pass-ink' : 'bg-gray-100 text-gray-500' }}" title="{{ $r->title }}: {{ DonorLook::reportStatus($r)[1] }}, due {{ DonorLook::date($r->due_date) }}">@if($sent)<x-icon name="check" class="size-4" />@else<span>{{ $day }}<span class="block text-[11px]">{{ $month }}</span></span>@endif</span>
                                                @endif
                                            @endforeach
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @endforeach
        <p class="flex flex-wrap gap-x-5 gap-y-1 text-[12.5px] text-gray-700">
            <span class="flex items-center gap-1.5"><span class="size-3 rounded-[3px] bg-danger-soft ring-1 ring-inset ring-danger-line"></span>Late</span>
            @if($mine->contains(fn ($row) => ! $row['late']))<span class="flex items-center gap-1.5"><span class="size-3 rounded-[3px] bg-warn-soft ring-1 ring-inset ring-warn-line"></span>Waiting, in time</span>@endif
            @if($pile['data']->contains(fn ($c) => $c['periods']->flatten(1)->contains(fn ($r) => $r->sent_to_donor_on !== null)))<span class="flex items-center gap-1.5"><span class="size-3 rounded-[3px] bg-pass-soft ring-1 ring-inset ring-pass-line"></span>Sent</span>@endif
            <span class="flex items-center gap-1.5"><span class="size-3 rounded-[3px] bg-gray-100 ring-1 ring-inset ring-gray-300"></span>Elsewhere, or still to come</span>
        </p>
    </div>
    <div class="mt-auto border-t border-border bg-office-soft px-6 py-5">
        @foreach($mine as $id => $row)
            @php $r = $row['model']; $lead = $r->award?->proposal?->leadPi; $over = Days::overdueBy($r->due_date); @endphp
            <div x-show="at === {{ $id }}" @if(! $loop->first) x-cloak @endif class="flex flex-wrap items-end justify-between gap-x-8 gap-y-4">
                <div class="min-w-0 flex-1 basis-[280px]">
                    <h4 class="text-[17px] font-semibold leading-snug tracking-[-0.015em]"><a href="{{ $row['url'] }}" class="hover:underline">{{ $row['title'] }}</a></h4>
                    <p class="mt-1 text-[13.5px] text-gray-700">{{ $r->award?->reference() }} · covers {{ DonorLook::months($r->period_start, $r->period_end) }}</p>
                    <p class="mt-1 text-[13.5px] {{ $row['late'] ? 'font-medium text-danger-ink' : 'text-gray-700' }}">{{ $row['late'] ? $over . ' ' . str('day')->plural($over) . ' late, due ' : 'Due ' }}{{ DonorLook::date($r->due_date) }}</p>
                </div>
                @if($pile['key'] === 'send' && auth()->user()->can('update', $r))
                    <form method="POST" action="{{ route('reports.update', $r) }}" class="flex flex-wrap items-end gap-2">
                        @csrf @method('PUT')
                        @foreach(['from' => 'desk', 'report_type' => $r->report_type, 'title' => $r->title, 'due_date' => $r->due_date?->toDateString(), 'status' => 'approved'] as $name => $value)<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endforeach
                        <label class="flex flex-col gap-1 text-[12.5px] text-gray-700">Sent to the donor on<input type="date" name="sent_to_donor_on" value="{{ now()->toDateString() }}" max="{{ now()->toDateString() }}" required class="input h-10 w-[160px] bg-card"></label>
                        <button type="submit" class="{{ $press }}"><x-icon name="check" class="size-4" />Record as sent</button>
                    </form>
                @elseif($pile['key'] === 'chase')
                    <div class="flex flex-wrap items-center gap-2">
                        @if($lead?->email)<a href="mailto:{{ $lead->email }}?subject={{ rawurlencode($row['title'] . ', ' . $r->award->reference()) }}" class="{{ $press }}"><x-icon name="mail" class="size-4" />Email {{ $lead->name }}</a>@endif
                        <a href="{{ $row['url'] }}" class="inline-flex h-10 items-center rounded-xl bg-card px-4 text-[13.5px] font-medium ring-1 ring-inset ring-gray-300 hover:bg-gray-100">Open the report</a>
                    </div>
                @else
                    <a href="{{ $row['url'] }}" class="{{ $press }}">Read the report<x-icon name="arrow-right" class="size-4" /></a>
                @endif
            </div>
        @endforeach
    </div>
</div>
