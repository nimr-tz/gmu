{{--
    The eight-step progress line. Expects $application. Done steps are green (pass),
    the current one blue, a stop rose. Optional $stepLink(int $i): ?string makes a
    step a link, and $shown (int) marks the step whose page is open. $dark = true
    draws it for an ink background (GMU's application page).
--}}
@php
    $dark = $dark ?? false;
    $current = $application->trackIndex();
    $stopped = in_array($application->status, \App\Support\SeedGrant::CLOSED_STATUSES, true);
    $awarded = $application->status === \App\Support\SeedGrant::AWARDED;
@endphp
<ol class="grid grid-cols-4 gap-x-2 gap-y-5 sm:grid-cols-8" aria-label="Where the application is">
    @foreach(\App\Support\SeedGrant::TRACK as $i => [$title, $sub])
        @php
            $state = $i < $current || ($i === $current && $awarded) ? 'done' : ($i === $current ? ($stopped ? 'stopped' : 'now') : 'todo');
        @endphp
        @php
            $href = isset($stepLink) && $state !== 'todo' ? $stepLink($i) : null;
            $isShown = isset($shown) && $shown === $i;
        @endphp
        <li class="min-w-0" @if($i === $current) aria-current="step" @endif>
            @if($href)<a href="{{ $href }}" class="group block rounded-lg focus-visible:outline-none focus-visible:ring-2 {{ $dark ? 'focus-visible:ring-white/60' : 'focus-visible:ring-ring' }}" @if($isShown) aria-current="page" @endif>@endif
            <div class="flex items-center gap-1.5">
                @if($state === 'done')
                    <span class="grid size-5 shrink-0 place-items-center rounded-full bg-pass text-white"><x-icon name="check" class="size-3" /></span>
                @elseif($state === 'now')
                    <span class="grid size-5 shrink-0 place-items-center rounded-full ring-2 {{ $dark ? 'bg-white/10 ring-blue-400' : 'bg-primary-soft ring-primary' }}"><span class="size-2 rounded-full {{ $dark ? 'bg-blue-400' : 'bg-primary' }}"></span></span>
                @elseif($state === 'stopped')
                    <span class="grid size-5 shrink-0 place-items-center rounded-full bg-danger text-white"><x-icon name="x" class="size-3" /></span>
                @else
                    <span class="grid size-5 shrink-0 place-items-center rounded-full border font-mono text-[10px] {{ $dark ? 'border-white/25 bg-white/5 text-gray-400' : 'border-input bg-card text-subtle' }}">{{ $i + 1 }}</span>
                @endif
                <span class="h-0.5 flex-1 rounded-full {{ $i < $current ? 'bg-pass' : ($dark ? 'bg-white/15' : 'bg-border') }} {{ $loop->last ? 'invisible' : '' }}"></span>
            </div>
            <p class="mt-2 text-[13px] font-medium leading-snug {{ $dark ? ($state === 'todo' ? 'text-gray-400' : 'text-white') : ($state === 'todo' ? 'text-muted-foreground' : 'text-foreground') }} {{ $isShown ? 'underline decoration-2 underline-offset-4' : ($href ? 'group-hover:underline group-hover:underline-offset-4' : '') }}">{{ $title }}</p>
            <p class="mt-0.5 text-xs leading-snug {{ $state === 'now' ? ($dark ? 'font-medium text-blue-300' : 'font-medium text-primary') : ($state === 'stopped' ? ($dark ? 'font-medium text-rose-300' : 'font-medium text-danger-ink') : ($dark ? 'text-gray-400' : 'text-muted-foreground')) }}">
                {{ $i === $current ? $application->statusLabel() : $sub }}
            </p>
            @if($href)</a>@endif
        </li>
    @endforeach
</ol>
