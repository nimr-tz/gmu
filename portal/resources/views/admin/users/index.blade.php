@extends('layouts.app')

{{--
    Everyone with an account and the roles they hold (the owner, 22 Dec 2026: a person may hold
    several). The roles are the filter, on the left; each person shows all of theirs, and Change
    roles opens the cards to tick.
--}}

@php
    use App\Support\RoleLook as R;
    $link = fn (array $query = []) => route('admin.users.index', array_filter($query + ['search' => request('search')]));
    $tabs = [
        [$link(), 'Everyone', $counts['total'], ! $show && ! $inactive],
        [$link(['role' => 'none']), 'No role yet', $counts['none'], $show === 'none'],
        [$link(['status' => 'inactive']), 'Deactivated', $counts['inactive'], $inactive],
    ];
    $picked = $roles->firstWhere(0, $show);
@endphp

@section('title', 'People and roles')
@section('context', 'Administration · People and roles')
@section('topbar-colour', 'bg-office')

@section('content')
<div class="-mx-4 -mt-5 bg-office px-7 pb-[96px] pt-6 text-white lg:-mx-6 lg:-mt-6">
    <div class="flex flex-wrap items-end justify-between gap-x-8 gap-y-4">
        <div class="min-w-0">
            <h1 class="text-[34px] font-semibold leading-[1.12] tracking-[-0.03em] text-white">People and roles</h1>
            <p class="mt-2 text-[15px] text-office-bright">{{ $counts['total'] }} {{ Str::plural('person', $counts['total']) }}{{ $counts['several'] ? ', ' . $counts['several'] . ' with more than one role' : '' }}. {{ $sso ? 'People appear here when they first sign in with NREIMS, or when you add them.' : 'Accounts are created here.' }}</p>
        </div>
        <a href="{{ route('admin.users.create') }}" class="inline-flex h-11 shrink-0 items-center gap-2 rounded-xl bg-white px-5 text-[14px] font-semibold text-office hover:bg-office-soft focus-visible:ring-white"><x-icon name="user-plus" class="size-4" />{{ $sso ? 'Add a person' : 'Create an account' }}</a>
    </div>
    <div class="mt-5 flex flex-wrap items-center justify-between gap-3">
        <nav class="inline-flex max-w-full gap-0.5 overflow-x-auto rounded-[10px] bg-white/15 p-[3px]" aria-label="Show">
            @foreach($tabs as [$url, $label, $n, $on])
                @if($on || $n)
                    <a href="{{ $url }}" @if($on) aria-current="page" @endif class="inline-flex h-8 items-center gap-1.5 whitespace-nowrap rounded-[8px] px-3 text-[13px] font-medium focus-visible:ring-white {{ $on ? 'bg-white text-office' : 'text-white hover:bg-white/10' }}">{{ $label }}<span class="text-[12px] tabular-nums">{{ $n }}</span></a>
                @endif
            @endforeach
        </nav>
        <form method="GET" role="search">
            @if($show)<input type="hidden" name="role" value="{{ $show }}">@endif
            @if($inactive)<input type="hidden" name="status" value="inactive">@endif
            <label class="relative flex items-center"><span class="sr-only">Search people</span><x-icon name="search" class="pointer-events-none absolute left-3 size-4 text-muted-foreground" />
                <input type="search" name="search" value="{{ request('search') }}" placeholder="Name, email, centre or department" class="h-[38px] w-80 max-w-full rounded-[10px] border-0 bg-white pl-9 pr-3 text-[13.5px] text-foreground placeholder:text-muted-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white focus-visible:ring-offset-2 focus-visible:ring-offset-office"></label>
        </form>
    </div>
</div>

