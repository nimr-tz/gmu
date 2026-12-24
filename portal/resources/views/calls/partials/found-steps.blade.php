{{-- Where a found call stands on its way to staff: read it, check its facts, post it. Expects $found and $on (read, check or post). --}}
@php
    $left = count($found->leftToCheck());
    $of = count(\App\Models\FoundCall::FACTS);
    $steps = [
        'read'  => ['Read the call', route('dashboard', ['pile' => 'found', 'call' => $found->id]), $on !== 'read', null],
        'check' => ['Check the facts', route('found-calls.show', [$found, 'step' => 'check']), $left === 0, ($of - $left) . ' of ' . $of . ' checked'],
        'post'  => [config('gmu.external_grants') ? 'Post to staff' : 'Save as a draft', $left === 0 ? route('found-calls.show', $found) : null, false, $left === 0 ? 'Ready' : 'Opens when every fact is checked'],
    ];
@endphp
<ol class="flex flex-wrap items-center gap-x-3 gap-y-2" aria-label="Steps before staff see this call">
    @foreach($steps as $key => [$name, $url, $done, $note])
        <li class="flex items-center gap-3" @if($key === $on) aria-current="step" @endif>
            <{{ $key !== $on && $url ? 'a' : 'span' }} @if($key !== $on && $url) href="{{ $url }}" @endif class="flex items-center gap-2.5 rounded-lg">
                <span class="grid size-7 shrink-0 place-items-center rounded-full text-[13px] font-semibold tabular-nums {{ $key === $on ? 'bg-office text-white' : ($done ? 'bg-pass-soft text-pass-ink' : 'border border-input text-muted-foreground') }}">@if($done && $key !== $on)<x-icon name="check" class="size-4" />@else{{ $loop->iteration }}@endif</span>
                <span class="leading-tight"><span class="block text-[14px] {{ $key === $on ? 'font-semibold' : 'font-medium text-gray-700' }}">{{ $name }}</span>@if($note)<span class="block text-[12.5px] text-muted-foreground">{{ $note }}</span>@endif</span>
            </{{ $key !== $on && $url ? 'a' : 'span' }}>
            @unless($loop->last)<span class="h-px w-6 bg-border sm:w-10" aria-hidden="true"></span>@endunless
        </li>
    @endforeach
</ol>
