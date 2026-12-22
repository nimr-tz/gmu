@extends('layouts.app')

{{--
    The address book: everyone GMU can write to, whether or not they have a portal account. The
    lists are the filter, on the left. Tick people to write to them or put them on a list.
--}}

@php
    use App\Support\RoleLook as R;
    $link = fn (array $q = []) => route('admin.emails.people', array_filter($q));
    $keep = array_filter(['list' => $list?->id, 'show' => $show, 'search' => $term]);
    $tabs = [[null, 'Everyone', $counts['all']], ['not-in', 'Not signed in yet', $counts['not-in']], ['in', 'Signed in', $counts['in']], ['stopped', 'Asked us to stop', $counts['stopped']]];
@endphp

@section('title', 'Address book')
@section('context', 'Administration · Emails · Address book')
@section('topbar-colour', 'bg-office')

@section('content')
<div class="-mx-4 -mt-5 bg-office px-7 pb-[96px] pt-6 text-white lg:-mx-6 lg:-mt-6">
    <div class="flex flex-wrap items-end justify-between gap-x-8 gap-y-4">
        <div class="min-w-0">
            <h1 class="text-[34px] font-semibold leading-[1.12] tracking-[-0.03em] text-white">Address book</h1>
            <p class="mt-2 text-[15px] text-office-bright">The portal recognises someone once they sign in with the same email address.</p>
        </div>
        <a href="{{ route('admin.emails.people.create', array_filter(['list' => $list?->id])) }}" class="inline-flex h-11 shrink-0 items-center gap-2 rounded-xl bg-white px-5 text-[14px] font-semibold text-office hover:bg-office-soft focus-visible:ring-white"><x-icon name="user-plus" class="size-4" />Add people</a>
    </div>
    <div class="flex flex-wrap items-center justify-between gap-3">
        @include('admin.emails.partials.tabs', ['on' => 'people'])
        <form method="GET" role="search" class="mt-5">
            @foreach(['list' => $list?->id, 'show' => $show] as $k => $v)@if($v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif @endforeach
            <label class="relative flex items-center"><span class="sr-only">Search the address book</span><x-icon name="search" class="pointer-events-none absolute left-3 size-4 text-muted-foreground" />
                <input type="search" name="search" value="{{ $term }}" placeholder="Name, email or centre" class="h-[38px] w-72 max-w-full rounded-[10px] border-0 bg-white pl-9 pr-3 text-[13.5px] text-foreground placeholder:text-muted-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white focus-visible:ring-offset-2 focus-visible:ring-offset-office"></label>
        </form>
    </div>
</div>

<div class="-mt-[68px] grid items-start gap-5 lg:grid-cols-[272px_minmax(0,1fr)]">
    <nav aria-label="Show" class="overflow-hidden rounded-[18px] border border-border bg-card p-2 shadow-lift">
        @foreach($tabs as [$key, $label, $n])
            @continue($key === 'stopped' && ! $n)
            @php $on = ! $list && $show === $key; @endphp
            <a href="{{ $link(['show' => $key]) }}" @if($on) aria-current="page" @endif class="flex items-center justify-between gap-3 rounded-xl px-3 py-2 text-[13.5px] {{ $on ? 'bg-office-soft font-semibold ring-1 ring-inset ring-office-edge' : 'hover:bg-muted' }}"><span>{{ $label }}</span><span class="tabular-nums {{ $n ? 'font-semibold' : 'text-muted-foreground' }}">{{ $n }}</span></a>
        @endforeach
        <p class="px-3 pb-1.5 pt-4 text-[13px] font-medium text-muted-foreground">Lists</p>
        @forelse($lists as $l)
            @php $on = $list?->id === $l->id; @endphp
            <a href="{{ $link(['list' => $l->id]) }}" @if($on) aria-current="page" @endif class="flex items-center justify-between gap-3 rounded-xl px-3 py-2 text-[13.5px] {{ $on ? 'bg-office-soft font-semibold ring-1 ring-inset ring-office-edge' : 'hover:bg-muted' }}"><span class="min-w-0 truncate">{{ $l->name }}</span><span class="tabular-nums {{ $l->contacts_count ? 'font-semibold' : 'text-muted-foreground' }}">{{ $l->contacts_count }}</span></a>
        @empty
            <p class="px-3 pb-2 text-[13px] text-muted-foreground">None yet. Name one when you add people, for example "Mwanza Centre".</p>
        @endforelse
    </nav>

    <section class="min-w-0 overflow-hidden rounded-[18px] border border-border bg-card shadow-lift" aria-label="People" x-data="{ n: 0, todo: '', count() { this.n = this.$root.querySelectorAll('[data-person]:checked').length }, all(on) { this.$root.querySelectorAll('[data-person]').forEach((box) => box.checked = on); this.count() } }">
        @if($list)
            <header class="flex flex-wrap items-center gap-3 border-b border-border bg-muted px-5 py-3">
                <form method="POST" action="{{ route('admin.emails.lists.update', $list) }}" class="flex min-w-0 flex-1 items-center gap-2">@csrf @method('PATCH')
                    <label for="list-name" class="sr-only">Name of the list</label>
                    <input id="list-name" name="name" value="{{ old('name', $list->name) }}" required maxlength="80" class="input max-w-[280px] font-semibold">
                    <x-button type="submit">Rename</x-button>
                </form>
                <form method="POST" action="{{ route('admin.emails.lists.destroy', $list) }}" onsubmit="return confirm('Delete this list? Its people stay in the address book.')">@csrf @method('DELETE')<x-button type="submit" variant="ghost" icon="trash">Delete list</x-button></form>
            </header>
        @endif

        @if($people->isEmpty())
            <x-empty icon="users" :title="$keep ? 'Nobody here' : 'The address book is empty'">{{ $keep ? 'Nobody matches what you chose.' : 'Add the email addresses you have. People with a portal account appear by themselves.' }}
                <x-slot:action><x-button variant="primary" icon="user-plus" :href="route('admin.emails.people.create', array_filter(['list' => $list?->id]))">Add people</x-button></x-slot:action></x-empty>
        @else
            <form method="POST" action="{{ route('admin.emails.people.act') }}" x-ref="form">
                @csrf
                <div class="flex min-h-[52px] flex-wrap items-center gap-2 border-b border-border px-5 py-2">
                    <label class="flex items-center gap-3 text-[13px] font-medium"><input type="checkbox" class="checkbox" @change="all($event.target.checked)"><span x-text="n ? n + ' ticked' : 'Tick everyone on this page'">Tick everyone on this page</span></label>
                    <div class="ml-auto flex flex-wrap items-center gap-2" x-cloak x-show="n > 0">
                        <x-button type="submit" name="do" value="write" variant="primary" icon="pen-line">Write to them</x-button>
                        @if($lists->isNotEmpty())
                            <label class="sr-only" for="to-list">List</label>
                            <select id="to-list" name="list" class="select select-sm w-44">@foreach($lists as $l)<option value="{{ $l->id }}" @selected($list?->id === $l->id)>{{ $l->name }}</option>@endforeach</select>
                            <x-button type="submit" name="do" value="list">Add to list</x-button>
                            @if($list)<x-button type="submit" name="do" value="unlist">Take off list</x-button>@endif
                        @endif
                        <x-button type="submit" name="do" value="delete" variant="danger" onclick="return confirm('Remove the ticked people from the address book?')">Remove from book</x-button>
                    </div>
                </div>
                <ul>
                    @foreach($people as $p)
                        <li class="flex flex-wrap items-center gap-x-4 gap-y-2 border-b border-gray-100 px-5 py-3 last:border-0">
                            <input type="checkbox" name="people[]" value="{{ $p->id }}" class="checkbox" data-person @change="count()" aria-label="Tick {{ $p->displayName() ?? $p->email }}">
                            <span class="min-w-0 flex-[1_1_240px] leading-snug">
                                <span class="block truncate text-[14px] font-semibold {{ $p->displayName() ? '' : 'text-muted-foreground' }}">{{ $p->displayName() ?? 'No name given' }}</span>
                                <span class="block truncate text-[13px] text-muted-foreground">{{ $p->email }}</span>
                            </span>
                            <span class="min-w-0 flex-[1_1_180px] text-[13px] leading-snug text-muted-foreground"><span class="block truncate text-foreground">{{ $p->centreName() }}</span>{{ $p->lists->pluck('name')->implode(', ') }}</span>
                            <span class="w-[150px]">
                                @if($p->opted_out_at)<x-badge tone="danger">Asked us to stop</x-badge>
                                @elseif($p->signedIn())<x-badge tone="ok">Signed in</x-badge>
                                @elseif($p->user)<x-badge tone="neutral">Added, not signed in</x-badge>
                                @else<x-badge tone="neutral">Not signed in yet</x-badge>@endif
                            </span>
                            <span class="w-[92px] text-right text-[13px]">
                                @if($p->user)<a href="{{ route('admin.users.show', $p->user) }}" class="font-medium text-primary hover:underline">See roles</a>
                                @else<a href="{{ route('admin.users.create', array_filter(['email' => $p->email, 'name' => $p->name])) }}" class="font-medium text-primary hover:underline" title="Add them now with the roles they will have when they first sign in">Give roles</a>@endif
                            </span>
                        </li>
                    @endforeach
                </ul>
            </form>
            @if($people->hasPages())<div class="border-t border-border bg-muted px-5 py-3">{{ $people->links() }}</div>@endif
        @endif
    </section>
</div>
@endsection
