<!DOCTYPE html>
<html lang="en" class="h-full">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Dashboard') · NIMR Grants</title>
    <link rel="icon" type="image/png" href="{{ asset('images/nimr-logo.png') }}">
    {{-- Built by Vite and served from this application: no CDN, so the portal
         renders on a network with no route to the internet. --}}
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @stack('head')
</head>
@php
    $user     = auth()->user();
    $unread   = $user->unreadNotificationsCount();
    $initials = strtoupper(collect(explode(' ', preg_replace('/^(Dr\.?|Prof\.?|Mr\.?|Ms\.?|Mrs\.?)\s+/i', '', $user->name)))->take(2)->map(fn ($p) => mb_substr($p, 0, 1))->implode(''));
    $external = config('gmu.external_grants');

    // Where you are, from the page's context: "Submissions · SG-2627-004" → Submissions › SG-2627-004.
    $crumbs = array_values(array_filter(explode(' · ', trim($__env->yieldContent('context', 'Overview')))));

    // A page may colour the top bar with a 'topbar-colour' section: 'bg-primary' for brand blue,
    // or the call's tint class plus 'bg-tint-ink' for the call's own colour. Otherwise it stays white.
    $bar = trim($__env->yieldContent('topbar-colour'));

    // Or a thin band in the viewer's colour over a white top bar (the donor funding pages):
    // a 'band' section with the background class, usually App\Support\DonorLook::band().
    $band = trim($__env->yieldContent('band'));

    // The panel, group by group: heading => [mark class or null, items]. Each item is
    // [label, url, icon, active route pattern(s) split by |, count or null, count style].
    // Seed grant entries come from App\Support\SeedNav. With the external grants switched on,
    // the owner's "Side panel by role" design applies: the seed grant and donor funding in
    // their own marked groups (App\Support\DonorNav), then resources and insight.
    // A person with more than one role works in one at a time, and the panel shows only that
    // role's pages (App\Support\RoleSwitch): a Reviewer sees their reviews and nothing else.
    $roles = \App\Support\RoleSwitch::options($user);
    $role = \App\Support\RoleSwitch::current($user);
    $asReviewer = $role === \App\Support\RoleSwitch::REVIEWER;
    // A Reviewer's panel is dark, on the reviewer's green, and shows how far they have come (components/reviewer-panel).
    // The Coordinator's is dark too, on their own colour (the office tokens), with the usual entries.
    // So is the Staff panel, in NIMR blue (the as-staff and staff-panel tokens in app.css).
    $asCoordinator = ! $asReviewer && $user->isCoordinator();
    $asStaff = ! $asReviewer && \App\Support\StaffNav::isStaff($user);
    $dark = $asCoordinator || $asStaff;
    // Staff pages have a full band, so their top bar joins it instead of the thin line.
    if ($asStaff && $band) {
        [$bar, $band] = [$bar ?: 'bg-primary', ''];
    }
    $reviews = $asReviewer ? \App\Support\SeedNav::reviews($user) : null;
    $reviewsWaiting = $asReviewer ? count($reviews['todo']) : (count($roles) > 1 ? \App\Support\SeedNav::reviewsWaiting($user) : 0);

    $seedGroups = $asReviewer ? [] : \App\Support\SeedNav::groups($user);
    // The System administrator has no grant pages: People and roles is their home.
    $panel = $user->isSystemAdmin() || $asReviewer ? [] : ['Home' => [$external ? 'bg-gray-400' : null, [['Dashboard', route('dashboard'), 'layout-dashboard', 'dashboard', null, false]]]];
    foreach ($seedGroups as $heading => $items) {
        if ($external && $heading === 'Account') {
            continue; // the account menu at the foot holds notifications and the profile
        }
        if ($external && in_array($heading, ['Grants', 'My grants'], true)) {
            $heading = 'Seed grant (internal)';
            $items = array_map(fn ($i) => $i[0] === 'Calls' ? array_replace($i, [0 => 'Seed grant calls']) : $i, $items);
        }
        $panel[$heading] = [$external ? (\App\Support\DonorNav::MARKS[$heading] ?? null) : null, $items];
    }
    if ($external && ! $asReviewer) {
        foreach (\App\Support\DonorNav::groups($user) as $heading => $items) {
            $panel[$heading] = [\App\Support\DonorNav::MARKS[$heading], array_map(fn ($i) => [...$i, false], $items)];
        }
    }
    if ($user->managesPeople() && ! $asReviewer) {
        $panel['Administration'] = [$external ? 'bg-gray-400' : null, [
            ['People and roles', route('admin.users.index'), 'users', 'admin.users.*', null, false],
            ['Audit register', route('admin.activity-log.index'), 'history', 'admin.activity-log.*', null, false],
            ['Emails', route('admin.emails.index'), 'mail', 'admin.emails.*', null, false],
        ]];
    }

    // Staff have their own entries, and their applications still running right after home (App\Support\StaffNav).
    if ($asStaff) {
        $panel = array_map(fn ($items) => [null, $items], \App\Support\StaffNav::groups($user));
    }
    $mine = $asStaff ? \App\Support\StaffNav::applications($user) : null;

    $link = fn (bool $active) => 'group flex h-8 items-center gap-2.5 rounded-md px-2 text-[13.5px] transition-colors '
        . ($dark ? ($active ? 'bg-office font-medium text-white' : 'text-white/85 hover:bg-white/10 hover:text-white') . ' focus-visible:ring-white'
            : ($active ? 'bg-card font-medium text-foreground shadow-xs ring-1 ring-border' : 'text-gray-700 hover:bg-gray-200/60 hover:text-foreground'));
    $icon = fn (bool $active) => 'size-4 ' . ($dark ? ($active ? 'text-white' : 'text-office-bright/80 group-hover:text-white') : ($active ? 'text-foreground' : 'text-subtle group-hover:text-gray-600'));
