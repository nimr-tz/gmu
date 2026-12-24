{{-- With someone else: who has it now, where it has been, and what comes after. --}}
@php
    use App\Models\DonorApplication as A;
    [$title, $text] = match ($a->status) {
        A::GMU => ['Your draft is with GMU', 'GMU is choosing two people to comment on it: a scientist and the finance officer.'],
        A::REVIEWING => ['Two reviewers are reading your draft', 'You get all their comments together, expected by ' . $day($a->due_on) . '.'],
        A::CHECKING => ['GMU has your new version', 'GMU checks it, then sends it to the DRCP.'],
        A::DRCP => ['Your proposal is with the DRCP', 'We tell you as soon as it is approved. After the DRCP it goes to the Director General.'],
        A::DG => ['Your proposal is with the Director General', 'We tell you as soon as it is approved, expected by ' . $day($due) . '.'],
        A::APPROVED => ['The Director General approved it', 'GMU is adding the signed letter of support. You can apply as soon as you have everything.'],
        default => [$a->statusLabel(), null],
    };
    $order = [A::GMU => 0, A::REVIEWING => 0, A::CHECKING => 1, A::DRCP => 2, A::DG => 3, A::APPROVED => 4][$a->status];
    $rows = [['Reviewers comment on the draft', $a->comments_sent_at ? 'Done ' . $day($a->comments_sent_at) : null], ['You answer the comments, and GMU checks', $a->answered_at ? 'You answered on ' . $day($a->answered_at) : null],
        ['The DRCP approves it', $a->drcp_at ? $day($a->drcp_at) : ($a->sent_up_at ? 'Since ' . $day($a->sent_up_at) : null)], ['The Director General approves it', $a->dg_at ? $day($a->dg_at) : ($a->drcp_at ? 'Since ' . $day($a->drcp_at) : null)], ['GMU sends you everything you need to apply', null]];
@endphp
<x-donor.next label="Nothing for you to do" :title="$title" :text="$text" />
<x-donor.card title="Where it is">
    <ol>
        @foreach($rows as $i => [$what, $when])
            <li class="flex gap-4 border-b border-gray-100 px-[22px] py-4 last:border-0"><span class="grid size-[30px] shrink-0 place-items-center rounded-full text-[14px] font-semibold {{ $i < $order ? 'bg-pass text-white' : ($i === $order ? 'bg-primary text-white' : 'bg-gray-200 text-foreground') }}" aria-hidden="true">@if($i < $order)<x-icon name="check" class="size-4" />@else{{ $i + 1 }}@endif</span><div><b class="font-semibold">{{ $what }}</b><p class="text-[14px] text-muted-foreground">{{ $when ?: ($i === $order ? 'Now' : 'Next') }}</p></div></li>
        @endforeach
    </ol>
</x-donor.card>
