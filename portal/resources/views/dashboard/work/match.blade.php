{{--
    Picking reviewers: the note's two places, and the people who can fill them with how many
    reviews each already has, least busy first. When a reviewer has left the note, it first says who,
    why and when. Two piles open here: Pick reviewers and Replace a reviewer. Press a person and they take the next free place.
    Expects $pile, $days. data: DeskWork::match().
--}}
@php
    use App\Services\SeedGrant\Workflow as W;
    use App\Support\RoleLook;
@endphp
<div x-data="{ at: 0 }" class="flex flex-1 flex-col">
    @include('dashboard.work.rail', ['rows' => $pile['rows']])
    @foreach($pile['rows'] as $i => $row)
        @php $a = $row['model']; ['slots' => $slots, 'empty' => $empty, 'pool' => $pool, 'left' => $left, 'round' => $round] = $pile['data'][$i]; @endphp
        <form method="POST" action="{{ route('seed.submissions.send-to-reviewers', $a) }}" x-show="at === {{ $i }}" @if($i) x-cloak @endif class="flex flex-1 flex-col gap-5 px-6 py-5"
              x-data="{ empty: @js($empty), pick: @js(array_fill_keys($empty, null)), names: @js($pool->pluck('name', 'id')),
                        place(id) { return this.empty.find(l => this.pick[l] === id) ?? null },
                        tap(id) { const mine = this.place(id); if (mine) { this.pick[mine] = null; return } const free = this.empty.find(l => ! this.pick[l]); if (free) this.pick[free] = id },
                        get ready() { return this.empty.every(l => this.pick[l]) } }">
            @csrf
            <input type="hidden" name="from" value="desk">
            @include('dashboard.work.heading')
            @if($left->isNotEmpty())
            <div class="grid gap-3 {{ $left->count() > 1 ? 'sm:grid-cols-2' : '' }}">
            @foreach($left as $label => $gone)
                <div class="flex items-start gap-3.5 rounded-2xl border border-warn-line bg-warn-soft px-4 py-3.5">
                    <span class="grid size-9 shrink-0 place-items-center rounded-full bg-white text-[12.5px] font-semibold text-warn-ink" aria-hidden="true">{{ RoleLook::initials((string) $gone->reviewer?->name) }}</span>
                    <div class="min-w-0 flex-1">
                        <p class="text-[14.5px] font-semibold">{{ $gone->reviewer?->name ?? 'Former user' }} {{ $gone->leftBecause() }}</p>
                        @if($gone->declined_at)<p class="mt-0.5 text-pretty text-[14px] leading-relaxed text-gray-800">{{ $gone->decline_note ? '“' . $gone->decline_note . '”' : 'No reason given.' }}</p>@endif
                        <p class="mt-1 text-[12.5px] text-muted-foreground">Was Reviewer {{ $label }}, until {{ $gone->removed_at->format('j M Y H:i') }}</p>
                    </div>
                </div>
            @endforeach
            </div>
            @endif
            <div class="grid gap-3 sm:grid-cols-2">
                @foreach($slots as $label => $slot)
                    @if($slot)
                        <div class="flex min-h-[64px] items-center gap-3 rounded-2xl bg-gray-100 px-4 py-3">
                            <span class="grid size-9 shrink-0 place-items-center rounded-full bg-gray-300 text-[14px] font-semibold text-gray-800">{{ $label }}</span>
                            <div class="min-w-0"><p class="truncate text-[14.5px] font-semibold">{{ $slot->reviewer?->name }}</p><p class="text-[12.5px] text-muted-foreground">{{ $slot->submittedIn($round) ? 'Review is in' : ($slot->due_at ? ($slot->timeIsUp() ? 'Still has it; time ended ' : 'Has it until ') . $slot->due_at->format('j M Y H:i') : 'Already has it') }}</p></div>
                        </div>
                    @else
                        <button type="button" x-on:click="pick['{{ $label }}'] = null" class="flex min-h-[64px] items-center gap-3 rounded-2xl border-2 px-4 py-3 text-left transition-colors"
                                :class="pick['{{ $label }}'] ? 'border-office bg-office text-white' : 'border-dashed border-office-line/50 bg-office-soft'">
                            <span class="grid size-9 shrink-0 place-items-center rounded-full bg-white text-[14px] font-semibold text-office">{{ $label }}</span>
                            <span class="min-w-0 flex-1"><span class="block truncate text-[14.5px] font-semibold" x-text="names[pick['{{ $label }}']] ?? 'Reviewer {{ $label }}'">Reviewer {{ $label }}</span>
                                <span class="block text-[12.5px] opacity-80" x-text="pick['{{ $label }}'] ? 'Press to clear' : 'Pick someone below'">Pick someone below</span></span>
                        </button>
                        <input type="hidden" name="reviewers[{{ $label }}]" :value="pick['{{ $label }}'] ?? ''">
                    @endif
                @endforeach
            </div>
            @if($pool->isEmpty())
                <p class="rounded-2xl bg-muted px-5 py-6 text-[13.5px] text-muted-foreground">Nobody can review this note yet. Give someone the Reviewer role on <a href="{{ route('admin.users.index') }}" class="font-medium text-primary hover:underline">People and roles</a>.</p>
            @else
                <ul class="grid gap-2 sm:grid-cols-2">
                    @foreach($pool as $p)
                        @php $edge = match ($p['flag']['tone'] ?? null) { 'danger' => 'border-danger-line bg-danger-soft', null => 'border-border hover:border-office-line', default => 'border-warn-line bg-warn-soft' }; @endphp
                        <li><button type="button" x-on:click="tap({{ $p['id'] }})" :aria-pressed="!! place({{ $p['id'] }})" :disabled="ready && ! place({{ $p['id'] }})"
                                    class="flex h-full w-full items-center gap-3 rounded-xl border px-3 py-2.5 text-left transition-colors disabled:opacity-45"
                                    :class="place({{ $p['id'] }}) ? 'border-office bg-office-soft' : '{{ $edge }}'">
                            <span class="grid size-9 shrink-0 place-items-center rounded-full text-[12.5px] font-semibold" :class="place({{ $p['id'] }}) ? 'bg-office text-white' : 'bg-gray-100 text-gray-700'" x-text="place({{ $p['id'] }}) ?? @js(RoleLook::initials($p['name']))">{{ RoleLook::initials($p['name']) }}</span>
                            <span class="min-w-0 flex-1 leading-snug">
                                <span class="block truncate text-[14px] font-medium">{{ $p['name'] }}</span>
                                <span class="block truncate text-[12.5px] text-muted-foreground">{{ $p['centre'] ?: $p['about'] }}</span>
                                @if($p['flag'])<span class="mt-0.5 block text-[12px] {{ $p['flag']['tone'] === 'danger' ? 'text-danger-ink' : 'text-warn-ink' }}">{{ $p['flag']['text'] }}</span>@endif
                                @if($p['declined'])<span class="mt-0.5 block text-[12px] text-warn-ink">Said they cannot review this note</span>@endif
                                @if($p['ranOut'])<span class="mt-0.5 block text-[12px] text-warn-ink">Ran out of time on this note before</span>@endif
                            </span>
                            <span class="shrink-0 text-right"><span class="block text-[12.5px] font-medium tabular-nums">{{ $p['open'] ? $p['open'] . ' open' : 'Free' }}</span>
                                <span class="mt-1 flex h-2 justify-end gap-0.5" aria-hidden="true">@for($n = 0; $n < min(18, $p['open']); $n++)<span class="w-1 rounded-sm bg-emerald-600"></span>@endfor</span></span>
                        </button></li>
                    @endforeach
                </ul>
            @endif
            <div class="mt-auto flex flex-wrap items-center gap-x-4 gap-y-2">
                <button type="submit" :disabled="! ready" class="inline-flex h-11 items-center gap-2 rounded-xl bg-office px-5 text-[14px] font-semibold text-white hover:bg-office-deep disabled:cursor-not-allowed disabled:opacity-40"><x-icon name="send" class="size-4" />{{ count($empty) === 2 ? 'Send to both' : 'Send to Reviewer ' . ($empty[0] ?? '') }}</button>
                <span class="text-[13px] text-muted-foreground">Sending tells them at once, and their {{ W::REVIEW_HOURS }} hours start.</span>
            </div>
        </form>
    @endforeach
</div>