@endphp
<body class="h-full {{ $asReviewer ? 'bg-emerald-950 print:bg-white' : ($asCoordinator ? 'as-coordinator bg-office-panel print:bg-white' : ($asStaff ? 'as-staff bg-office-panel print:bg-white' : 'bg-background')) }}" x-data="{ nav: false }" @keydown.escape.window="nav = false">

{{-- Side panel: the only navigation. Fixed on desktop, slides in on small screens. --}}
<div x-cloak x-show="nav" x-transition.opacity class="fixed inset-0 z-40 bg-foreground/30 lg:hidden" @click="nav = false"></div>
<aside id="sidebar" aria-label="Side panel"
       class="fixed inset-y-0 left-0 z-50 flex -translate-x-full flex-col {{ $asReviewer ? 'w-64 bg-emerald-950' : ($dark ? 'w-60 bg-office-panel' : 'w-60 bg-background') }} {{ $asStaff ? 'staff-panel' : '' }} transition-transform duration-200 lg:translate-x-0 print:hidden max-lg:shadow-pop"
       :class="nav && 'translate-x-0'">
    <div class="flex h-14 shrink-0 items-center justify-between gap-2 px-4">
        <a href="{{ $roles[$role]['url'] }}" class="flex min-w-0 items-center gap-2.5">
            <img src="{{ asset('images/nimr-logo.png') }}" alt="" class="size-9 shrink-0 rounded-full bg-white object-contain">
            <span class="min-w-0 leading-tight">
                <span class="block text-sm font-semibold {{ $asReviewer || $dark ? 'text-white' : '' }}">NIMR Grants</span>
                <span class="block truncate text-xs {{ $asReviewer ? 'text-emerald-200' : ($dark ? 'text-office-bright' : 'text-muted-foreground') }}">Grants Management Unit</span>
            </span>
        </a>
        <button type="button" class="grid size-7 place-items-center rounded-md lg:hidden {{ $asReviewer || $dark ? 'text-white/80 hover:bg-white/10 hover:text-white' : 'text-subtle hover:bg-gray-200/60 hover:text-foreground' }}" @click="nav = false" aria-label="Close menu">
            <x-icon name="x" />
        </button>
    </div>

    @if(count($roles) > 1)
        <div class="shrink-0 px-3 pb-2 pt-1"><x-role-switch :options="$roles" :current="$role" :waiting="$reviewsWaiting" :dark="$asReviewer || $dark" /></div>
    @endif

    @if($asReviewer)
        <x-reviewer-panel :reviews="$reviews" :agreed="$user->reviewer_agreed_at !== null" />
    @else
    <nav class="flex-1 space-y-5 overflow-y-auto px-3 pb-4 pt-2 [scrollbar-width:thin] {{ $dark ? '[scrollbar-color:rgb(255_255_255/0.2)_transparent]' : '[scrollbar-color:theme(colors.gray.300)_transparent]' }}" aria-label="Main">
        @foreach($panel as $heading => [$mark, $items])
            @continue(empty($items))
            <div>
                <p class="mb-1 flex items-center gap-1.5 px-2 text-[13px] {{ $dark ? 'text-office-bright' : 'text-muted-foreground' }}">
                    @if($mark && ! $dark)<span class="size-1.5 rounded-sm {{ $mark }}" aria-hidden="true"></span>@endif{{ $heading === 'Home' || $mark || $asStaff ? $heading : ucfirst(strtolower($heading)) }}
                </p>
                <div class="space-y-px">
                    @foreach($items as [$label, $url, $iconName, $pattern, $count, $alert])
                        @php $active = request()->routeIs(...explode('|', $pattern)); @endphp
                        <a href="{{ $url }}" class="{{ $link($active) }}" @if($active) aria-current="page" @endif>
                            <x-icon :name="$iconName" class="{{ $icon($active) }}" />
                            <span class="min-w-0 flex-1 truncate">{{ $label }}</span>
                            @if($count !== null)
                                <span class="grid h-5 min-w-5 place-items-center rounded-md px-1.5 text-[11.5px] font-semibold tabular-nums {{ $dark && ! $alert ? 'bg-white/15 text-white' : ($alert === 'warn' ? 'bg-warn-soft text-warn-ink' : ($alert ? 'bg-danger-soft text-danger-ink' : 'bg-primary-soft text-ok-ink')) }}">{{ $count }}</span>
                            @endif
                        </a>
                    @endforeach
                </div>
            </div>
            @if($heading === 'Home' && $mine && $mine['shown']->isNotEmpty())<x-staff-applications :applications="$mine" />@endif
        @endforeach
    </nav>
    @endif

    {{-- The account, at the foot of the panel --}}
    <div class="shrink-0 p-2">
        <x-dropdown direction="up" align="left" width="w-56">
            <x-slot:trigger>
                <button type="button" class="flex w-full items-center gap-2.5 rounded-lg p-2 text-left {{ $asReviewer || $dark ? 'text-white hover:bg-white/10 focus-visible:ring-white' : 'hover:bg-gray-200/60' }}" aria-label="Account menu">
                    <span class="relative grid size-8 shrink-0 place-items-center rounded-full text-xs font-semibold {{ $asReviewer ? 'bg-emerald-300 text-emerald-950' : ($dark ? 'bg-office-bright text-office-panel' : 'bg-review-soft text-review-ink') }}">{{ $initials }}</span>
                    <span class="min-w-0 flex-1 leading-tight">
                        <span class="block truncate text-[13px] font-semibold">{{ $user->name }}</span>
                        <span class="block truncate text-xs {{ $asReviewer ? 'text-emerald-200' : ($dark ? 'text-office-bright' : 'text-muted-foreground') }}">{{ $roles[$role]['label'] }}</span>
                    </span>
                    <x-icon name="chevrons-up-down" class="size-3.5 {{ $asReviewer ? 'text-emerald-200' : ($dark ? 'text-office-bright' : 'text-subtle') }}" />
                </button>
            </x-slot:trigger>
            <div class="border-b border-border px-2.5 pb-2 pt-1.5">
                <p class="truncate text-[13px] font-medium">{{ $user->name }}</p>
                <p class="truncate text-xs text-muted-foreground">{{ $user->email }}</p>
            </div>
            <div class="py-1">
                <x-dropdown-item :href="route('profile.edit')" icon="user">My profile</x-dropdown-item>
                <x-dropdown-item :href="route('settings.edit')" icon="sliders">Settings</x-dropdown-item>
                <x-dropdown-item :href="route('notifications.index')" icon="bell">Notifications</x-dropdown-item>
            </div>
            <form method="POST" action="{{ route('logout') }}" class="border-t border-border pt-1">
                @csrf
                <x-dropdown-item icon="log-out">Sign out</x-dropdown-item>
            </form>
        </x-dropdown>
    </div>
