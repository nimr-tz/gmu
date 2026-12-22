{{-- A role someone holds, in its colour (see x-role-mark). No role reads in rose: they can see nothing yet. --}}
@props(['role' => null, 'label' => 'No role'])
@php
    $tone = match ($role) {
        'pi'                 => 'bg-primary-soft text-ok-ink',
        'research_scientist' => 'bg-sky-100 text-sky-800',
        'coordinator'        => 'bg-coordinator text-white',
        'drcp', 'dg'         => 'bg-indigo-100 text-indigo-800',
        'reviewer'           => 'bg-emerald-100 text-emerald-800',
        'admin'              => 'bg-foreground text-white',
        null, ''             => 'bg-danger-soft text-danger-ink',
        default              => 'bg-gray-200/70 text-gray-800',
    };
@endphp
<span {{ $attributes->merge(['class' => 'inline-flex h-6 items-center whitespace-nowrap rounded-md px-2 text-[12.5px] font-medium ' . $tone]) }}>{{ $label }}</span>
