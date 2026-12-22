{{--
    The one way to show an application's status. Label from STATUS_LABELS, colour from STATUS_TONES. GMU also sees a
    decision it holds on a concept note; its applicant never does, whatever other role they have.
--}}
@php
    // STATUS_TONES are badge tones already; in-progress states are neutral grey, not blue.
    $tone = $application->statusTone() ?: 'neutral';
    $label = $application->statusLabel();
    if (($held = $application->heldResult()) && $application->pi_id !== auth()->id() && auth()->user()?->can('manage-seed-grants')) {
        [$label, $tone] = [\App\Support\SeedGrant::HELD_LABELS[$held], $held === 'advance' ? 'ok' : 'danger'];
    }
@endphp
<x-badge :tone="$tone" dot>{{ $label }}</x-badge>
