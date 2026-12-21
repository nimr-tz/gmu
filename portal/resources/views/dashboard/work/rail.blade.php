{{--
    The notes waiting in a pile, as a row of tiles: its number, and how many days it has waited.
    Picking one brings it up below. Sits inside an x-data with at (the one shown). Expects $rows, $days.
--}}
@if($rows->count() > 1)
    <div class="flex items-center gap-2 border-b border-border px-6 py-3">
        <div class="flex min-w-0 flex-1 gap-1.5 overflow-x-auto pb-0.5 [scrollbar-width:none]" role="group" aria-label="Notes waiting">
            @foreach($rows as $i => $row)
                <button type="button" x-on:click="at = {{ $i }}" :aria-pressed="at === {{ $i }}" title="{{ $row['title'] }}"
                        class="{{ $row['call']->tintClass() }} min-w-[46px] max-w-[72px] flex-1 rounded-[10px] py-1.5 text-center leading-tight transition-colors"
                        :class="at === {{ $i }} ? 'bg-office text-white' : 'bg-tint-chip text-tint-ink hover:bg-tint-line'">
                    <span class="block font-mono text-[13.5px] font-semibold">{{ Str::afterLast($row['reference'], '-') }}</span>
                    <span class="block text-[11.5px]">{{ $days($row) ? $days($row) . ' ' . str('day')->plural($days($row)) : 'today' }}</span>
                </button>
            @endforeach
        </div>
        <div class="flex shrink-0 gap-1">
            <button type="button" x-on:click="at = Math.max(0, at - 1)" :disabled="at === 0" class="grid size-9 place-items-center rounded-lg text-gray-700 hover:bg-office-soft disabled:opacity-30" aria-label="Previous"><x-icon name="chevron-left" class="size-4" /></button>
            <button type="button" x-on:click="at = Math.min({{ $rows->count() - 1 }}, at + 1)" :disabled="at === {{ $rows->count() - 1 }}" class="grid size-9 place-items-center rounded-lg text-gray-700 hover:bg-office-soft disabled:opacity-30" aria-label="Next"><x-icon name="chevron-right" class="size-4" /></button>
        </div>
    </div>
@endif
