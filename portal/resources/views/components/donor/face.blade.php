{{-- Someone's initials on a circle; the same person always gets the same hue. --}}
@props(['user'])
@php
    $initials = collect(explode(' ', preg_replace('/^(Dr\.?|Prof\.?|Mr\.?|Ms\.?|Mrs\.?)\s+/i', '', $user->name)))->take(2)->map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)))->implode('');
    $hue = ['bg-violet-700', 'bg-sky-700', 'bg-pink-700', 'bg-indigo-700'][$user->id % 4];
@endphp
<span class="grid size-[42px] shrink-0 place-items-center rounded-full text-[14px] font-semibold text-white {{ $hue }}" aria-hidden="true">{{ $initials }}</span>
