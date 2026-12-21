{{--
    Who still has reviews to send, the first to run out of time on top. A concept note counts
    down its reviewer's 48 hours; a full proposal shows its due date.
    Part of dashboard/index. Expects $reviewers (GmuDesk::reviewers()).
--}}
@php $left = $reviewers->sum('left'); @endphp
<section class="overflow-hidden rounded-[18px] border border-border bg-card" aria-labelledby="reviewers-title">
    <header class="px-5 pb-3 pt-5"><h2 id="reviewers-title" class="text-[17px] font-semibold tracking-[-0.015em]">With reviewers</h2>
        <p class="mt-0.5 text-[13px] text-muted-foreground">{{ $left ? $left . ' ' . str('review')->plural($left) . ' still to come. The least time left is first' : 'No reviews are out' }}</p></header>
    @if($left)
        <ul class="border-t border-border">
            @foreach($reviewers->take(7) as $who)
                <li class="group relative flex items-center gap-4 border-b border-gray-100 px-5 py-3 last:border-b-0 hover:bg-gray-50">
                    <div class="min-w-0 flex-1">
                        <a href="{{ $who['url'] }}" class="block truncate text-[14px] font-medium after:absolute after:inset-0">{{ $who['name'] }}</a>
                        <p class="mt-0.5 text-[12.5px] text-muted-foreground">{{ $who['left'] }} to send{{ $who['unopened'] ? ', ' . $who['unopened'] . ' not opened' : '' }}</p>
                    </div>
                    @if($who['concept'] && $who['ends'])
                        <x-countdown :to="$who['ends']" hours :tones="['bg-gray-100 text-gray-800', 'bg-warn-soft text-warn-ink', 'bg-danger text-white']" class="shrink-0 rounded-lg px-2.5 py-1.5 text-[14px] font-semibold leading-none" />
                    @elseif($who['ends'])
                        <span class="shrink-0 text-[13px] font-medium {{ $who['late'] ? 'text-danger-ink' : 'text-gray-700' }}">{{ $who['late'] ? 'Late since' : 'Due' }} {{ $who['ends']->format('j M Y') }}</span>
                    @endif
                </li>
            @endforeach
        </ul>
        @if($reviewers->count() > 7)<p class="border-t border-border px-5 py-3 text-[13px]"><a href="{{ route('seed.submissions.index', ['call' => 'all', 'filter' => 'review']) }}" class="font-medium text-ok-ink hover:underline">See all {{ $reviewers->count() }} reviewers’ notes</a></p>@endif
    @else
        <p class="border-t border-border px-5 py-8 text-center text-[13.5px] text-muted-foreground">Once you send a concept note to its reviewers, their time left shows here.</p>
    @endif
</section>