</aside>

{{-- The page: a white panel set in the frame, using the full width beside the side panel --}}
<div class="flex min-h-full print:pl-0 {{ $asReviewer ? 'lg:pl-64' : 'lg:pl-60' }}">
    <div class="flex min-w-0 flex-1 flex-col bg-card lg:my-2 lg:mr-2 lg:rounded-xl lg:shadow-xs {{ $asReviewer || $dark ? '' : 'lg:border lg:border-border' }} print:m-0 print:border-0 print:shadow-none">
        @if($band)<div class="h-[3px] shrink-0 lg:rounded-t-xl print:hidden {{ $band }}" aria-hidden="true"></div>@endif
        {{-- Top bar: where you are, and notifications. Never navigation. --}}
        <header class="sticky top-0 z-30 flex h-12 shrink-0 items-center gap-2 px-3 lg:px-5 print:hidden {{ $band ? '' : 'lg:rounded-t-xl' }} {{ $bar ? $bar . ' text-white' : 'border-b border-border bg-card/90 backdrop-blur' }}">
            <button type="button" class="grid size-8 place-items-center rounded-md lg:hidden {{ $bar ? 'text-white/80 hover:bg-white/10 hover:text-white' : 'text-muted-foreground hover:bg-muted hover:text-foreground' }}"
                    @click="nav = true" aria-label="Open menu" aria-controls="sidebar" :aria-expanded="nav">
                <x-icon name="menu" class="size-[18px]" />
            </button>
            <nav aria-label="Breadcrumb" class="min-w-0 flex-1">
                <ol class="flex min-w-0 items-center gap-1.5 text-[13px]">
                    @foreach($crumbs as $crumb)
                        <li class="flex min-w-0 items-center gap-1.5 {{ $loop->last ? ($bar ? 'font-medium text-white' : 'font-medium text-foreground') : ($bar ? 'text-white/70 max-sm:hidden' : 'text-muted-foreground max-sm:hidden') }}">
                            @unless($loop->first)<x-icon name="chevron-right" class="size-3.5 {{ $bar ? 'text-white/50' : 'text-subtle' }}" />@endunless
                            <span class="truncate">{{ $crumb }}</span>
                        </li>
                    @endforeach
                </ol>
            </nav>
            @yield('topbar')
            <a href="{{ route('notifications.index') }}" class="relative grid size-8 place-items-center rounded-md {{ $bar ? 'text-white/85 hover:bg-white/10 hover:text-white' : 'text-muted-foreground hover:bg-muted hover:text-foreground' }}"
               aria-label="Notifications{{ $unread ? ", {$unread} unread" : '' }}">
                <x-icon name="bell" class="size-[18px]" />
                @if($unread > 0)<span class="absolute right-1.5 top-1.5 size-2 rounded-full {{ $bar ? 'bg-white ring-2 ring-primary' : 'bg-primary ring-2 ring-card' }}"></span>@endif
            </a>
        </header>

        <main class="w-full flex-1 px-4 py-5 lg:px-6 lg:py-6 print:p-0">
            @php
                $showErrors = $errors->any() && ! $errors->has('__hidden');
                // A page that shows its own confirmation (an 'own-flash' section) keeps 'success' for itself.
                $ownFlash = trim($__env->yieldContent('own-flash')) !== '';
            @endphp
            @if((session('success') && ! $ownFlash) || session('error') || session('status') || $showErrors)
                {{-- A band pulls itself up over the padding, so the message needs that much more room above one. --}}
                <div class="space-y-3 {{ $bar ? 'mb-10 lg:mb-11' : 'mb-5' }}">
                    @if(session('success') && ! $ownFlash)<x-alert tone="ok">{{ session('success') }}</x-alert>@endif
                    @if(session('error'))<x-alert tone="danger">{{ session('error') }}</x-alert>@endif
                    @if(session('status'))<x-alert tone="info">{{ session('status') }}</x-alert>@endif
                    @if($showErrors)
                        <x-alert tone="danger" :title="$errors->count() . ' ' . Str::plural('problem', $errors->count()) . ' with what was submitted'">
                            <ul class="list-disc space-y-0.5 pl-4">@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul>
                        </x-alert>
                    @endif
                </div>
            @endif

            @yield('content')
        </main>
    </div>
</div>

@stack('scripts')
</body>
</html>
