@extends('layouts.app')

{{--
    Bringing in a list, from anywhere and for any purpose. A file, a paste or typing all end in the
    same table, where the person says what each column holds and puts rows right before anything is
    saved (resources/js/email-list.js). Reading a file saves nothing.
--}}

@php
    $columns = \App\Services\Email\ListReader::COLUMNS;
    $card = 'overflow-hidden rounded-[18px] border border-border bg-card shadow-lift';
    $cell = 'h-9 w-full min-w-0 border-0 bg-transparent px-3 text-[13.5px] placeholder:text-muted-foreground/70 focus:outline-none focus:ring-2 focus:ring-inset focus:ring-office';
@endphp

@section('title', 'Bring in a list')
@section('context', 'Administration · Emails · Bring in a list')
@section('topbar-colour', 'bg-office')

@section('content')
<div x-data="emailList({ readUrl: @js(route('admin.emails.people.read')), saveUrl: @js(route('admin.emails.people.store')), draft: @js($draft?->id), list: @js($lists->contains('id', $picked) ? (string) $picked : '') })">
    <div class="-mx-4 -mt-5 bg-office px-7 pb-[96px] pt-6 text-white lg:-mx-6 lg:-mt-6">
        <a href="{{ $draft ? route('admin.emails.show', $draft) : route('admin.emails.people') }}" class="inline-flex items-center gap-1.5 text-[13px] text-office-bright hover:text-white"><x-icon name="arrow-left" class="size-3.5" />{{ $draft ? 'Your email' : 'Address book' }}</a>
        <h1 class="mt-3 text-[34px] font-semibold leading-[1.12] tracking-[-0.03em] text-white" x-text="rows.length ? 'Check the list' : 'Bring in a list'">Bring in a list</h1>
        <p class="mt-2 text-[15px] text-office-bright" x-text="rows.length ? 'Change anything that is wrong. Nothing is saved yet, and nobody is emailed.' : 'Any names and email addresses, from anywhere. You check them before they are saved.'">Any names and email addresses, from anywhere. You check them before they are saved.</p>
    </div>

    <div class="-mt-[68px] space-y-5">
        <div x-cloak x-show="error" role="alert" class="rounded-[14px] border border-danger/30 bg-danger-soft px-5 py-3 text-[14px] text-danger-ink shadow-lift" x-text="error"></div>

        {{-- 1. Where the list comes from. --}}
        <div x-show="! rows.length" class="grid items-stretch gap-5 lg:grid-cols-2">
            <section class="{{ $card }} flex flex-col p-5" aria-labelledby="file-title">
                <h2 id="file-title" class="text-[16px] font-semibold tracking-[-0.015em]">From a file</h2>
                <label class="mt-3 flex flex-1 cursor-pointer flex-col items-center justify-center gap-1 rounded-[14px] border-2 border-dashed px-6 py-12 text-center focus-within:ring-2 focus-within:ring-office"
                       :class="over ? 'border-office bg-office-soft' : 'border-input hover:border-office hover:bg-office-soft'" @dragover.prevent="over = true" @dragleave="over = false" @drop.prevent="over = false; open($event.dataTransfer.files[0])">
                    <span class="mb-2 grid size-12 place-items-center rounded-[12px] bg-office text-white"><x-icon name="upload" class="size-5" /></span>
                    <span class="text-[15px] font-semibold" x-text="busy ? 'Reading…' : 'Choose an Excel or CSV file'">Choose an Excel or CSV file</span>
                    <span class="text-[13px] text-muted-foreground">or drop it here. Any columns, in any order.</span>
                    <input type="file" class="sr-only" accept=".xlsx,.xlsm,.csv,.tsv,.txt" :disabled="busy" @change="open($event.target.files[0]); $event.target.value = ''">
                </label>
            </section>
            <section class="{{ $card }} flex flex-col p-5" aria-labelledby="paste-title">
                <h2 id="paste-title" class="text-[16px] font-semibold tracking-[-0.015em]">Paste it</h2>
                <label for="paste" class="sr-only">Names and email addresses</label>
                <textarea id="paste" x-model="text" class="textarea mt-3 min-h-[180px] flex-1 text-[13.5px]" spellcheck="false" placeholder="Copy the cells from Excel, or addresses from an email or a web page, and paste them here."></textarea>
                <div class="mt-3 flex flex-wrap items-center justify-between gap-3">
                    <button type="button" class="text-[13.5px] font-medium text-primary hover:underline" @click="type()">Type them one by one</button>
                    <x-button variant="primary" x-bind:disabled="busy || ! text.trim()" @click="paste()">Read this</x-button>
                </div>
            </section>
        </div>

        {{-- 2. What was read, to put right. --}}
        <div x-cloak x-show="rows.length" class="grid grid-cols-[minmax(0,1fr)] items-start gap-5 xl:grid-cols-[minmax(0,1fr)_320px]">
            <section class="{{ $card }} min-w-0" aria-label="The list">
                <header class="flex flex-wrap items-center gap-2 border-b border-border bg-muted px-4 py-3">
                    <button type="button" class="h-8 rounded-lg px-3 text-[13px] font-medium" :class="only ? 'hover:bg-gray-200/60' : 'bg-office text-white'" @click="only = false; page = 0">All <span class="tabular-nums opacity-70" x-text="number(rows.length)"></span></button>
                    <button type="button" x-show="bad || only" class="h-8 rounded-lg px-3 text-[13px] font-medium" :class="only ? 'bg-office text-white' : 'text-danger-ink hover:bg-danger-soft'" @click="only = true; page = 0; hold()">No email address <span class="tabular-nums opacity-70" x-text="number(bad)"></span></button>
                    <span class="ml-auto flex gap-2">
                        <x-button size="sm" icon="plus" @click="add()">Add a row</x-button>
                        <x-button size="sm" variant="ghost" @click="again()">Start again</x-button>
                    </span>
                </header>
                <div class="relative overflow-x-auto">
                    <table class="w-full border-collapse">
                        <thead><tr class="border-b border-border text-left">
                            <th class="w-12 px-3 text-right text-[12px] font-normal text-muted-foreground"><span class="sr-only">Row</span></th>
                            <template x-for="(holds, c) in columns" :key="c">
                                <th class="border-l border-gray-100 p-2" :class="holds ? 'min-w-[190px]' : 'min-w-[116px]'"><select class="select select-sm w-full font-semibold" :class="holds ? '' : 'text-muted-foreground'" :aria-label="'What column ' + (c + 1) + ' holds'" :value="holds" @change="name(c, $event.target.value)">
                                    @foreach($columns as $key => $label)<option value="{{ $key }}" :selected="holds === @js($key)">{{ $label }}</option>@endforeach
                                </select></th>
                            </template>
                            <th class="w-10"><span class="sr-only">Remove</span></th>
                        </tr></thead>
                        <tbody>
                            <template x-for="row in seen" :key="row.id">
                                <tr class="border-b border-gray-100 last:border-0" :class="bad && ! row.ok ? 'bg-danger-soft' : ''">
                                    <td class="px-3 text-right text-[12px] tabular-nums text-muted-foreground" x-text="row.n"></td>
                                    <template x-for="(holds, c) in columns" :key="c">
                                        <td class="border-l border-gray-100 p-0"><input class="{{ $cell }}" :class="holds ? '' : 'text-muted-foreground line-through decoration-gray-300'" :value="row.cells[c]" :aria-label="'Row ' + row.n + ', column ' + (c + 1)" :placeholder="typed ? hint(holds) : ''" @input="row.cells[c] = $event.target.value; check(row)" @keydown.enter.prevent="next(row, c)" @paste="spill($event, row, c)"></td>
                                    </template>
                                    <td class="px-1 text-center"><button type="button" class="grid size-8 place-items-center rounded-md text-muted-foreground hover:bg-danger-soft hover:text-danger-ink" @click="remove(row)" :aria-label="'Remove row ' + row.n"><x-icon name="x" class="size-4" /></button></td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>
                <footer x-show="pages > 1" class="flex items-center justify-between gap-3 border-t border-border bg-muted px-4 py-3 text-[13px]">
                    <x-button size="sm" icon="chevron-left" x-bind:disabled="page === 0" @click="page--">Back</x-button>
                    <span class="tabular-nums text-muted-foreground" x-text="'Page ' + (page + 1) + ' of ' + number(pages)"></span>
                    <x-button size="sm" x-bind:disabled="page >= pages - 1" @click="page++">Next</x-button>
                </footer>
            </section>

            <section class="{{ $card }} xl:sticky xl:top-[72px]" aria-labelledby="save-title">
                <header class="border-b border-border bg-muted px-5 py-3.5"><h2 id="save-title" class="text-[16px] font-semibold tracking-[-0.015em]"><span class="tabular-nums" x-text="people(good)"></span> to save</h2>
                    <p class="text-[13px] text-muted-foreground" x-show="twice || bad"><span x-show="twice" x-text="number(twice) + (twice === 1 ? ' address is' : ' addresses are') + ' here more than once and saved once. '"></span><span x-show="bad" x-text="number(bad) + (bad === 1 ? ' row has' : ' rows have') + ' no email address and will be left out.'"></span></p></header>
                <div class="space-y-4 p-5">
                    @if($lists->isNotEmpty())
                        <x-field label="Save them on" for="list">
                            <select id="list" class="select" x-model="list"><option value="">A new list</option>@foreach($lists as $l)<option value="{{ $l->id }}">{{ $l->name }}</option>@endforeach</select>
                        </x-field>
                    @endif
                    <div x-show="! list"><x-field label="Name of the list" for="new_list" optional>
                        <input id="new_list" class="input" maxlength="80" x-model="title" placeholder="Conference guests">
                    </x-field></div>
                    @if($draft)
                        <x-button variant="primary" size="lg" class="w-full" x-bind:disabled="busy || ! good" @click="save('write')">Save and go back to the email</x-button>
                    @else
                        <x-button variant="primary" size="lg" class="w-full" x-bind:disabled="busy || ! good" @click="save('write')">Save and write to them</x-button>
                        <x-button size="lg" class="w-full" x-bind:disabled="busy || ! good" @click="save('save')">Save the list</x-button>
                    @endif
                </div>
            </section>
        </div>
    </div>
</div>
@endsection
