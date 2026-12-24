{{-- Calls more people want to lead than the donor accepts: they agree, or the DRCP settles it. Expects $pile. --}}
<div class="flex flex-1 flex-col gap-4 bg-muted p-5">
    @foreach($pile['rows'] as $row)
        @php $call = $row['model']; @endphp
        <article class="rounded-2xl border border-border bg-card p-6"><p class="mb-3 text-[14px] text-muted-foreground"><a href="{{ $row['url'] }}" class="font-medium text-office hover:underline">{{ $call->title }}</a>. Closes {{ $call->deadline->format('j M Y') }}.</p>
            @include('donor.office.jobs.leads', ['leads' => $call->leads()->with(['lead', 'people'])->get(), 'tooMany' => true, 'own' => false])</article>
    @endforeach
</div>
