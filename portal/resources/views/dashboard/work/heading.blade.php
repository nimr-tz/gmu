{{-- Which application this is: its call and reference, its title, and whose it is. Expects $row; $by false leaves the person out. --}}
<div class="min-w-0">
    <p class="flex flex-wrap items-center gap-x-2.5 gap-y-1 text-[12.5px] text-muted-foreground">@include('seed.partials.call-tag', ['call' => $row['call'], 'short' => true])<span class="font-mono text-xs">{{ $row['reference'] }}</span></p>
    <h3 class="mt-2 text-balance text-[20px] font-semibold leading-snug tracking-[-0.02em]"><a href="{{ $row['model']->gmuUrl() }}" class="hover:underline">{{ $row['title'] }}</a></h3>
    @if($by ?? true)<p class="mt-1 text-[13.5px] text-muted-foreground">{{ collect([$row['person'], $row['model']->pi?->designation, $row['model']->pi?->research_center])->filter()->implode(' · ') }}</p>@endif
</div>
