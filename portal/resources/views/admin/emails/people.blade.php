@extends('layouts.app')

{{--
    The address book: everyone GMU can write to, in the portal or not. The lists are the filter, on
    the left. Tick people to write to them or put them on a list; a list's own actions head it.
--}}

@php
    $link = fn (array $q = []) => route('admin.emails.people', array_filter($q));
    $keep = array_filter(['list' => $list?->id, 'show' => $show, 'search' => $term]);
    $tabs = [[null, 'Everyone', $counts['all']], ['portal', 'With a portal account', $counts['portal']], ['stopped', 'Asked us to stop', $counts['stopped']]];
@endphp

@section('title', 'Address book')
@section('context', 'Administration · Emails · Address book')
@section('topbar-colour', 'bg-office')

@section('content')
<div class="-mx-4 -mt-5 bg-office px-7 pb-[96px] pt-6 text-white lg:-mx-6 lg:-mt-6">
    <div class="flex flex-wrap items-end justify-between gap-x-8 gap-y-4">
        <div class="min-w-0">
            <h1 class="text-[34px] font-semibold leading-[1.12] tracking-[-0.03em] text-white">Address book</h1>
            <p class="mt-2 text-[15px] text-office-bright">Everyone you can write to, and the lists they are on.</p>
        </div>
        <a href="{{ route('admin.emails.people.create', array_filter(['list' => $list?->id])) }}" class="inline-flex h-11 shrink-0 items-center gap-2 rounded-xl bg-white px-5 text-[14px] font-semibold text-office hover:bg-office-soft focus-visible:ring-white"><x-icon name="upload" class="size-4" />Bring in a list</a>
    </div>
    <div class="flex flex-wrap items-center justify-between gap-3">
        @include('admin.emails.partials.tabs', ['on' => 'people'])
        <form method="GET" role="search" class="mt-5">
            @foreach(['list' => $list?->id, 'show' => $show] as $k => $v)@if($v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif @endforeach
            <label class="relative flex items-center"><span class="sr-only">Search the address book</span><x-icon name="search" class="pointer-events-none absolute left-3 size-4 text-muted-foreground" />
                <input type="search" name="search" value="{{ $term }}" placeholder="Name, email or organisation" class="h-[38px] w-72 max-w-full rounded-[10px] border-0 bg-white pl-9 pr-3 text-[13.5px] text-foreground placeholder:text-muted-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white focus-visible:ring-offset-2 focus-visible:ring-offset-office"></label>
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
            <p class="px-3 pb-2 text-[13px] text-muted-foreground">None yet. You name one when you bring in a list.</p>
        @endforelse
    </nav>

    <section class="min-w-0 rounded-[18px] border border-border bg-card shadow-lift" aria-label="People" x-data="{ n: 0, fix: null, count() { this.n = this.$root.querySelectorAll('[data-person]:checked').length }, all(on) { this.$root.querySelectorAll('[data-person]').forEach((box) => box.checked = on); this.count() } }">
        @if($list)
            <header class="flex flex-wrap items-center gap-3 rounded-t-[18px] border-b border-border bg-muted px-5 py-3">
                <form method="POST" action="{{ route('admin.emails.lists.update', $list) }}" class="flex min-w-0 basis-full items-center gap-2 sm:flex-1 sm:basis-0">@csrf @method('PATCH')
                    <label for="list-name" class="sr-only">Name of the list</label>
                    <input id="list-name" name="name" value="{{ old('name', $list->name) }}" required maxlength="80" class="input max-w-[280px] font-semibold">
                    <x-button type="submit">Rename</x-button>
                </form>
                @if($people->total())<x-button variant="primary" icon="pen-line" :href="route('admin.emails.create', ['list' => $list->id])">Write to this list</x-button>@endif
                <x-button icon="upload" :href="route('admin.emails.people.create', ['list' => $list->id])">Add to it</x-button>
                <x-dropdown align="right" width="w-64">
                    <x-slot:trigger><x-button icon="trash">Delete</x-button></x-slot:trigger>
                    <form method="POST" action="{{ route('admin.emails.lists.destroy', $list) }}">@csrf @method('DELETE')
                        <button class="block w-full rounded-md px-3 py-2 text-left text-[13px] hover:bg-muted" onclick="return confirm('Delete this list? Its people stay in the address book.')"><b class="block font-medium">Only the list</b>Its people stay in the address book.</button>
                        <button name="people" value="1" class="block w-full rounded-md px-3 py-2 text-left text-[13px] hover:bg-danger-soft" onclick="return confirm('Delete this list and everyone who is only on it? This cannot be undone.')"><b class="block font-medium text-danger-ink">The list and its people</b>Anyone on another list, or with a portal account, stays.</button>
                    </form>
                </x-dropdown>
            </header>
        @endif

        @if($people->isEmpty())
            <x-empty icon="users" :title="$keep ? 'Nobody here' : 'The address book is empty'">{{ $keep ? 'Nobody matches what you chose.' : 'Bring in the names and email addresses you have. People with a portal account appear by themselves.' }}
                <x-slot:action><x-button variant="primary" icon="upload" :href="route('admin.emails.people.create', array_filter(['list' => $list?->id]))">Bring in a list</x-button></x-slot:action></x-empty>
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
                            <span class="w-[130px]">
                                @if($p->opted_out_at)<x-badge tone="danger">Asked us to stop</x-badge>
                                @elseif($p->user)<x-badge tone="neutral">Portal account</x-badge>@endif
                            </span>
                            <span class="w-[52px] text-right">
                                @unless($p->user)<x-button variant="ghost" size="sm" @click="fix = {{ json_encode(['url' => route('admin.emails.people.update', $p), 'name' => $p->name, 'email' => $p->email, 'centre' => $p->centre], JSON_HEX_QUOT | JSON_HEX_APOS | JSON_HEX_TAG | JSON_HEX_AMP) }}" aria-label="Correct {{ $p->displayName() ?? $p->email }}">Edit</x-button>@endunless
                            </span>
                        </li>
                    @endforeach
                </ul>
            </form>
            @if($people->hasPages())<div class="border-t border-border bg-muted px-5 py-3">{{ $people->links() }}</div>@endif
        @endif

        <div x-cloak x-show="fix" x-transition.opacity class="fixed inset-0 z-[60] grid place-items-center bg-foreground/50 p-6" @click.self="fix = null" @keydown.escape.window="fix = null" role="dialog" aria-modal="true" aria-labelledby="fix-title">
            <form method="POST" :action="fix?.url" class="w-full max-w-[440px] space-y-4 rounded-[18px] bg-card p-6 shadow-pop">
                @csrf @method('PATCH')
                <h2 id="fix-title" class="text-xl font-semibold tracking-[-0.015em]">Correct their details</h2>
                <x-field label="Name" for="fix-name"><input id="fix-name" name="name" class="input" maxlength="255" :value="fix?.name"></x-field>
                <x-field label="Email" for="fix-email"><input id="fix-email" name="email" type="email" required class="input" maxlength="255" :value="fix?.email"></x-field>
                <x-field label="Organisation" for="fix-centre"><input id="fix-centre" name="centre" class="input" maxlength="255" :value="fix?.centre"></x-field>
                <div class="flex justify-end gap-2"><x-button size="lg" @click="fix = null">Cancel</x-button><x-button type="submit" variant="primary" size="lg">Save</x-button></div>
            </form>
        </div>
    </section>
</div>
@endsection
