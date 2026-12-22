{{-- Every role a person holds, Reviewer included. --}}
@props(['user'])
@php $held = $user->heldRoles(); @endphp
<span {{ $attributes->merge(['class' => 'flex flex-wrap gap-1.5']) }}>
    @foreach($held as $r)<x-role-chip :role="$r->name" :label="\App\Support\RoleLook::label($r->name, $r->display_name)" />@endforeach
    @if($user->is_reviewer)<x-role-chip role="reviewer" label="Reviewer" />@endif
    @if($held->isEmpty() && ! $user->is_reviewer)<x-role-chip />@endif
</span>
