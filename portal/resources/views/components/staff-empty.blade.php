{{-- An empty Staff list: a raised card saying what will appear here and when, with a way on. --}}
@props(['icon' => 'inbox', 'title'])
<section class="flex flex-col items-center rounded-[18px] border border-border bg-card px-6 py-14 text-center shadow-lift">
    <span class="grid size-14 place-items-center rounded-2xl bg-primary-soft text-primary"><x-icon :name="$icon" class="size-7" /></span>
    <p class="mt-4 text-[20px] font-semibold tracking-[-0.02em]">{{ $title }}</p>
    <div class="mt-1.5 max-w-[52ch] text-[14px] leading-normal text-muted-foreground">{{ $slot }}</div>
    @isset($action)<div class="mt-5 flex flex-wrap justify-center gap-2">{{ $action }}</div>@endisset
</section>
