@extends('layouts.app')

{{-- Adding people to the address book: paste them or upload a file, and put them on a list. --}}

@section('title', 'Add people')
@section('context', 'Administration · Emails · Add people')
@section('topbar-colour', 'bg-office')

@section('content')
<div class="-mx-4 -mt-5 bg-office px-7 pb-[96px] pt-6 text-white lg:-mx-6 lg:-mt-6">
    <a href="{{ route('admin.emails.people') }}" class="inline-flex items-center gap-1.5 text-[13px] text-office-bright hover:text-white"><x-icon name="arrow-left" class="size-3.5" />Address book</a>
    <h1 class="mt-3 text-[34px] font-semibold leading-[1.12] tracking-[-0.03em] text-white">Add people</h1>
    <p class="mt-2 text-[15px] text-office-bright">Adding someone sends them nothing. You write to them afterwards.</p>
</div>

<form method="POST" action="{{ route('admin.emails.people.store') }}" enctype="multipart/form-data" class="-mt-[68px] grid items-start gap-5 lg:grid-cols-[minmax(0,1fr)_340px]">
    @csrf
    <section class="rounded-[18px] border border-border bg-card p-5 shadow-lift">
        <x-field label="Paste them here, one person on each line" name="people" help="Copy the cells straight from Excel, or type them. Only the email address is needed; the order does not matter.">
            <textarea id="people" name="people" rows="14" class="textarea min-h-[300px] font-mono text-[13px]" spellcheck="false" placeholder="Dr Rose Kitali, rose.kitali@nimr.or.tz, Mwanza Centre&#10;Juma Ally &lt;juma.ally@nimr.or.tz&gt;&#10;asha.said@nimr.or.tz">{{ old('people') }}</textarea>
        </x-field>
        <x-field label="Or choose a file" name="file" class="mt-5" help="A CSV or text file. From Excel: File, Save as, CSV.">
            <input id="file" type="file" name="file" accept=".csv,.txt,.tsv" class="block w-full text-[13px] file:mr-3 file:h-9 file:rounded-md file:border file:border-solid file:border-input file:bg-card file:px-3 file:text-[13px] file:font-medium">
        </x-field>
    </section>
    <section class="overflow-hidden rounded-[18px] border border-border bg-card shadow-lift">
        <header class="border-b border-border bg-muted px-5 py-3.5"><h2 class="text-[16px] font-semibold tracking-[-0.015em]">Put them on a list</h2></header>
        <div class="space-y-4 p-5">
            <p class="text-[13px] text-muted-foreground">A list lets you write to the same people again, for example one centre, or this year's reviewers.</p>
            @if($lists->isNotEmpty())
                <x-field label="A list you have" name="list" optional>
                    <select id="list" name="list" class="select"><option value="">No list</option>@foreach($lists as $l)<option value="{{ $l->id }}" @selected((int) old('list', $picked) === $l->id)>{{ $l->name }}</option>@endforeach</select>
                </x-field>
            @endif
            <x-field :label="$lists->isEmpty() ? 'Name of the list' : 'Or a new list'" name="new_list" optional>
                <input id="new_list" name="new_list" class="input" maxlength="80" value="{{ old('new_list') }}" placeholder="Mwanza Centre">
            </x-field>
            <x-button type="submit" variant="primary" size="lg" class="w-full">Add to the address book</x-button>
        </div>
    </section>
</form>
@endsection
