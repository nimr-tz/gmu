{{--
    Choose colleagues by typing a name. people: ApplyController::colleagues().
      many  several (people[]), else one (user_id)
--}}
@props(['people', 'many' => false, 'label' => 'Who?', 'help' => null, 'id' => 'who', 'chosen' => []])
<div x-data="{ all: @js($people->values()), q: '', on: @js($people->whereIn('id', $chosen)->values()), many: @js($many), open: false,
        get found() { const q = this.q.toLowerCase().trim(); return q.length < 2 ? [] : this.all.filter(p => ! this.on.some(o => o.id === p.id) && (p.name + ' ' + p.centre).toLowerCase().includes(q)).slice(0, 6) },
        add(p) { this.on = this.many ? [...this.on, p] : [p]; this.q = ''; this.$refs.q?.focus() } }" class="min-w-0">
    <label for="{{ $id }}" class="mb-1.5 block text-[14px] font-semibold">{{ $label }}</label>
    <div class="mb-2 flex flex-wrap gap-2" x-show="on.length" x-cloak>
        <template x-for="p in on" :key="p.id"><span class="inline-flex h-9 items-center gap-2 rounded-lg bg-primary-soft pl-3 pr-1 text-[14px] font-medium"><input type="hidden" name="{{ $many ? 'people[]' : 'user_id' }}" :value="p.id"><span x-text="p.name"></span><button type="button" class="grid size-7 place-items-center rounded-md hover:bg-blue-100" x-on:click="on = on.filter(o => o.id !== p.id)" :aria-label="'Remove ' + p.name"><x-icon name="x" class="size-3.5" /></button></span></template>
    </div>
    <div class="relative" x-show="many || ! on.length">
        <input id="{{ $id }}" x-ref="q" x-model="q" type="text" autocomplete="off" placeholder="Type a name" class="input h-[46px] text-[15px]" x-on:keydown.enter.prevent="found.length && add(found[0])">
        <ul x-show="found.length" x-cloak class="absolute inset-x-0 top-full z-20 mt-1 overflow-hidden rounded-xl border border-border bg-card py-1 shadow-pop">
            <template x-for="p in found" :key="p.id"><li><button type="button" x-on:click="add(p)" class="flex w-full justify-between gap-3 px-3.5 py-2.5 text-left text-[14px] hover:bg-muted focus-visible:bg-muted"><span class="font-medium" x-text="p.name"></span><span class="text-muted-foreground" x-text="p.centre"></span></button></li></template>
        </ul>
        <p x-show="q.trim().length > 1 && ! found.length" x-cloak class="mt-1.5 text-[13px] text-muted-foreground">Nobody by that name is in the portal.</p>
    </div>
    @if($help)<p class="mt-1.5 text-[13px] text-muted-foreground">{{ $help }}</p>@endif
    @error($many ? 'people' : 'user_id')<span class="error-text">{{ $message }}</span>@enderror
</div>
