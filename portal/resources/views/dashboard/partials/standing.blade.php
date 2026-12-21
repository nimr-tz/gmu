{{--
    Where every application stands: a row for each running call, the number at each of the eight
    steps in the call's own hue and, in amber beneath it, how many of those wait on GMU.
    Part of dashboard/index. Expects $standing (GmuDesk::standing()).
--}}
@php
    $m = fn ($n) => $n >= 1e6 ? rtrim(rtrim(number_format($n / 1e6, 1), '0'), '.') . 'M' : number_format($n);
@endphp
<section class="overflow-hidden rounded-[18px] border border-border bg-card" aria-labelledby="standing-title">
    <header class="px-6 pb-1 pt-5">
        <h2 id="standing-title" class="text-[17px] font-semibold tracking-[-0.015em]">Where every application stands</h2><p class="mt-0.5 text-[13px] text-muted-foreground">How many are at each step, call by call</p>
    </header>
    <div class="overflow-x-auto px-6 pb-5">
        <table class="w-full min-w-[900px] table-fixed border-collapse text-left">
            <thead><tr class="text-[12.5px] font-medium text-muted-foreground">
                <th class="w-[23%] pb-2 pt-3 font-medium"><span class="sr-only">Call</span></th>
                @foreach($standing->first()['steps'] as $i => $step)<th class="px-1 pb-2 pt-3 text-center align-bottom font-medium leading-tight">{{ $i === 0 ? 'Being written' : $step['label'] }}</th>@endforeach
                <th class="w-[16%] pb-2 pl-5 pt-3 align-bottom font-medium leading-tight">Funds approved</th>
            </tr></thead>
            <tbody>
                @foreach($standing as $row)
                    @php $call = $row['call']; $share = $call->envelope ? min(100, $row['approved'] / $call->envelope * 100) : 0; @endphp
                    <tr class="border-t border-border {{ $call->tintClass() }}">
                        <th scope="row" class="py-4 pr-5 align-middle font-normal">
                            <span class="rounded-md bg-tint-chip px-1.5 py-0.5 font-mono text-xs font-medium text-tint-ink">{{ $call->code }}</span>
                            <a href="{{ route('seed.submissions.index', ['call' => $call->id]) }}" class="mt-1.5 line-clamp-2 text-[14px] font-semibold leading-snug hover:underline">{{ $call->title }}</a>
                            <span class="mt-1 block text-[12.5px] text-muted-foreground">{{ $call->status === 'open' ? ($call->acceptingConceptNotes() && $call->concept_deadline ? 'Notes close ' . $call->concept_deadline->format('j M Y') : 'Open') : 'Closed to new notes' }}{{ $row['closed'] ? ' · ' . $row['closed'] . ' not taken forward' : '' }}</span>
                        </th>
                        @foreach($row['steps'] as $step)
                            <td class="px-[3px] py-4 align-top">
                                <p class="grid h-[52px] place-items-center rounded-[10px] text-[20px] font-semibold tabular-nums tracking-[-0.02em] {{ $step['count'] ? 'bg-tint-chip text-tint-ink' : 'bg-muted text-gray-400' }}">{{ $step['count'] }}</p>
                                @if($step['gmu'])<p class="mt-1.5 whitespace-nowrap text-center text-[12px] font-semibold text-warn-ink">{{ $step['gmu'] }} for GMU</p>@endif
                            </td>
                        @endforeach
                        <td class="py-4 pl-5 align-middle">
                            <p class="text-[17px] font-semibold tabular-nums tracking-[-0.02em]">{{ $m($row['approved']) }}</p>
                            <x-meter :value="$share" tone="tint" class="mt-1.5" label="Funds approved" />
                            <p class="mt-1.5 text-[12.5px] text-muted-foreground">{{ $call->envelope ? 'of TZS ' . $m($call->envelope) : 'No funds set on the call' }}</p>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</section>
