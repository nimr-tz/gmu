{{--
    A donor proposal or award on its way: the steps it must pass, with who holds each one.
    Expects $pile.
--}}
@php
    use App\Support\DonorLook;
    $kinds = ['technical' => 'Technical review', 'budget' => 'Budget review', 'compliance' => 'Compliance review'];
    $said = ['approved' => ['Supports', 'pass'], 'needs_revision' => ['Asked for changes', 'warn'], 'rejected' => ['Does not support', 'danger'], 'in_progress' => ['Reading it', 'now'], 'pending' => ['Not started', 'todo']];
    $bars = ['pass' => 'bg-pass', 'warn' => 'bg-warn', 'danger' => 'bg-danger', 'now' => 'bg-office', 'todo' => 'bg-gray-200'];
    $button = ['internal' => 'Open the review', 'submit' => 'Submit it to the donor', 'closeout' => 'Start closeout'][$pile['key']] ?? 'Open it';
@endphp
<div class="flex flex-1 flex-col gap-4 bg-muted p-5">
    @foreach($pile['rows'] as $row)
        @php
            $it = $row['model'];
            if ($pile['key'] === 'closeout') {
                $steps = [['Award ended', DonorLook::date($it->end_date), 'pass'], ['Closeout', 'GMU starts it', 'now'], ['Closed', 'Not yet', 'todo']];
            } else {
                $steps = [];
                foreach ($kinds as $kind => $label) {
                    $r = $it->reviews->firstWhere('review_type', $kind);
                    [$word, $tone] = $said[$r?->status ?? 'pending'] ?? $said['pending'];
                    $steps[] = [$label, $r?->reviewer ? $r->reviewer->name . '. ' . $word : 'Nobody assigned', $tone];
                }
                $steps[] = $it->hasApprovalAt('dg') ? ['Sign-off', 'DRCP and DG signed', 'pass'] : ['Sign-off', $it->hasApprovalAt('drcp') ? 'With the DG' : 'DRCP, then the DG', 'todo'];
            }
        @endphp
        <article class="rounded-2xl border border-border bg-card p-6">
            <p class="text-[13px] text-muted-foreground">{{ $row['meta'] }}</p>
            <h3 class="mt-1 text-balance text-[20px] font-semibold leading-snug tracking-[-0.02em]">{{ $row['title'] }}</h3>
            <ol class="mt-6 grid gap-x-3 gap-y-5 {{ count($steps) === 4 ? 'sm:grid-cols-4' : 'sm:grid-cols-3' }}">
                @foreach($steps as [$label, $line, $tone])
                    <li><span class="block h-2 rounded-full {{ $bars[$tone] }}" aria-hidden="true"></span><p class="mt-2.5 text-[14px] font-semibold">{{ $label }}</p><p class="mt-0.5 text-[13px] leading-snug text-muted-foreground">{{ $line }}</p></li>
                @endforeach
            </ol>
            <div class="mt-6 flex flex-wrap items-center gap-x-4 gap-y-2">
                <a href="{{ $row['url'] }}" class="inline-flex h-11 items-center gap-2 rounded-xl bg-office px-5 text-[14px] font-semibold text-white hover:bg-office-deep">{{ $button }}<x-icon name="arrow-right" class="size-4" /></a>
                @if($row['date'] && $pile['key'] !== 'closeout')<span class="text-[13px] text-muted-foreground">The donor’s call closes {{ DonorLook::date($row['date']) }}</span>@endif
            </div>
        </article>
    @endforeach
</div>
