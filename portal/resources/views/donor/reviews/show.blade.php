@extends('layouts.app')
{{-- A donor reviewer reads and comments. The comments save as they write; GMU sees them only when all are sent. --}}
@php
    use App\Models\DonorReview;
    [, $title, $reads] = DonorReview::KINDS[$review->kind];
    $open = $review->isOpen(); $texts = $review->comments->sortBy('position')->pluck('body')->all(); $icons = ['proposal' => 'file-text', 'budget' => 'wallet', 'cvs' => 'users'];
@endphp
@section('title', $title)
@section('context', 'Donor proposals · Comments')
@section('topbar-colour', 'bg-emerald-700')
@section('content')
<x-donor.band colour="bg-emerald-700" :title="$open ? $title : 'Your comments are with GMU'" :description="$a->name() . '. Led by ' . $a->lead->name . '.'" />
<div class="grid items-start gap-5 lg:grid-cols-[minmax(0,1fr)_330px]">
    <div class="flex min-w-0 flex-col gap-5">
        <x-donor.card lift title="{{ $open ? '1. ' : '' }}Read the {{ $review->kind === 'budget' ? 'budget' : 'proposal' }}"><div class="flex flex-wrap gap-3 px-[22px] py-[18px]">@foreach($reads as $kind)@if($f = $a->file($kind))<x-donor.button kind="plain" :icon="$icons[$kind]" :href="route('donor.applications.files.show', [$a, $f])">{{ $loop->first ? 'Open the ' . $kind : App\Models\DonorApplication::FILES[$kind] }}</x-donor.button>@endif @endforeach</div></x-donor.card>
        @if($open)
            <x-donor.card title="2. Write what needs improving" description="One comment for each point. They are saved as you write, and GMU sees them only when you send them all.">
                <form method="POST" action="{{ route('donor.reviews.save', $review) }}" class="flex flex-col gap-4 px-[22px] py-5" x-ref="form"
                      x-data="{ items: @js(old('comments', $texts) ?: ['', '']), state: '', timer: null,
                          later() { clearTimeout(this.timer); this.state = ''; this.timer = setTimeout(() => this.save(), 900) },
                          async save() { try { const r = await fetch(this.$root.action, { method: 'POST', headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content }, body: JSON.stringify({ comments: this.items }) }); this.state = r.ok ? 'Saved ' + (await r.json()).saved : 'Not saved yet. Keep this page open and try again.' } catch { this.state = 'No connection. Your words are still here; we try again when you type.' } } }">@csrf
                    <template x-for="(text, i) in items" :key="i"><div class="flex gap-3.5"><span class="mt-2 grid size-7 shrink-0 place-items-center rounded-full bg-emerald-100 text-[14px] font-semibold text-emerald-800" aria-hidden="true" x-text="i + 1"></span><textarea name="comments[]" rows="2" class="textarea min-w-0 flex-1 text-[15px]" :aria-label="'Comment ' + (i + 1)" x-model="items[i]" x-on:input="later()" placeholder="For example: section 3 needs improvement, because…"></textarea></div></template>
                    <div class="flex flex-wrap items-center gap-2.5 sm:pl-[42px]"><x-donor.button kind="plain" type="button" icon="plus" x-on:click="items.push('')">Add another comment</x-donor.button><x-donor.button hue="reviewer" name="send" value="1" x-on:click="clearTimeout(timer)">Send all my comments to GMU</x-donor.button><span role="status" class="text-[13.5px] text-muted-foreground" x-text="state"></span></div>
                </form>
            </x-donor.card>
        @else
            <x-donor.card title="What you wrote"><ol class="list-decimal space-y-2 py-5 pl-11 pr-[22px] leading-relaxed">@foreach($texts as $t)<li class="whitespace-pre-line">{{ $t }}</li>@endforeach</ol></x-donor.card>
        @endif
    </div>
    <div class="flex flex-col gap-4">
        @if($open)<section class="rounded-[16px] border border-border bg-card px-6 py-5 shadow-lift"><p class="text-[14px] text-muted-foreground">{{ $review->isLate() ? 'Late' : 'Your time' }}</p><x-countdown :to="$review->due_on->copy()->endOfDay()" class="my-1 block text-[27px] font-medium" /><p class="text-[14px]">{{ $review->isLate() ? 'It was due on' : 'Until' }} {{ $review->due_on->format('j M Y') }}</p></section>@endif
        <section class="rounded-[16px] border border-border bg-card px-6 py-5 text-[14.5px]"><b class="font-semibold">You comment. GMU decides.</b><p class="mt-1.5">The team reads your comments as you wrote them, and never sees your name.</p></section>
        @if($open)<div x-data="{ open: @js($errors->has('why')) }" class="px-6"><button type="button" x-on:click="open = ! open" :aria-expanded="open" class="min-h-[44px] text-[14px] font-medium text-muted-foreground underline underline-offset-4 hover:text-foreground">I can’t review this</button><form x-show="open" x-cloak method="POST" action="{{ route('donor.reviews.cannot', $review) }}" class="flex flex-col gap-3 pb-2">@csrf<x-donor.input name="why" type="area" rows="2" label="Why not?" help="Only GMU reads this." /><div><x-donor.button kind="plain">Tell GMU</x-donor.button></div></form></div>@endif
    </div>
</div>
@endsection
