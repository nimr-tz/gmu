@extends('layouts.app')

{{--
    A person's own details: who they are, and their time at NIMR, which decides what they may
    apply to. Their roles and password are on Settings.
--}}

@php
    $user = auth()->user();
    $linked = (bool) $user->nreims_id;
    $field = 'flex flex-col gap-1.5';
    $label = 'text-[13px] font-medium';
    $card = 'overflow-hidden rounded-[18px] border border-border bg-card';
    $head = 'border-b border-border bg-muted px-5 py-3.5';
    $h2 = 'text-[16px] font-semibold tracking-[-0.015em]';

    // The years-at-NIMR rule of the call they are most likely to apply to: an open call that has one.
    $ruleCall = \App\Models\Seed\SeedCall::where('status', 'open')->get()
        ->first(fn ($c) => $c->acceptingConceptNotes() && $c->form()->serviceYears());
    $limit = $ruleCall?->form()->serviceYears();
    $joined = old('joined', $user->first_appointment_date?->format('Y-m'));
    // What an application needs from here and is still blank.
    $missing = collect(['your designation' => $user->designation, 'your centre' => $user->research_center, 'your phone number' => $user->phone,
        'your employment' => $user->employment_type, 'the month you joined' => $user->first_appointment_date])->filter(fn ($v) => blank($v))->keys();
    $isStaff = \App\Support\StaffNav::isStaff($user);
@endphp

@section('title', 'Profile')
@section('context', 'Account · Profile')

@section('content')
<x-account-band page="profile" />

