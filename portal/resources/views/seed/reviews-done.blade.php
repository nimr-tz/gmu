@extends('layouts.app')

{{--
    Reviewed: what this reviewer has submitted, one table for each call and stage. Each row has
    their marks by criterion (in the colours of the marking page), their total and what became of
    it; sorted by when they submitted it or by their mark, to see how they ranked the notes.
    Expects $groups (each a list of [assignment, round, review]), $count and $byMark.
--}}

@php
    use App\Models\Seed\SeedReview;
    use App\Support\SeedGrant as S;
    $said = ['accept' => 'ok', 'revise' => 'warn', 'reject' => 'danger'];
    // What became of the round they reviewed, in the words of STATUS_LABELS.
    $became = fn ($round, $stage) => $round?->decision ? [
        'concept'  => ['advance' => S::SHORTLISTED, 'revise' => S::CONCEPT_REVISION, 'decline' => S::CONCEPT_DECLINED],
        'proposal' => ['advance' => S::RECOMMENDED, 'revise' => S::PROPOSAL_REVISION, 'decline' => S::NOT_RECOMMENDED],
    ][$stage][$round->decision] ?? null : null;
    $badgeTone = ['award' => 'award', 'ok' => 'ok', 'warn' => 'warn', 'danger' => 'danger', 'review' => 'review', 'neutral' => 'neutral'];
    $bars = ['relevance' => 'bg-blue-600', 'science' => 'bg-violet-600', 'feasibility' => 'bg-sky-600', 'impact' => 'bg-pink-600', 'innovation' => 'bg-indigo-600'];
    $newest = route('seed.reviews.done');
    $highest = route('seed.reviews.done', ['sort' => 'mark']);
    $th = 'whitespace-nowrap px-3 py-2.5 text-left align-bottom text-[12.5px] font-medium text-muted-foreground';
@endphp

@section('title', 'Reviewed')
@section('context', 'Review panel · Reviewed')
@section('topbar-colour', 'bg-emerald-700')

@section('content')
<div class="-mx-4 -mt-5 flex flex-wrap items-end justify-between gap-4 bg-emerald-700 px-7 pb-7 pt-5 text-white lg:-mx-6 lg:-mt-6">
    <div class="flex flex-col gap-2">
        <h1 class="text-[30px] font-semibold leading-tight tracking-[-0.025em] text-white">Reviewed</h1>
        <p class="text-[15px] text-emerald-100">What you have submitted and what became of it. A submitted review can’t be changed.</p>
    </div>
    @if($count > 1)<x-segmented :items="[$newest => 'Newest first', $highest => 'Highest mark first']" :active="$byMark ? $highest : $newest" label="Order" class="text-foreground" />@endif
</div>

