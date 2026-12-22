{{--
    Adding a person or changing one. Their roles come first: a card for each, ticked for as many as
    they need, with a running list beside them of what the person will be able to do. Then their
    details, and their account. Expects $roles (those this person may give), $sso, and $user (null when adding).
--}}
@php
    use App\Support\RoleLook as R;
    $isEdit = (bool) $user;
    $byName = $roles->keyBy('name');
    $held = old('roles', $errors->any() ? [] : ($user?->heldRoles()->pluck('name')->all() ?? ['pi']));
    $reviewer = (bool) old('is_reviewer', $user?->is_reviewer ?? false);
    $info = $roles->mapWithKeys(fn ($r) => [$r->name => ['label' => R::label($r->name, $r->display_name), 'items' => R::abilities($r->name)]])
        ->put('reviewer', ['label' => 'Reviewer', 'items' => R::abilities('reviewer')]);
    $first = $user ? \Illuminate\Support\Str::of($user->name)->replaceMatches('/^(Dr\.?|Prof\.?|Mr\.?|Ms\.?|Mrs\.?)\s+/i', '')->before(' ') : 'They';
    $field = 'flex flex-col gap-1.5';
    $label = 'text-[13px] font-medium';
    $card = 'overflow-hidden rounded-[18px] border border-border bg-card';
    $head = 'border-b border-border bg-muted px-5 py-3.5';
    $h2 = 'text-[16px] font-semibold tracking-[-0.015em]';
    // A ticked card fills with its role's pale colour. Full class names, so the build sees them.
    $on = fn (string $role) => match ($role) {
        'pi' => 'has-[:checked]:border-primary has-[:checked]:bg-blue-50',
        'research_scientist' => 'has-[:checked]:border-sky-600 has-[:checked]:bg-sky-50',
        'coordinator' => 'has-[:checked]:border-coordinator has-[:checked]:bg-coordinator/5',
        'drcp', 'dg' => 'has-[:checked]:border-indigo-600 has-[:checked]:bg-indigo-50',
        'reviewer' => 'has-[:checked]:border-emerald-700 has-[:checked]:bg-emerald-50',
        default => 'has-[:checked]:border-gray-600 has-[:checked]:bg-gray-100',
    };
    $tick = fn (string $role) => match ($role) {
        'pi' => 'accent-primary', 'research_scientist' => 'accent-sky-600', 'coordinator' => 'accent-coordinator',
        'drcp', 'dg' => 'accent-indigo-600', 'reviewer' => 'accent-emerald-700', default => 'accent-gray-700',
    };
    $groups = collect(R::GROUPS)->map(fn ($names) => collect($names)->filter(fn ($n) => $byName->has($n)))->filter->isNotEmpty();
@endphp

<div class="-mx-4 -mt-5 bg-office px-7 pb-[96px] pt-6 text-white lg:-mx-6 lg:-mt-6">
    <a href="{{ $isEdit ? route('admin.users.show', $user) : route('admin.users.index') }}" class="inline-flex items-center gap-1.5 text-[13px] text-office-bright hover:text-white"><x-icon name="arrow-left" class="size-3.5" />{{ $isEdit ? $user->name : 'People and roles' }}</a>
    <h1 class="mt-2 text-[34px] font-semibold leading-[1.12] tracking-[-0.03em] text-white">{{ $isEdit ? $user->name : ($sso ? 'Add a person' : 'Create an account') }}</h1>
    <p class="mt-2 max-w-3xl text-[15px] text-office-bright">
        {{ $isEdit ? 'Tick every role ' . $first . ' needs. With more than one, they switch between them at the top of the side panel.'
            : ($sso ? 'They sign in with NREIMS. Their account links to this one the first time they do.' : 'They choose their own password the first time they sign in.') }}
    </p>
</div>

