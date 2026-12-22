{{-- The one way to show an application's status. Label from STATUS_LABELS, colour from STATUS_TONES. --}}
@php
    // STATUS_TONES are badge tones already; in-progress states are neutral grey, not blue.
    $tone = $application->statusTone() ?: 'neutral';
@endphp
<x-badge :tone="$tone" dot>{{ $application->statusLabel() }}</x-badge>
