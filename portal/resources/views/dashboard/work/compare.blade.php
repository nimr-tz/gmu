{{--
    Deciding: the reviewers' marks on one line for each criterion, so agreement and disagreement
    show at once, with the total and where it ranks. The decision itself is made with the reviews
    open, on the application's page. Expects $pile, $days. data: DeskWork::compare().
--}}
@php
    use App\Support\SeedGrant as S;
    $dots = ['A' => 'bg-violet-600', 'B' => 'bg-sky-600', 'C' => 'bg-pink-600', 'D' => 'bg-indigo-600'];
@endphp
<div x-data="{ at: 0 }" class="flex flex-1 flex-col">
    @include('dashboard.work.rail', ['rows' => $pile['rows']])
    @foreach($pile['rows'] as $i => $row)
        @php $d = $pile['data'][$i]; $gmu = $row['call']->form()->gmuCriterion(); $marked = $d['criteria']->contains(fn ($c) => $c['marks']->isNotEmpty());
            $canMark = $d['stage'] === 'concept' && $gmu && $d['score']['development'] === null && $row['model']->canMarkDevelopment(); @endphp
        <article x-data="{ marking: false }" x-show="at === {{ $i }}" @if($i) x-cloak @endif class="flex flex-1 flex-col gap-6 px-6 py-5">
            <div class="flex flex-wrap items-start justify-between gap-x-8 gap-y-4">
                <div class="min-w-0 flex-1 basis-[320px]">@include('dashboard.work.heading')</div>
                <div class="shrink-0 text-right">
                    @if($d['total'] !== null)
                        <p class="leading-none"><span class="text-[52px] font-semibold tabular-nums tracking-[-0.05em] text-office">{{ S::trimNumber($d['total']) }}</span><span class="text-[15px] text-muted-foreground"> / {{ S::trimNumber($d['of']) }}</span></p>
                        @if($d['rank'])<p class="mt-2 text-[13.5px]">Ranked <b class="font-semibold">{{ $d['rank'][0] }}</b> of {{ $d['rank'][1] }} in this call</p>@endif
                        @if($d['pass'] !== null)<p class="mt-0.5 text-[13px] font-medium {{ $d['meets'] ? 'text-pass-ink' : 'text-danger-ink' }}">{{ $d['meets'] ? 'Meets' : 'Below' }} the pass mark of {{ S::trimNumber($d['pass']) }}</p>@endif
                    @elseif($d['score'] && $d['score']['reviewers'] !== null)
                        <p class="text-[28px] font-semibold tabular-nums tracking-[-0.03em]">{{ S::trimNumber($d['score']['reviewers']) }}<span class="text-[14px] font-normal tracking-normal text-muted-foreground"> from reviewers</span></p><p class="mt-1 text-[13px] text-warn-ink">Not ranked until GMU marks mentorship.</p>@if($canMark)<button type="button" x-show="! marking" x-on:click="marking = true" class="mt-2 inline-flex h-9 items-center gap-2 rounded-lg px-3 text-[13px] font-medium ring-1 ring-inset ring-gray-300 hover:bg-office-soft"><x-icon name="graduation-cap" class="size-4" />Mark it now</button>@endif
                    @endif
                </div>
            </div>
            @if($canMark)<div x-show="marking" x-cloak class="flex flex-1 flex-col">@include('dashboard.work.mentorship', ['save' => 'Save the mark'])</div>@endif
            <ul x-show="! marking" class="flex flex-wrap gap-x-7 gap-y-2 text-[13.5px]">
                @foreach($d['reviews'] as $r)
                    <li class="flex items-center gap-2"><span class="grid size-[22px] place-items-center rounded-full text-[11px] font-semibold text-white {{ $dots[$r['label']] ?? 'bg-gray-500' }}">{{ $r['label'] }}</span>{{ $r['name'] }}
                        @if($r['review'])<b class="font-semibold tabular-nums">{{ $r['review']->total !== null ? S::trimNumber($r['review']->total) : 'Sent' }}</b>
                        @else<span class="font-medium text-danger-ink">{{ $r['due']?->copy()->endOfDay()->isPast() ? 'late since ' . $r['due']->format('j M Y') : 'not in yet' }}</span>@endif</li>
                @endforeach
            </ul>
            @if($marked)
                <div x-show="! marking">@include('seed.partials.marks')</div>
            @endif
            <div x-show="! marking" class="mt-auto flex flex-wrap items-center gap-x-4 gap-y-2">
                <a href="{{ $row['model']->gmuUrl() }}" class="inline-flex h-11 items-center gap-2 rounded-xl bg-office px-5 text-[14px] font-semibold text-white hover:bg-office-deep">{{ $row['late'] ? 'Open it to follow up' : 'Read the comments and decide' }}<x-icon name="arrow-right" class="size-4" /></a>
                @if($d['widest'])<span class="text-[13px] text-muted-foreground">They differ most on {{ lcfirst($d['widest']['name']) }}: {{ S::trimNumber($d['widest']['gap']) }} {{ $d['widest']['gap'] == 1 ? 'mark' : 'marks' }} apart.</span>@endif
            </div>
        </article>
    @endforeach
</div>