<div class="mt-6 flex flex-col gap-6">
    @forelse($groups as $rows)
        @php
            $call = $rows->first()['assignment']->application->call;
            $stage = $rows->first()['assignment']->stage;
            $criteria = $call->form()->criteria($stage);
            $scored = $rows->contains(fn ($d) => $d['review']?->total !== null);
            $outOf = S::trimNumber($call->form()->maxTotal($stage));
            $recommends = $rows->contains(fn ($d) => $d['review']?->recommendation);
        @endphp
        <section class="{{ $call->tintClass() }} overflow-hidden rounded-[14px] border border-border bg-card">
            <header class="flex flex-wrap items-center justify-between gap-3 border-b border-tint-line bg-tint px-[18px] py-3">
                <h2 class="min-w-0 text-sm">@include('seed.partials.call-tag', ['call' => $call])</h2>
                <span class="shrink-0 text-[13px] text-muted-foreground">{{ $rows->count() }} {{ str($stage === 'concept' ? 'concept note' : 'full proposal')->plural($rows->count()) }}</span>
            </header>
            <div class="overflow-x-auto">
                <table class="w-full text-[13px]">
                    <thead class="border-b border-border">
                        <tr>
                            <th scope="col" class="{{ $th }} pl-[18px]">{{ $stage === 'concept' ? 'Concept note' : 'Full proposal' }}</th>
                            @if($scored)
                                <th scope="col" class="{{ $th }}">Your mark</th>
                                @foreach($criteria as [$name, , $max])<th scope="col" class="{{ $th }} hidden xl:table-cell" title="{{ $name }}">{{ \Illuminate\Support\Str::before($name, ' and') }}</th>@endforeach
                            @endif
                            @if($recommends)<th scope="col" class="{{ $th }}">You said</th>@endif
                            <th scope="col" class="{{ $th }}">What became of it</th>
                            <th scope="col" class="{{ $th }} pr-[18px] text-right">Submitted</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($rows as ['assignment' => $a, 'round' => $round, 'review' => $review])
                            @php $conflict = $a->coi_status === 'conflict'; $status = $became($round, $stage); @endphp
                            <tr class="group relative border-b border-gray-100 last:border-0 hover:bg-gray-50">
                                <td class="min-w-[240px] max-w-[420px] py-3.5 pl-[18px] pr-3">
                                    <a href="{{ route('seed.reviews.show', $a) }}" class="block text-pretty text-[14px] font-medium leading-snug after:absolute after:inset-0 group-hover:underline {{ $conflict ? 'text-muted-foreground' : 'text-foreground' }}">{{ $conflict ? 'Conflict declared' : $a->application->title }}</a>
                                    <span class="mt-1 block font-mono text-xs text-muted-foreground">{{ $a->application->reference }}{{ $round && $round->number > 1 ? ' · round ' . $round->number : '' }}</span>
                                </td>
                                @if($scored)
                                    <td class="whitespace-nowrap px-3 py-3.5">@if($review?->total !== null)<b class="text-[20px] font-semibold tracking-[-0.02em] tabular-nums">{{ S::trimNumber($review->total) }}</b><span class="text-muted-foreground"> / {{ $outOf }}</span>@else<span class="text-muted-foreground">–</span>@endif</td>
                                    @foreach($criteria as $key => [$name, , $max])
                                        @php $mark = $review?->score($key); @endphp
                                        <td class="hidden w-[104px] px-3 py-3.5 xl:table-cell">
                                            @if($mark !== null)
                                                <span class="block tabular-nums"><b class="font-semibold">{{ S::trimNumber($mark) }}</b><span class="text-muted-foreground"> / {{ S::trimNumber($max) }}</span></span>
                                                <span class="mt-1.5 block h-1.5 overflow-hidden rounded-full bg-gray-100" aria-hidden="true"><span class="block h-full rounded-full {{ $bars[$key] ?? 'bg-emerald-600' }}" style="width: {{ $max > 0 ? min(100, $mark / $max * 100) : 0 }}%"></span></span>
                                            @else<span class="text-muted-foreground">–</span>@endif
                                        </td>
                                    @endforeach
                                @endif
                                @if($recommends)<td class="px-3 py-3.5">@if($review?->recommendation)<x-badge :tone="$said[$review->recommendation] ?? 'neutral'">{{ SeedReview::RECOMMENDATIONS[$review->recommendation] }}</x-badge>@endif</td>@endif
                                <td class="px-3 py-3.5">
                                    @if($status)<x-badge :tone="$badgeTone[S::STATUS_TONES[$status] ?? 'neutral'] ?? 'neutral'" dot>{{ S::STATUS_LABELS[$status] }}</x-badge>
                                    @elseif($review)<span class="text-muted-foreground">No decision yet</span>@endif
                                </td>
                                <td class="whitespace-nowrap py-3.5 pl-3 pr-[18px] text-right text-muted-foreground">{{ $review?->submitted_at->format('j M Y') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @empty
        <x-empty icon="check-circle" title="Nothing reviewed yet">Each review you submit appears here with your marks and what GMU decided.</x-empty>
    @endforelse
</div>
@endsection
