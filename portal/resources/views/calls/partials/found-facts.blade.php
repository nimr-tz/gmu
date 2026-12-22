{{-- A found call's key facts: the value, whether the portal confirmed it on the funder's page, and the funder's words. Expects $found. --}}
<dl class="divide-y divide-gray-100 text-sm">
    @foreach(\App\Models\FoundCall::FACTS as $key => $label)
        @php $fact = $found->facts[$key] ?? null; @endphp
        @continue(! $fact)
        <div class="grid gap-x-4 gap-y-1 py-2.5 sm:grid-cols-[8.5rem_minmax(0,1fr)]">
            <dt class="text-muted-foreground">{{ $label }}</dt>
            <dd class="min-w-0">
                <span class="mr-1.5 font-medium">{{ $fact['value'] }}</span>
                @if($fact['confirmed'])<x-badge tone="pass">Confirmed</x-badge>@else<x-badge tone="warn">Check</x-badge>@endif
                @if($fact['quote'])<p class="mt-1 text-pretty text-[13px] leading-relaxed text-gray-700">“{{ $fact['quote'] }}”</p>@endif
                @if(! $fact['confirmed'])<p class="mt-0.5 text-[13px] text-muted-foreground">{{ $fact['why'] ?? 'Compare this with the funder’s page.' }}</p>@endif
            </dd>
        </div>
    @endforeach
</dl>
