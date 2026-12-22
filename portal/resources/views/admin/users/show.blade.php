@extends('layouts.app')

{{-- One person: the roles they hold and what each allows, and their account. --}}

@php
    use App\Support\RoleLook as R;
    $sso = app(\App\Services\Auth\NreimsOAuth::class)->enabled();
@endphp

@section('title', $user->name)
@section('context', 'Administration · People and roles · ' . $user->name)
@section('topbar-colour', 'bg-office')

@section('content')
<div class="-mx-4 -mt-5 bg-office px-7 pb-[96px] pt-6 text-white lg:-mx-6 lg:-mt-6">
    <a href="{{ route('admin.users.index') }}" class="inline-flex items-center gap-1.5 text-[13px] text-office-bright hover:text-white"><x-icon name="arrow-left" class="size-3.5" />People and roles</a>
    <div class="mt-3 flex flex-wrap items-center justify-between gap-5">
        <div class="flex min-w-0 items-center gap-5">
            <span class="grid size-[72px] shrink-0 place-items-center rounded-full bg-white text-2xl font-semibold text-office">{{ R::initials($user->name) }}</span>
            <div class="min-w-0">
                <h1 class="text-[34px] font-semibold leading-[1.12] tracking-[-0.03em] text-white">{{ $user->name }}</h1>
                <p class="mt-1.5 text-[14.5px] text-office-bright">{{ collect([$user->designation, $user->research_center ?: $user->department])->filter()->implode(', ') ?: $user->email }}{{ $user->is_active ? '' : ' · Deactivated' }}</p>
            </div>
        </div>
        <div class="flex flex-wrap gap-2">
            @if(config('gmu.external_grants'))<a href="{{ route('researchers.show', $user) }}" class="inline-flex h-11 items-center rounded-xl border border-office-line px-4 text-[13.5px] font-medium text-white hover:bg-office-deep">Researcher profile</a>@endif
            @can('update', $user)<a href="{{ route('admin.users.edit', $user) }}" class="inline-flex h-11 items-center gap-2 rounded-xl bg-white px-5 text-[14px] font-semibold text-office hover:bg-office-soft">Change roles</a>@endcan
        </div>
    </div>
</div>

<div class="-mt-[68px] grid items-start gap-5 lg:grid-cols-[minmax(0,1fr)_340px]">
    @include('admin.users.partials.abilities', ['user' => $user])
    <section class="overflow-hidden rounded-[18px] border border-border bg-card shadow-lift">
        <header class="border-b border-border bg-muted px-5 py-3.5"><h2 class="text-[16px] font-semibold tracking-[-0.015em]">Account</h2></header>
        <dl class="px-5 py-1.5">
            @foreach([
                'Email' => $user->email,
                'Phone' => $user->phone ?: 'Not given',
                'Department' => $user->department ?: 'Not given',
                'Centre' => $user->research_center ?: 'Not given',
                'Signs in with' => $user->nreims_id ? 'NREIMS' : ($sso && ! $user->last_login_at ? 'NREIMS, not linked yet' : 'A local password'),
                'Last signed in' => $user->last_login_at?->format('j M Y H:i') ?? 'Not yet',
                'Added' => $user->created_at?->format('j M Y'),
            ] as $k => $v)
                <div class="flex justify-between gap-4 border-b border-gray-100 py-2.5 text-[13.5px] last:border-0"><dt class="shrink-0 text-muted-foreground">{{ $k }}</dt><dd class="min-w-0 break-words text-right font-medium">{{ $v }}</dd></div>
            @endforeach
        </dl>
        @if($user->must_change_password)<p class="border-t border-warn-line bg-warn-soft px-5 py-3 text-[13px] text-warn-ink">Must choose their own password at the next sign-in.</p>@endif
    </section>
</div>
@endsection
