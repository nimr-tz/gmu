{{-- GMU's two rankings of a call, on the ink band. Expects $call and $shown ('concept' or 'proposal'). --}}
<nav class="inline-flex gap-0.5 rounded-lg border border-office-line bg-office-deep p-[3px]" aria-label="Which ranking">
    @foreach(['concept' => 'Concept notes', 'proposal' => 'Full proposals'] as $key => $label)
        <a href="{{ route('seed.ranking', ['call' => $call->id, 'stage' => $key]) }}" @if($shown === $key) aria-current="page" @endif
           class="inline-flex h-7 items-center whitespace-nowrap rounded-md px-2.5 text-[13px] font-medium {{ $shown === $key ? 'bg-white text-foreground' : 'text-office-bright hover:text-white' }}">{{ $label }}</a>
    @endforeach
</nav>