<div class="flex flex-col gap-5">
        @if($isStaff && $missing->isNotEmpty())
            <div class="flex items-start gap-3 rounded-[18px] border border-warn-line bg-warn-soft px-5 py-4 text-[14px] leading-normal text-warn-ink shadow-lift">
                <x-icon name="alert-triangle" class="mt-0.5 size-4 shrink-0" />
                <p><b class="font-semibold">Add {{ $missing->join(', ', ' and ') }}.</b> A grant application needs {{ $missing->count() === 1 ? 'it' : 'them' }}.</p>
            </div>
        @endif

        <form method="POST" action="{{ route('profile.update') }}" class="grid items-start gap-5 xl:grid-cols-[minmax(0,1fr)_minmax(0,460px)]"
              x-data="{ joined: @js($joined), limit: @js($limit), name: @js(old('name', $user->name)), tried: false,
                        get months() { if (! this.joined) return null; const [y, m] = this.joined.split('-').map(Number); const now = new Date(); return Math.max(0, (now.getFullYear() - y) * 12 + (now.getMonth() + 1 - m)); } }"
              @submit="tried = true; if (! name.trim()) $event.preventDefault()">
            @csrf @method('PATCH')

            <section class="{{ $card }} shadow-lift">
                <header class="{{ $head }}"><h2 class="{{ $h2 }}">Your details</h2><p class="mt-0.5 text-[13px] text-muted-foreground">Shown on your applications and on the grant agreement</p></header>
                <div class="grid gap-x-4 gap-y-[18px] p-5 sm:grid-cols-2">
                    <label class="{{ $field }} sm:col-span-2"><span class="{{ $label }}">Full name</span>
                        <input name="name" class="input" x-model="name" maxlength="255" autocomplete="name" :class="tried && ! name.trim() && 'border-danger'">
                        <span class="text-[12.5px] text-danger-ink" x-show="tried && ! name.trim()" x-cloak>Enter your full name.</span>
                        @error('name')<span class="text-[12.5px] text-danger-ink">{{ $message }}</span>@enderror
                    </label>
                    <label class="{{ $field }}"><span class="{{ $label }}">Designation</span>
                        <select name="designation" class="select">
                            <option value="">Choose…</option>
                            @foreach(config('gmu.designations') as $d)<option value="{{ $d }}" @selected(old('designation', $user->designation) === $d)>{{ $d }}</option>@endforeach
                        </select>
                    </label>
                    <label class="{{ $field }}"><span class="{{ $label }}">Research centre</span>
                        <select name="research_center" class="select">
                            <option value="">Choose…</option>
                            @foreach(config('gmu.centres') as $c)<option value="{{ $c }}" @selected(old('research_center', $user->research_center) === $c)>{{ $c }}</option>@endforeach
                        </select>
                    </label>
                    <label class="{{ $field }}"><span class="{{ $label }}">Department <span class="font-normal text-muted-foreground">(optional)</span></span>
                        <input name="department" class="input" value="{{ old('department', $user->department) }}" maxlength="255">
                    </label>
                    <label class="{{ $field }}"><span class="{{ $label }}">Phone</span>
                        <input name="phone" class="input font-mono" inputmode="tel" value="{{ old('phone', $user->phone) }}" maxlength="20" placeholder="+255 712 345 678">
                    </label>
                    <label class="{{ $field }} sm:col-span-2"><span class="{{ $label }}">Email</span>
                        @if($linked)
                            <input class="input" value="{{ $user->email }}" disabled>
                            <span class="text-xs text-muted-foreground">Comes from NREIMS. Change it there.</span>
                        @else
                            <input type="email" name="email" class="input" value="{{ old('email', $user->email) }}" required autocomplete="email">
                            @error('email')<span class="text-[12.5px] text-danger-ink">{{ $message }}</span>@else<span class="text-xs text-muted-foreground">This account signs in with a local password, so its email is set here.</span>@enderror
                        @endif
                    </label>
                </div>
            </section>

            <section class="{{ $card }} shadow-lift">
                <header class="{{ $head }}"><h2 class="{{ $h2 }}">Your time at NIMR</h2><p class="mt-0.5 text-[13px] text-muted-foreground">Some calls are only for people in their first years here</p></header>
                <div class="flex items-baseline gap-2 px-5 pt-5">
                    <span class="text-[40px] font-semibold leading-none tracking-[-0.035em] tabular-nums" x-text="months === null ? '—' : Math.floor(months / 12)">—</span><span class="text-[15px] text-gray-700" x-text="months === null ? 'years' : (Math.floor(months / 12) === 1 ? 'year' : 'years') + (months % 12 ? ' and ' + (months % 12) + (months % 12 === 1 ? ' month' : ' months') : '')">years</span>
                </div>
                <div class="grid items-start gap-x-4 gap-y-[18px] p-5 sm:grid-cols-2">
                    <label class="{{ $field }}"><span class="{{ $label }}">Employment</span>
                        <select name="employment_type" class="select">
                            <option value="">Choose…</option>
                            @foreach(\App\Models\User::EMPLOYMENT_TYPES as $value => $name)<option value="{{ $value }}" @selected(old('employment_type', $user->employment_type) === $value)>{{ $name }}</option>@endforeach
                        </select>
                    </label>
                    <label class="{{ $field }}"><span class="{{ $label }}">Joined NIMR</span>
                        <input type="month" name="joined" class="input" x-model="joined" max="{{ now()->format('Y-m') }}">
                        @error('joined')<span class="text-[12.5px] text-danger-ink">{{ $message }}</span>@enderror
                    </label>
                </div>
                @if($ruleCall)
                    <div class="mx-5 mb-5 flex items-center gap-3 rounded-[10px] border px-3.5 py-3"
                         :class="months === null || months >= limit * 12 ? 'border-warn-line bg-warn-soft' : 'border-ok-line bg-ok-soft'">
                        <span class="grid size-6 shrink-0 place-items-center rounded-full text-white" :class="months === null || months >= limit * 12 ? 'bg-warn' : 'bg-primary'">
                            <x-icon name="check" class="size-3" x-show="months !== null && months < limit * 12" /><span class="text-xs font-bold" x-show="months === null || months >= limit * 12" x-cloak>!</span>
                        </span>
                        <span class="flex-1 text-[13.5px] leading-normal text-gray-800">
                            <template x-if="months === null"><span><b class="font-semibold text-warn-ink">Add the month you joined.</b> The {{ $ruleCall->code }} call is for staff with under {{ $limit }} years at NIMR; GMU checks it at screening.</span></template>
                            <template x-if="months !== null && months < limit * 12"><span><b class="font-semibold text-ok-ink">Under {{ $limit }} years.</b> You meet the years-at-NIMR rule for the {{ $ruleCall->code }} call. GMU checks it at screening.</span></template>
                            <template x-if="months !== null && months >= limit * 12"><span><b class="font-semibold text-warn-ink">{{ $limit }} years or more.</b> The {{ $ruleCall->code }} call is for staff with under {{ $limit }} years at NIMR. If the date is wrong, correct it here before applying.</span></template>
                        </span>
                    </div>
                @endif
            </section>

            <div class="flex items-center justify-end gap-3 xl:col-span-2">
                @if($user->isResearcher() && config('gmu.external_grants'))<x-button size="lg" :href="route('researchers.show', $user)">My researcher profile</x-button>@endif
                <button type="submit" class="h-11 rounded-xl px-6 text-[14.5px] font-semibold text-white {{ $isStaff ? 'bg-primary hover:bg-blue-700' : 'bg-office hover:bg-office-deep' }}">Save details</button>
            </div>
        </form>
</div>
@endsection
