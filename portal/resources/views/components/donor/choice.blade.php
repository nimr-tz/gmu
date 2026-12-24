{{-- One way of applying, as a large radio card. Needs an Alpine "how" around it. --}}
@props(['value', 'title', 'text', 'icon'])
<label class="flex min-w-0 cursor-pointer items-start gap-3.5 rounded-[14px] border-2 p-[18px] transition-colors focus-within:ring-2 focus-within:ring-ring focus-within:ring-offset-2" :class="how === '{{ $value }}' ? 'border-primary bg-primary-soft' : 'border-border bg-card hover:bg-muted'">
    <input type="radio" name="how" value="{{ $value }}" x-model="how" class="sr-only">
    <span class="grid size-10 shrink-0 place-items-center rounded-[11px]" :class="how === '{{ $value }}' ? 'bg-primary text-white' : 'bg-gray-100 text-gray-700'"><x-icon :name="$icon" class="size-5" /></span>
    <span><span class="block text-[16px] font-semibold leading-snug">{{ $title }}</span><span class="mt-1 block text-[13.5px] leading-snug text-muted-foreground">{{ $text }}</span></span>
</label>
