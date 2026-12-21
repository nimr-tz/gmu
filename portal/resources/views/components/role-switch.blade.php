{{--
    The role switcher at the top of the side panel, for a person with more than one role.
      options  App\Support\RoleSwitch::options()
      current  RoleSwitch::current()
      waiting  reviews waiting on this person, shown while they work in their other role
      dark     on the Reviewer's or the Coordinator's dark panel
--}}
@props(['options', 'current', 'waiting' => 0, 'dark' => false])
@php
    $user = auth()->user();
    // Each role's own colour, as on its pages. Written here, not in app/, so the live build keeps the classes.
    $tile = fn (string $key) => match (true) {
        $key === \App\Support\RoleSwitch::REVIEWER => 'bg-emerald-700',
        \App\Support\RoleLook::isApprover($user->role?->name) => 'bg-indigo-600',
        in_array($user->role?->name, \App\Models\User::RESEARCH_ROLES, true) => 'bg-primary',
        default => 'bg-office',
    };
    $icon = fn (string $key) => $key === \App\Support\RoleSwitch::REVIEWER ? 'clipboard-check' : 'user';
    $badge = 'grid h-5 min-w-5 shrink-0 place-items-center rounded-md bg-warn-soft px-1.5 text-[11.5px] font-semibold tabular-nums text-warn-ink';
@endphp
<x-dropdown align="left" width="w-full">
    <x-slot:trigger>
        <button type="button" class="flex w-full items-center gap-2.5 rounded-lg border p-2 text-left {{ $dark ? 'border-white/15 text-white hover:bg-white/10 focus-visible:ring-white' : 'border-border bg-card shadow-xs hover:border-input' }}" aria-haspopup="true" :aria-expanded="open"
                aria-label="Working as {{ $options[$current]['label'] }}. Switch role{{ $waiting && $current !== \App\Support\RoleSwitch::REVIEWER ? ', ' . $waiting . ' ' . Str::plural('review', $waiting) . ' waiting' : '' }}">
            <span class="relative grid size-8 shrink-0 place-items-center rounded-md text-white {{ $tile($current) }}"><x-icon :name="$icon($current)" class="size-4" />
                @if($waiting && $current !== \App\Support\RoleSwitch::REVIEWER)<span class="absolute -right-1.5 -top-1.5 grid h-4 min-w-4 place-items-center rounded-full bg-warn-soft px-1 text-[10.5px] font-semibold leading-none tabular-nums text-warn-ink ring-1 ring-warn-line" title="Reviews waiting on you">{{ $waiting }}</span>@endif
            </span>
            <span class="min-w-0 flex-1 leading-tight">
                <span class="block text-xs {{ $dark ? ($current === \App\Support\RoleSwitch::REVIEWER ? 'text-emerald-200' : 'text-office-bright') : 'text-muted-foreground' }}">Working as</span>
                <span class="block truncate text-[13.5px] font-semibold">{{ $options[$current]['label'] }}</span>
            </span>
            <x-icon name="chevrons-up-down" class="size-3.5 shrink-0 {{ $dark ? ($current === \App\Support\RoleSwitch::REVIEWER ? 'text-emerald-200' : 'text-office-bright') : 'text-subtle' }}" />
        </button>
    </x-slot:trigger>
    <p class="px-2 pb-1 pt-1.5 text-xs text-muted-foreground">Switch role</p>
    @foreach($options as $key => $option)
        <a href="{{ $option['url'] }}" class="flex items-center gap-2.5 rounded-md p-2 hover:bg-muted" @if($key === $current) aria-current="true" @endif>
            <span class="grid size-8 shrink-0 place-items-center rounded-md text-white {{ $tile($key) }}"><x-icon :name="$icon($key)" class="size-4" /></span>
            <span class="min-w-0 flex-1 leading-tight">
                <span class="block truncate text-[13.5px] font-medium">{{ $option['label'] }}</span>
                <span class="block truncate text-xs text-muted-foreground">{{ $option['about'] }}</span>
            </span>
            @if($waiting && $key === \App\Support\RoleSwitch::REVIEWER)<span class="{{ $badge }}">{{ $waiting }}</span>@endif
            @if($key === $current)<x-icon name="check" class="size-4 shrink-0 text-foreground" />@endif
        </a>
    @endforeach
</x-dropdown>
