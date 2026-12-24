@extends('layouts.app')

{{--
    Writing an email: who it is for, then the words, with the real email beside them as it will
    arrive. The number of people is worked out by the server as the choices change, and is agreed
    to in the window before anything goes (resources/js/email-compose.js).
--}}

@php
    $action = $email->exists ? route('admin.emails.update', $email) : route('admin.emails.store');
    $card = 'overflow-hidden rounded-[18px] border border-border bg-card shadow-lift';
    $head = 'border-b border-border bg-muted px-5 py-3.5';
    $h2 = 'text-[16px] font-semibold tracking-[-0.015em]';
    $pick = 'flex cursor-pointer items-center gap-3 rounded-xl border border-border px-3.5 py-2.5 text-[13.5px] hover:bg-muted has-[:checked]:border-office has-[:checked]:bg-office-soft';
@endphp

@section('title', $email->subject ?: 'Write an email')
@section('context', 'Administration · Emails · ' . ($email->exists ? 'Draft' : 'New'))
@section('topbar-colour', 'bg-office')

@section('content')
<form method="POST" action="{{ $action }}" x-ref="form" x-data="emailCompose({ url: @js(route('admin.emails.preview')) })" @input="changed()" @change="changed()" @submit="leaving = true" @keydown.escape.window="asking = false">
    @csrf @if($email->exists) @method('PUT') @endif
    <input type="hidden" name="expect" :value="count">

    <div class="-mx-4 -mt-5 bg-office px-7 pb-[96px] pt-6 text-white lg:-mx-6 lg:-mt-6">
        <a href="{{ route('admin.emails.index') }}" class="inline-flex items-center gap-1.5 text-[13px] text-office-bright hover:text-white"><x-icon name="arrow-left" class="size-3.5" />Emails</a>
        <h1 class="mt-3 text-[34px] font-semibold leading-[1.12] tracking-[-0.03em] text-white">{{ $email->exists ? 'Finish your email' : 'Write an email' }}</h1>
        <p class="mt-2 text-[15px] text-office-bright">Each person gets their own copy and sees nobody else's address.</p>
    </div>

    <div class="sticky top-12 z-20 -mt-[68px] mb-5 flex flex-wrap items-center gap-x-4 gap-y-2 rounded-[14px] border border-border bg-card px-5 py-3 shadow-lift">
        <p class="min-w-0 basis-full text-[14px] sm:flex-1 sm:basis-0" aria-live="polite"><span x-show="count === null">Counting…</span><span x-cloak x-show="count !== null"><b class="font-semibold tabular-nums" x-text="people(count)"></b> will get this<span x-show="optout > 0" class="text-muted-foreground" x-text="'. Left out: ' + optout + ' who asked us to stop'"></span></span></p>
        <x-button type="submit" name="do" value="draft">Save draft</x-button>
        <x-button type="submit" name="do" value="test">Send me a test</x-button>
        <x-button variant="primary" icon="send" @click="ask()" x-bind:disabled="!count">Check and send</x-button>
    </div>

    <div class="grid items-start gap-5 xl:grid-cols-[minmax(0,1fr)_minmax(0,560px)]">
        <div class="min-w-0 space-y-5">
            <section class="{{ $card }}" aria-labelledby="who-title">
                <header class="{{ $head }}"><h2 id="who-title" class="{{ $h2 }}">Who it is for</h2><p class="text-[13px] text-muted-foreground">Tick as many as you need. Someone on two lists still gets one email.</p></header>
                <div class="space-y-5 p-5">
                    @include('admin.emails.partials.calls')

                    <fieldset><legend class="label mb-2">Your lists</legend>
                        <div class="grid gap-2 sm:grid-cols-2">@foreach($lists as $l)<label class="{{ $pick }}"><input type="checkbox" name="audience[lists][]" value="{{ $l->id }}" class="checkbox" @checked(in_array($l->id, $audience['lists'], true))><span class="min-w-0 flex-1 truncate">{{ $l->name }}</span><span class="tabular-nums text-muted-foreground">{{ number_format($l->contacts_count) }}</span></label>@endforeach
                            <button type="submit" name="do" value="bring" class="flex items-center gap-3 rounded-xl border border-dashed border-input px-3.5 py-2.5 text-left text-[13.5px] font-medium hover:border-office hover:bg-office-soft"><x-icon name="upload" class="size-4" />Bring in a list</button></div>
                    </fieldset>

                    <x-field label="Or type addresses" name="extra" optional help="Separate them with commas, or put one on each line. Names are welcome.">
                        <textarea id="extra" name="extra" rows="2" class="textarea" spellcheck="false" placeholder="amina@example.org, Peter Moshi &lt;peter@example.org&gt;">{{ old('extra') }}</textarea>
                        <span x-cloak x-show="unread.length" class="error-text" x-text="'No email address in: ' + unread.slice(0, 3).join('; ')"></span>
                    </x-field>

                    <fieldset><legend class="label mb-2">People in the portal, by role</legend>
                        <div class="grid gap-2 sm:grid-cols-2">@foreach($roles as [$key, $label, $n])<label class="{{ $pick }}"><input type="checkbox" name="audience[roles][]" value="{{ $key }}" class="checkbox" @checked(in_array($key, $audience['roles'], true))><span class="min-w-0 flex-1 truncate">{{ $label }}</span><span class="tabular-nums text-muted-foreground">{{ $n }}</span></label>@endforeach</div>
                    </fieldset>

                    @if($picked->isNotEmpty())
                        <fieldset><legend class="label mb-2">Chosen people <span class="font-normal text-muted-foreground">(untick to leave someone out)</span></legend>
                            <div class="max-h-56 overflow-y-auto rounded-xl border border-border">@foreach($picked as $p)<label class="flex cursor-pointer items-center gap-3 border-b border-gray-100 px-3.5 py-2 text-[13px] last:border-0 hover:bg-muted"><input type="checkbox" name="audience[people][]" value="{{ $p->id }}" class="checkbox" checked><span class="min-w-0 flex-1 truncate">{{ $p->displayName() ?? $p->email }}</span>@if($p->displayName())<span class="min-w-0 truncate text-muted-foreground">{{ $p->email }}</span>@endif</label>@endforeach</div>
                        </fieldset>
                    @endif

                    <label class="{{ $pick }}"><input type="checkbox" name="audience[everyone]" value="1" class="checkbox" @checked($audience['everyone'])><span class="flex-1 font-medium">Everyone in the address book</span><span class="tabular-nums text-muted-foreground">{{ number_format($everyone) }}</span></label>
                </div>
            </section>

            <section class="{{ $card }}" aria-labelledby="words-title">
                <header class="{{ $head }}"><h2 id="words-title" class="{{ $h2 }}">The message</h2></header>
                <div class="space-y-5 p-5">
                    <x-field label="Subject" name="subject"><input id="subject" name="subject" class="input" maxlength="255" value="{{ old('subject', $email->subject) }}"></x-field>
                    <div class="grid items-end gap-4 sm:grid-cols-2">
                        <x-field label="Greeting" name="greeting"><input id="greeting" name="greeting" class="input" maxlength="60" value="{{ old('greeting', $email->greeting ?? 'Dear') }}" placeholder="Dear"></x-field>
                        <label class="flex h-9 cursor-pointer items-center gap-3 text-[13.5px]"><input type="hidden" name="greet_by_name" value="0"><input type="checkbox" name="greet_by_name" value="1" class="switch" @checked(old('greet_by_name', $email->greet_by_name))>Followed by each person's name</label>
                    </div>
                    <x-field label="Message" name="body" help="The greeting goes above it by itself. Leave an empty line between paragraphs, and start a line with - for a list.">
                        <textarea id="body" name="body" rows="12" class="textarea min-h-[260px]" maxlength="20000">{{ old('body', $email->body) }}</textarea>
                    </x-field>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <x-field label="Button" name="button_label" optional><input id="button_label" name="button_label" class="input" maxlength="60" value="{{ old('button_label', $email->button_label) }}" placeholder="Read the call"></x-field>
                        <x-field label="The page it opens" name="button_url" optional><input id="button_url" name="button_url" type="url" class="input" maxlength="500" value="{{ old('button_url', $email->button_url) }}" placeholder="https://"></x-field>
                    </div>
                    <x-field label="Replies go to" name="reply_to" optional><input id="reply_to" name="reply_to" type="email" class="input" value="{{ old('reply_to', $email->reply_to) }}"></x-field>
                </div>
            </section>
        </div>

        <section class="{{ $card }} xl:sticky xl:top-[124px]" aria-labelledby="look-title">
            <header class="{{ $head }}"><h2 id="look-title" class="{{ $h2 }}">As it will arrive</h2></header>
            <iframe title="Preview of the email" sandbox="allow-same-origin" class="h-[calc(100vh-200px)] min-h-[480px] w-full bg-gray-200" :srcdoc="html"></iframe>
        </section>
    </div>

    <div x-cloak x-show="asking" x-transition.opacity class="fixed inset-0 z-[60] grid place-items-center bg-foreground/50 p-6" @click.self="asking = false" role="dialog" aria-modal="true" aria-labelledby="ask-title">
        <div class="w-full max-w-[480px] rounded-[18px] bg-card p-6 shadow-pop">
            <h2 id="ask-title" class="text-xl font-semibold tracking-[-0.015em]" x-text="'Send this to ' + people(count) + '?'"></h2>
            <ul x-show="to.length" class="mt-3 max-h-40 space-y-1.5 overflow-y-auto rounded-xl bg-office-soft px-3.5 py-3 text-[13.5px] font-medium"><template x-for="line in to" :key="line"><li x-text="line"></li></template></ul>
            <p class="mt-3 text-[14px] text-gray-700">"<span x-text="subject"></span>" starts going out straight away. An email that has gone cannot be called back.</p>
            <div class="mt-6 flex justify-end gap-2">
                <x-button size="lg" x-ref="no" @click="asking = false">Not yet</x-button>
                <x-button type="submit" name="do" value="send" variant="primary" size="lg" icon="send"><span x-text="'Send to ' + people(count)"></span></x-button>
            </div>
        </div>
    </div>
</form>
@endsection