<div class="-mt-[68px] grid items-start gap-5 lg:grid-cols-[272px_minmax(0,1fr)]">
    <nav aria-label="Roles" class="overflow-hidden rounded-[18px] border border-border bg-card p-2 shadow-lift">
        <p class="px-2.5 pb-1.5 pt-2 text-[13px] font-medium text-muted-foreground">People by role</p>
        @foreach($roles as [$key, $label, $n])
            @php $on = $show === $key; @endphp
            <a href="{{ $on ? $link() : $link(['role' => $key]) }}" @if($on) aria-current="page" @endif
               class="flex items-center gap-3 rounded-xl px-2.5 py-2 text-[13.5px] {{ $on ? 'bg-office-soft font-semibold ring-1 ring-inset ring-office-edge' : 'hover:bg-muted' }}">
                <x-role-mark :role="$key" size="sm" />
                <span class="min-w-0 flex-1 leading-snug">{{ $label }}</span>
                <span class="tabular-nums {{ $n ? 'font-semibold' : 'text-muted-foreground' }}">{{ $n }}</span>
            </a>
        @endforeach
    </nav>

    <section class="min-w-0 overflow-hidden rounded-[18px] border border-border bg-card shadow-lift" aria-label="People">
        @if($picked)
            <header class="flex flex-wrap items-center gap-3 border-b border-border bg-muted px-5 py-3.5">
                <x-role-mark :role="$picked[0]" />
                <div class="min-w-0 flex-1"><h2 class="text-[16px] font-semibold tracking-[-0.015em]">{{ $picked[1] }}</h2><p class="text-[13px] text-muted-foreground">{{ R::about($picked[0]) }}</p></div>
                <a href="{{ $link() }}" class="inline-flex items-center gap-1 text-[13px] font-medium text-gray-700 hover:text-foreground"><x-icon name="x" class="size-3.5" />Show everyone</a>
            </header>
        @elseif($show === 'none' && $users->isNotEmpty())
            <header class="border-b border-danger-line bg-danger-soft px-5 py-3.5 text-[13.5px] text-danger-ink"><b class="font-semibold">These people can see nothing yet.</b> Give each one at least one role.</header>
        @endif
        <ul>
            @forelse($users as $person)
                <li class="flex flex-wrap items-center gap-x-5 gap-y-3 border-b border-gray-100 px-5 py-3.5 last:border-0 {{ $person->is_active ? '' : 'bg-gray-50' }}">
                    <a href="{{ route('admin.users.show', $person) }}" class="group flex min-w-0 flex-[1_1_240px] items-center gap-3.5">
                        <span class="grid size-10 shrink-0 place-items-center rounded-full text-[13px] font-semibold {{ R::avatar($person->id) }}">{{ R::initials($person->name) }}</span>
                        <span class="min-w-0 leading-snug">
                            <span class="block truncate text-[14.5px] font-semibold tracking-[-0.01em] group-hover:underline">{{ $person->name }}</span>
                            <span class="block truncate text-[13px] text-muted-foreground">{{ $person->email }}</span>
                        </span>
                    </a>
                    <x-role-chips :user="$person" class="flex-[1_1_220px]" />
                    <span class="w-[150px] text-[12.5px] leading-snug text-muted-foreground">
                        @if(! $person->is_active)<b class="font-medium text-foreground">Deactivated</b><br>Cannot sign in
                        @elseif($person->last_login_at)Last signed in<br>{{ $person->last_login_at->format('j M Y') }}
                        @else<span class="font-medium text-foreground">Not signed in yet</span>@endif
                    </span>
                    @can('update', $person)
                        <a href="{{ route('admin.users.edit', $person) }}" aria-label="Change roles for {{ $person->name }}" class="inline-flex h-9 items-center rounded-lg border border-input bg-card px-3.5 text-[13px] font-medium hover:bg-gray-100">Change roles</a>
                    @else
                        <span class="w-[104px] text-[12px] leading-snug text-muted-foreground">Managed by an administrator</span>
                    @endcan
                </li>
            @empty
                <li class="px-5 py-12 text-center"><p class="text-[15px] font-semibold">{{ $picked && ! request('search') ? 'Nobody has this role yet' : 'Nobody matches' }}</p><p class="mt-1 text-[13.5px] text-muted-foreground">{{ $picked && ! request('search') ? 'Open a person and tick it to give it to them.' : 'Try another name, or show everyone.' }}</p></li>
            @endforelse
        </ul>
        @if($users->hasPages())<div class="border-t border-border bg-muted px-5 py-3">{{ $users->links() }}</div>@endif
    </section>
</div>
@endsection
