{{--
    The band of a person's own account pages (Profile and Settings), in the colour of the role they
    are working in, with the two pages as tabs. What follows is lifted over its foot.
      page  profile | settings
--}}
@props(['page', 'line' => null])
@php
    use App\Support\RoleLook as R;
    $user = auth()->user();
    $reviewing = \App\Support\RoleSwitch::current($user) === \App\Support\RoleSwitch::REVIEWER;
    [$band, $soft, $ink] = match (true) {
        $reviewing => ['bg-emerald-700', 'text-emerald-100', 'text-emerald-800'],
        $user->can('approve-seed-grants') => ['bg-indigo-700', 'text-indigo-100', 'text-indigo-800'],
        \App\Support\StaffNav::isStaff($user) => ['bg-primary', 'text-blue-100', 'text-blue-700'],
        default => ['bg-office', 'text-office-bright', 'text-office'],
    };
@endphp
@section('topbar-colour', $band)
<header class="-mx-4 -mt-5 mb-[-68px] px-7 pb-[96px] pt-6 text-white lg:-mx-6 lg:-mt-6 {{ $band }}">
    <div class="flex items-center gap-5">
        <span class="grid size-[72px] shrink-0 place-items-center rounded-full bg-white text-2xl font-semibold {{ $ink }}">{{ R::initials($user->name) }}</span>
        <div class="min-w-0">
            <h1 class="text-[34px] font-semibold leading-[1.12] tracking-[-0.03em] text-white">{{ $user->name }}</h1>
            <p class="mt-1.5 text-[15px] {{ $soft }}">{{ $line ?? (collect([$user->designation, $user->research_center])->filter()->implode(', ') ?: $user->email) }}</p>
        </div>
    </div>
    <nav class="mt-5 inline-flex gap-0.5 rounded-[10px] bg-white/15 p-[3px]" aria-label="Your account">
        @foreach(['profile' => ['Profile', route('profile.edit')], 'settings' => ['Settings', route('settings.edit')]] as $key => [$label, $url])
            <a href="{{ $url }}" @if($page === $key) aria-current="page" @endif class="inline-flex h-8 items-center rounded-[8px] px-3.5 text-[13px] font-medium focus-visible:ring-white {{ $page === $key ? 'bg-white ' . $ink : 'text-white hover:bg-white/10' }}">{{ $label }}</a>
        @endforeach
    </nav>
</header>
