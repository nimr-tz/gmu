{{--
    Full proposals to send for scoring: each with its places on the review panel, filled and free.
    Expects $pile.
--}}
@php
    use App\Services\SeedGrant\Workflow as W;
    use App\Support\RoleLook;
    use App\Support\SeedGrant as S;
@endphp
<div class="grid flex-1 content-start gap-4 bg-muted p-5 {{ $pile['rows']->count() > 1 ? 'xl:grid-cols-2' : '' }}">
    @foreach($pile['rows'] as $row)
        @php
            $a = $row['model']; $on = $a->activeAssignments(); $free = max(0, W::MIN_REVIEWERS - $on->count());
            $conflicts = $a->stageAssignments()->filter(fn ($s) => $s->coi_status === 'conflict' && $s->removed_at === null);
        @endphp
        <article class="flex flex-col gap-4 rounded-2xl border border-border bg-card p-5">
            @include('dashboard.work.heading')
            <div class="flex flex-col gap-2">
                @foreach($conflicts as $slot)<p class="flex min-h-[46px] items-center gap-3 rounded-xl bg-danger-soft px-3 text-[13.5px] text-danger-ink"><x-icon name="x-circle" class="size-5 shrink-0" />{{ $slot->reviewer?->name }} declared a conflict</p>@endforeach
                @foreach($on as $slot)
                    <p class="flex min-h-[46px] items-center gap-3 rounded-xl bg-office-soft px-3 text-[13.5px] font-medium"><span class="grid size-8 shrink-0 place-items-center rounded-full bg-office text-[12px] font-semibold text-white" aria-hidden="true">{{ RoleLook::initials((string) $slot->reviewer?->name) }}</span>{{ $slot->reviewer?->name }}</p>
                @endforeach
                @for($n = 0; $n < $free; $n++)
                    <p class="flex min-h-[46px] items-center gap-3 rounded-xl border-2 border-dashed border-gray-300 px-3 text-[13.5px] text-muted-foreground"><span class="grid size-8 shrink-0 place-items-center rounded-full bg-gray-100 text-gray-500" aria-hidden="true"><x-icon name="user" class="size-4" /></span>A reviewer is needed</p>
                @endfor
            </div>
            <div class="mt-auto flex items-center justify-between gap-3">
                <span class="text-[13px] text-muted-foreground">Asks for <b class="font-semibold text-foreground">{{ S::tzs($a->budgetTotal('proposal')) }}</b></span>
                <a href="{{ $row['url'] }}" class="inline-flex h-10 shrink-0 items-center gap-2 rounded-xl bg-office px-4 text-[13.5px] font-semibold text-white hover:bg-office-deep">{{ $free ? ($on->isEmpty() ? 'Choose reviewers' : 'Choose one more') : 'Send it to them' }}<x-icon name="arrow-right" class="size-4" /></a>
            </div>
        </article>
    @endforeach
</div>