<form method="POST" action="{{ $isEdit ? route('admin.users.update', $user) : route('admin.users.store') }}"
      x-data="{ picked: @js(array_values($held)), reviewer: @js($reviewer), info: @js($info), active: @js((bool) old('is_active', $user?->is_active ?? true)),
                {{-- The ticked role that keeps this one from being ticked too: they sign proposals off at different levels. --}}
                levels: @js(\App\Models\User::SIGN_OFF),
                clash(name) { return this.picked.includes(name) || ! this.levels[name] ? null : (this.picked.find(p => this.levels[p] && this.levels[p] !== this.levels[name]) ?? null) },
                has(...names) { return names.some(n => this.picked.includes(n)) },
                get all() { return Object.keys(this.info).filter(k => k === 'reviewer' ? this.reviewer : this.picked.includes(k)) } }"
      class="-mt-[68px] grid items-start gap-5 pb-8 lg:grid-cols-[minmax(0,1fr)_340px]">
    @csrf
    @if($isEdit) @method('PUT') @endif

    <div class="flex min-w-0 flex-col gap-5">
        @if($isEdit)@include('admin.users.partials.roles')@endif

        <section class="{{ $card }} {{ $isEdit ? '' : 'shadow-lift' }}">
            <header class="{{ $head }}"><h2 class="{{ $h2 }}">{{ $isEdit ? 'Their details' : 'Who they are' }}</h2></header>
            <div class="grid gap-x-4 gap-y-[18px] p-5 sm:grid-cols-2">
                <label class="{{ $field }}"><span class="{{ $label }}">Full name</span>
                    <input name="name" class="input @error('name') border-danger @enderror" value="{{ old('name', $user?->name ?? request()->string('name')) }}" required maxlength="255" placeholder="Dr Rose Kitali">
                    @error('name')<span class="text-[12.5px] text-danger-ink">{{ $message }}</span>@else<span class="text-[12.5px] text-muted-foreground">As it should appear on letters.</span>@enderror
                </label>
                <label class="{{ $field }}"><span class="{{ $label }}">Email</span>
                    <input type="email" name="email" class="input @error('email') border-danger @enderror" value="{{ old('email', $user?->email ?? request()->string('email')) }}" required placeholder="name@nimr.or.tz">
                    @error('email')<span class="text-[12.5px] text-danger-ink">{{ $message }}</span>@else<span class="text-[12.5px] text-muted-foreground">{{ $sso ? 'The address on their NREIMS account.' : 'They sign in with it.' }}</span>@enderror
                </label>
                <label class="{{ $field }}"><span class="{{ $label }}">Research centre <span class="font-normal text-muted-foreground">(optional)</span></span><input name="research_center" class="input" list="centres" value="{{ old('research_center', $user?->research_center) }}"><datalist id="centres">@foreach(config('gmu.centres') as $c)<option value="{{ $c }}">@endforeach</datalist></label>
                <label class="{{ $field }}"><span class="{{ $label }}">Department <span class="font-normal text-muted-foreground">(optional)</span></span><input name="department" class="input" value="{{ old('department', $user?->department) }}"></label>
                <label class="{{ $field }}"><span class="{{ $label }}">Phone <span class="font-normal text-muted-foreground">(optional)</span></span><input name="phone" class="input font-mono" value="{{ old('phone', $user?->phone) }}" placeholder="0754 000 000"></label>
            </div>
            @if(! $isEdit && ! $sso)
                <div class="grid gap-x-4 gap-y-[18px] border-t border-border p-5 sm:grid-cols-2">
                    <label class="{{ $field }}"><span class="{{ $label }}">First password</span><input type="password" name="password" class="input" required minlength="12" autocomplete="new-password"><span class="text-[12.5px] text-muted-foreground">At least 12 characters, upper and lower case, and a number or a symbol. Hand it over in person.</span>@error('password')<span class="text-[12.5px] text-danger-ink">{{ $message }}</span>@enderror</label>
                    <label class="{{ $field }}"><span class="{{ $label }}">Confirm password</span><input type="password" name="password_confirmation" class="input" required minlength="12" autocomplete="new-password"></label>
                </div>
            @endif
        </section>

        @unless($isEdit)@include('admin.users.partials.roles')@endunless

        @if($isEdit || $sso)
            <section class="{{ $card }}">
                <header class="{{ $head }}"><h2 class="{{ $h2 }}">Signing in</h2></header>
                @if($isEdit)
                    <label class="flex cursor-pointer items-start gap-3 border-b border-gray-100 px-5 py-4">
                        <input type="hidden" name="is_active" value="{{ $user->id === auth()->id() ? 1 : 0 }}">
                        <input type="checkbox" class="switch mt-px checked:bg-office" name="is_active" value="1" x-model="active" @disabled($user->id === auth()->id())>
                        <span class="flex-1"><span class="block text-[14px] font-medium">Active</span>
                            <span class="mt-0.5 block text-[13px] leading-normal" :class="active ? 'text-muted-foreground' : 'text-danger-ink'"
                                  x-text="active ? 'They can sign in and do what their roles allow.' : 'They can no longer sign in. Their applications, reviews and decisions stay on record.'">They can sign in and do what their roles allow.</span></span>
                    </label>
                @endif
                <details class="group px-5 py-3.5" @if($errors->has('password')) open @endif>
                    <summary class="flex cursor-pointer list-none items-center gap-1.5 text-[13.5px] font-medium [&::-webkit-details-marker]:hidden"><x-icon name="chevron-right" class="size-3.5 text-subtle transition-transform group-open:rotate-90" />{{ $isEdit ? 'Reset the password' : 'Give a local password instead' }}</summary>
                    <p class="mt-2 text-[13px] text-muted-foreground">{{ $isEdit ? ($user->nreims_id ? 'They sign in with NREIMS, so they rarely need one here. ' : '') . 'They must choose their own the next time they sign in.' : 'Only for someone who must get in when NREIMS is down.' }}</p>
                    <div class="mt-3 grid gap-4 sm:grid-cols-2">
                        <label class="{{ $field }}"><span class="{{ $label }}">{{ $isEdit ? 'New password' : 'Password' }}</span><input type="password" name="password" class="input" minlength="12" autocomplete="new-password">@error('password')<span class="text-[12.5px] text-danger-ink">{{ $message }}</span>@enderror</label>
                        <label class="{{ $field }}"><span class="{{ $label }}">Confirm</span><input type="password" name="password_confirmation" class="input" minlength="12" autocomplete="new-password"></label>
                    </div>
                </details>
            </section>
        @endif
        @unless($isEdit)<input type="hidden" name="is_active" value="1">@endunless
    </div>

    {{-- What the ticks add up to, and the one action --}}
    <aside class="{{ $card }} shadow-lift lg:sticky lg:top-16">
        <header class="{{ $head }}"><h2 class="{{ $h2 }}">{{ $first }} will be able to</h2></header>
        <div class="flex flex-col gap-4 px-5 py-4 lg:max-h-[52vh] lg:overflow-y-auto">
            <template x-for="key in all" :key="key">
                <div><p class="text-[13.5px] font-semibold" x-text="info[key].label"></p>
                    <ul class="mt-1 flex flex-col gap-1 text-[13px] leading-snug text-gray-700"><template x-for="item in info[key].items" :key="item"><li class="flex gap-2"><x-icon name="check" class="mt-0.5 size-3 shrink-0 text-muted-foreground" /><span x-text="item"></span></li></template></ul></div>
            </template>
            <p x-show="! all.length" x-cloak class="rounded-xl bg-danger-soft px-3.5 py-3 text-[13px] leading-normal text-danger-ink"><b class="font-semibold">Nothing.</b> Without a role they can sign in but see an empty portal.</p>
        </div>
        <div class="flex flex-col gap-2.5 px-5 pb-4 text-[13px] leading-normal text-warn-ink">
            <p class="rounded-xl bg-warn-soft px-3.5 py-3" x-show="reviewer && has('drcp', 'dg')" x-cloak>The DRCP and the Director General decide on the results, so GMU cannot send them reviews.</p>
        </div>
        <footer class="flex items-center gap-2 border-t border-border bg-muted px-5 py-3.5">
            <button type="submit" class="h-10 flex-1 rounded-xl bg-office px-4 text-[14px] font-semibold text-white hover:bg-office-deep">{{ $isEdit ? 'Save changes' : ($sso ? 'Add person' : 'Create account') }}</button>
            <a href="{{ $isEdit ? route('admin.users.show', $user) : route('admin.users.index') }}" class="inline-flex h-10 items-center rounded-xl px-3.5 text-[13.5px] font-medium text-gray-700 hover:bg-gray-200/60">Cancel</a>
        </footer>
    </aside>
</form>
