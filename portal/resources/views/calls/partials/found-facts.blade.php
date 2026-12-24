{{-- A found call's key facts, to read: the value, the funder's words, and whether GMU has checked it. Expects $found. --}}
<dl class="divide-y divide-tint-line text-sm">
    @foreach(\App\Models\FoundCall::FACTS as $key => $label)
        @php $fact = $found->fact($key); $by = $found->checked($key); @endphp
        <div class="py-3">
            <dt class="flex items-center justify-between gap-3 text-[13px] text-muted-foreground">{{ $label }}
                @if($by)<x-badge tone="pass">Checked</x-badge>@elseif($found->lacks($key))<x-badge>Not found</x-badge>@elseif(! $fact['confirmed'])<x-badge tone="warn">Unsure</x-badge>@endif
            </dt>
            <dd class="mt-0.5 min-w-0 break-words">
                <span class="text-[15px] font-medium">{{ $found->lacks($key) ? ($by ? 'The funder does not say' : 'The search did not find it') : $fact['value'] }}</span>
                @if($fact['quote'])<p class="mt-1 text-pretty text-[13px] leading-relaxed text-gray-700">“{{ $fact['quote'] }}”</p>@endif
            </dd>
        </div>
    @endforeach
</dl>
