{{--
    A role's square mark, in the role's own colour: on People and roles, the role cards, settings
    and the role switcher. The classes are written here, not in app/, so the live build keeps them.
      role  the role's key, or 'reviewer'      size  sm | md | lg
--}}
@props(['role', 'size' => 'md'])
@php
    $colour = match ($role) {
        'pi'                 => 'bg-primary',
        'research_scientist' => 'bg-sky-600',
        'coordinator'        => 'bg-coordinator',
        'drcp', 'dg'         => 'bg-indigo-600',
        'reviewer'           => 'bg-emerald-700',
        'admin'              => 'bg-foreground',
        null, '', 'none'     => 'bg-gray-400',
        default              => 'bg-gray-600',
    };
    $icon = match ($role) {
        'pi'                 => 'user',
        'research_scientist' => 'graduation-cap',
        'coordinator'        => 'layers',
        'planning_officer'   => 'calendar',
        'finance_officer'    => 'wallet',
        'legal_officer'      => 'scale',
        'secretary'          => 'folder',
        'drcp'               => 'shield-check',
        'dg'                 => 'award',
        'reviewer'           => 'clipboard-check',
        'admin'              => 'sliders',
        default              => 'user',
    };
    [$box, $glyph] = ['sm' => ['size-6 rounded-md', 'size-3.5'], 'md' => ['size-8 rounded-lg', 'size-4'], 'lg' => ['size-11 rounded-xl', 'size-[22px]']][$size];
@endphp
<span {{ $attributes->merge(['class' => 'grid shrink-0 place-items-center text-white ' . $box . ' ' . $colour]) }} aria-hidden="true"><x-icon :name="$icon" :class="$glyph" /></span>
