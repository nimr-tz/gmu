{{-- Each role a person holds and what it lets them do. Expects $user. --}}
@php
    use App\Support\RoleLook as R;
    $cards = $user->heldRoles()->map(fn ($r) => [$r->name, R::label($r->name, $r->display_name)]);
    if ($user->is_reviewer) $cards->push(['reviewer', 'Reviewer']);
@endphp
<div class="grid gap-4 md:grid-cols-2">
    @forelse($cards as [$key, $label])
        <section class="rounded-[18px] border border-border bg-card p-5 shadow-lift">
            <header class="flex items-center gap-3"><x-role-mark :role="$key" size="lg" /><div class="min-w-0"><h3 class="text-[16px] font-semibold tracking-[-0.015em]">{{ $label }}</h3><p class="text-[13px] text-muted-foreground">{{ R::about($key) }}</p></div></header>
            <ul class="mt-4 flex flex-col gap-2 text-[13.5px] leading-snug text-gray-800">
                @foreach(R::abilities($key) as $item)<li class="flex gap-2.5"><x-icon name="check" class="mt-0.5 size-3.5 shrink-0 text-muted-foreground" />{{ $item }}</li>@endforeach
            </ul>
        </section>
    @empty
        <section class="rounded-[18px] border border-danger-line bg-danger-soft p-5 text-danger-ink md:col-span-2"><h3 class="text-[16px] font-semibold">No role yet</h3><p class="mt-1 text-[13.5px]">They can sign in but see nothing until they have a role.</p></section>
    @endforelse
</div>
