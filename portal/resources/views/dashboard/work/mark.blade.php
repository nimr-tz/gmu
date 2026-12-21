{{--
    Mentorship, one note at a time: GMU's mark is given here, and saving brings up the next note.
    Expects $pile, $days.
--}}
<div x-data="{ at: 0 }" class="flex flex-1 flex-col">
    @include('dashboard.work.rail', ['rows' => $pile['rows']])
    @foreach($pile['rows'] as $i => $row)
        <article x-show="at === {{ $i }}" @if($i) x-cloak @endif class="flex flex-1 flex-col gap-5 px-6 py-5">
            @include('dashboard.work.heading', ['by' => false])
            @include('dashboard.work.mentorship', ['save' => $pile['total'] > 1 ? 'Save and go to the next' : 'Save the mark'])
        </article>
    @endforeach
</div>
