@extends('layouts.app')

{{--
    A person's own settings (the owner, 22 Dec 2026): the roles they hold, the one they start in,
    and how they sign in. An account whose password somebody else set is held here until it is changed.
--}}

@php
    use App\Support\RoleLook as R;
    $linked = $user->isNreimsLinked();
    $roles = array_filter($roles, fn ($key) => $key !== '', ARRAY_FILTER_USE_KEY);
    $current = \App\Support\RoleSwitch::current($user);
    $start = array_key_exists($user->starts_as ?? '', $roles) ? $user->starts_as : array_key_first($roles);
    $save = \App\Support\StaffNav::isStaff($user) ? 'bg-primary hover:bg-blue-700' : 'bg-office hover:bg-office-deep';
    $card = 'overflow-hidden rounded-[18px] border border-border bg-card';
    $head = 'border-b border-border bg-muted px-5 py-3.5';
    $h2 = 'text-[16px] font-semibold tracking-[-0.015em]';
    $field = 'flex flex-col gap-1.5';
    $label = 'text-[13px] font-medium';
@endphp

@section('title', 'Settings')
@section('context', 'Account · Settings')

@section('content')
<x-account-band page="settings" :line="$user->must_change_password ? 'Choose your own password to continue' : null" />

<div class="grid items-start gap-5 {{ $user->must_change_password ? '' : 'xl:grid-cols-2' }}">
    <section class="{{ $card }} shadow-lift {{ $user->must_change_password ? 'max-w-3xl' : '' }}">
        <header class="{{ $head }}"><h2 class="{{ $h2 }}">Signing in</h2></header>
        @if($linked)
            <div class="flex items-start gap-4 p-5">
                <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-primary-soft text-primary"><x-icon name="shield-check" class="size-[22px]" /></span>
                <div class="min-w-0 text-[14px] leading-normal"><p class="font-semibold">You sign in with NREIMS</p><p class="mt-1 text-gray-700">Use <span class="font-medium">{{ $user->email }}</span>. Your name, email and password are kept there, so change them in NREIMS.</p></div>
            </div>
        @else
            <form method="POST" action="{{ route('password.update') }}">
                @csrf @method('PUT')
                @if($user->must_change_password)
                    <p class="border-b border-warn-line bg-warn-soft px-5 py-3.5 text-[13.5px] leading-normal text-warn-ink"><b class="font-semibold">Somebody else set your password.</b> Replace it with your own, then the rest of the portal opens.</p>
                @endif
                <div class="grid gap-x-4 gap-y-[18px] p-5 sm:grid-cols-2">
                    <p class="text-[13.5px] text-gray-700 sm:col-span-2">You sign in with <span class="font-medium">{{ $user->email }}</span> and a password kept in this portal.</p>
                    <label class="{{ $field }} sm:col-span-2"><span class="{{ $label }}">Current password</span><input type="password" name="current_password" class="input" required autocomplete="current-password">@error('current_password', 'updatePassword')<span class="text-[12.5px] text-danger-ink">{{ $message }}</span>@enderror</label>
                    <label class="{{ $field }}"><span class="{{ $label }}">New password</span><input type="password" name="password" class="input" required minlength="12" autocomplete="new-password">@error('password', 'updatePassword')<span class="text-[12.5px] text-danger-ink">{{ $message }}</span>@else<span class="text-[12.5px] text-muted-foreground">At least 12 characters, upper and lower case, and a number or a symbol.</span>@enderror</label>
                    <label class="{{ $field }}"><span class="{{ $label }}">New password again</span><input type="password" name="password_confirmation" class="input" required minlength="12" autocomplete="new-password"></label>
                </div>
                <footer class="flex items-center justify-end gap-3 border-t border-border bg-muted px-5 py-3.5">
                    <button type="submit" class="h-10 rounded-xl px-5 text-[14px] font-semibold text-white {{ $save }}">Change password</button>
                </footer>
            </form>
        @endif
    </section>

    @unless($user->must_change_password)
        <section class="{{ $card }} shadow-lift">
            <header class="{{ $head }}"><h2 class="{{ $h2 }}">{{ count($roles) > 1 ? 'Your roles' : 'Your role' }}</h2><p class="mt-0.5 text-[13px] text-muted-foreground">{{ count($roles) > 1 ? 'Choose the one the portal opens in when you sign in' : 'It decides what you can see and do' }}</p></header>
            @if(count($roles) > 1)
                <form method="POST" action="{{ route('settings.update') }}">
                    @csrf @method('PATCH')
                    <div class="flex flex-col gap-2.5 p-5" role="radiogroup" aria-label="Start as">
                        @foreach($roles as $key => $role)
                            <label class="flex cursor-pointer items-center gap-3.5 rounded-[14px] border border-border px-4 py-3 transition-colors hover:border-gray-400 has-[:checked]:border-primary has-[:checked]:bg-blue-50 has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-ring">
                                <x-role-mark :role="$key" />
                                <span class="min-w-0 flex-1 leading-snug"><span class="block text-[14px] font-semibold">{{ $role['label'] }}@if($key === $current)<span class="ml-2 text-[12.5px] font-normal text-muted-foreground">Working in it now</span>@endif</span><span class="block text-[12.5px] text-muted-foreground">{{ $role['about'] }}</span></span>
                                <input type="radio" name="starts_as" value="{{ $key }}" class="radio size-5" @checked(old('starts_as', $start) === $key)>
                            </label>
                        @endforeach
                    </div>
                    <footer class="flex flex-wrap items-center justify-between gap-3 border-t border-border bg-muted px-5 py-3.5">
                        <span class="text-[13px] text-muted-foreground">Switch at any time at the top of the side panel.</span>
                        <button type="submit" class="h-10 rounded-xl px-5 text-[14px] font-semibold text-white {{ $save }}">Save</button>
                    </footer>
                </form>
            @else
                @forelse($roles as $key => $role)
                    <div class="p-5"><div class="flex items-center gap-3.5"><x-role-mark :role="$key" size="lg" /><div><p class="text-[16px] font-semibold tracking-[-0.015em]">{{ $role['label'] }}</p><p class="text-[13px] text-muted-foreground">{{ $role['about'] }}</p></div></div>
                        <ul class="mt-4 flex flex-col gap-2 text-[13.5px] leading-snug text-gray-800">@foreach(R::abilities($key) as $item)<li class="flex gap-2.5"><x-icon name="check" class="mt-0.5 size-3.5 shrink-0 text-muted-foreground" />{{ $item }}</li>@endforeach</ul></div>
                @empty
                    <p class="p-5 text-[13.5px] text-danger-ink">You have no role yet, so there is nothing to see. Ask GMU to give you one.</p>
                @endforelse
            @endif
            <p class="border-t border-gray-100 px-5 py-3 text-[13px] text-muted-foreground">{{ $user->managesPeople() ? 'You give roles on People and roles.' : 'GMU gives and removes roles. Write to ' . config('gmu.contact_email') . ' if you need another.' }}</p>
        </section>
    @endunless
</div>
@endsection
