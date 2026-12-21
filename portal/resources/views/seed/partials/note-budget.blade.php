{{-- A concept note's budget: how the total splits, then each line with its share. Expects $application. --}}
@php $lines = $application->budgetLines('concept'); @endphp
@if($lines->isNotEmpty())
    @php
        $sum = max(1, $application->budgetTotal('concept'));
        $lineHues = ['bg-sky-500', 'bg-violet-500', 'bg-blue-600', 'bg-pink-500', 'bg-indigo-500', 'bg-fuchsia-500'];
    @endphp
    {{-- How the total splits, line by line. --}}
    <div class="flex h-2.5 overflow-hidden rounded-full bg-muted" aria-hidden="true">
        @foreach($lines as $line)
            <span class="{{ $lineHues[$loop->index % count($lineHues)] }} h-full" style="width: {{ round($line->total() / $sum * 100, 2) }}%"></span>
        @endforeach
    </div>
    <div class="overflow-hidden rounded-xl border border-border">
        <table class="w-full text-[13.5px]">
            <caption class="sr-only">Budget lines, with each line's share of the total</caption>
            <thead class="bg-muted text-[12px] text-muted-foreground">
                <tr>
                    <th scope="col" class="py-2.5 pl-4 pr-3 text-left font-medium">Item</th>
                    <th scope="col" class="whitespace-nowrap py-2.5 pr-3 text-right font-medium">TZS</th>
                    <th scope="col" class="whitespace-nowrap py-2.5 pr-4 text-left font-medium">Share</th>
                </tr>
            </thead>
            <tbody>
                @foreach($lines as $line)
                    @php $share = $line->total() / $sum * 100; $lineHue = $lineHues[$loop->index % count($lineHues)]; @endphp
                    <tr class="border-t border-gray-100 even:bg-muted/40">
                        <td class="py-3 pl-4 pr-3"><span class="flex items-center gap-2"><span class="size-2.5 shrink-0 rounded-sm {{ $lineHue }}" aria-hidden="true"></span>{{ $line->item }}</span></td>
                        <td class="whitespace-nowrap py-3 pr-3 text-right font-mono font-medium tabular-nums">{{ number_format($line->total()) }}</td>
                        <td class="py-3 pr-4">
                            <span class="flex items-center gap-2.5">
                                <span class="h-1.5 w-14 overflow-hidden rounded-full bg-muted lg:w-20"><span class="block h-full rounded-full {{ $lineHue }}" style="width: {{ round($share, 2) }}%"></span></span>
                                <span class="w-10 text-right font-mono text-[12px] tabular-nums text-gray-600">{{ number_format($share, 0) }}%</span>
                            </span>
                        </td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr class="border-t border-pink-200 bg-pink-50">
                    <th scope="row" class="py-3 pl-4 pr-3 text-left font-semibold text-pink-900">Total requested</th>
                    <td class="whitespace-nowrap py-3 pr-3 text-right font-mono font-semibold tabular-nums text-pink-700">{{ number_format($application->budgetTotal('concept')) }}</td>
                    <td></td>
                </tr>
            </tfoot>
        </table>
    </div>
@else
    <p class="text-[13px] italic text-muted-foreground">No budget lines.</p>
@endif
