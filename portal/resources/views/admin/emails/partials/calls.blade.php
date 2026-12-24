{{--
    People in a call: the calls on this email, each with its groups to tick, and a search to add
    another. Expects $calls (CallGroups::calls()) and $audience. The search box and its Enter stay
    out of the form (resources/js/email-calls.js).
--}}
<fieldset x-data="emailCalls({ calls: @js($calls), picked: @js($audience['calls']) })">
    <legend class="label mb-2">People in a call</legend>
    @if($calls->isEmpty())
        <p class="text-[13.5px] text-muted-foreground">Once a call has opened, you can write to the people in it from here.</p>
    @else
        <div class="space-y-3">
            <template x-for="call in onForm" :key="call.id">
                <section class="overflow-hidden rounded-xl border border-tint-line" :class="call.tint" :aria-label="call.title">
                    <header class="flex items-start gap-3 bg-tint px-3.5 py-3">
                        <span class="mt-0.5 shrink-0 rounded-md bg-tint-chip px-1.5 py-0.5 font-mono text-xs font-medium text-tint-ink" x-text="call.code"></span>
                        <span class="min-w-0 flex-1 leading-snug"><span class="block text-[14px] font-semibold" x-text="call.title"></span><span class="block text-[12.5px] text-muted-foreground" x-text="call.when"></span></span>
                        <button type="button" @click="remove(call)" :aria-label="'Take ' + call.title + ' off this email'" class="grid size-7 shrink-0 place-items-center rounded-md text-muted-foreground hover:bg-tint-chip hover:text-foreground"><x-icon name="x" class="size-4" /></button>
                    </header>
                    <ul class="bg-card">
                        <template x-for="g in call.groups" :key="g.key">
                            <li x-show="g.n || picked.includes(g.key)" class="border-t border-gray-100">
                                <div class="flex items-center gap-3 px-3.5 has-[:checked]:bg-office-soft">
                                    <label class="flex min-w-0 flex-1 cursor-pointer items-center gap-3 py-2.5 text-[13.5px]">
                                        <input type="checkbox" name="audience[calls][]" :value="g.key" x-model="picked" class="checkbox">
                                        <span class="min-w-0 flex-1 leading-snug"><span class="block font-medium" x-text="g.label"></span><span class="block text-[12.5px] text-muted-foreground" x-text="g.who"></span></span>
                                    </label>
                                    <button type="button" x-show="g.n" @click="see(g)" :aria-expanded="showing === g.key" class="shrink-0 text-[12.5px] font-medium text-ok-ink hover:underline" x-text="showing === g.key ? 'Hide names' : 'See names'"></button>
                                    <span class="w-8 shrink-0 text-right tabular-nums text-muted-foreground" x-text="g.n"></span>
                                </div>
                                <div x-cloak x-show="showing === g.key" class="max-h-56 overflow-y-auto border-t border-gray-100 bg-muted px-3.5 py-2 text-[13px]">
                                    <p x-show="! names[g.key]" class="py-1 text-muted-foreground">Getting the names…</p>
                                    <p x-show="names[g.key] === 'failed'" class="py-1 text-danger-ink">The names could not be loaded. Close this and try again.</p>
                                    <template x-for="(p, i) in Array.isArray(names[g.key]) ? names[g.key] : []" :key="i">
                                        <p class="flex gap-3 py-1"><span class="min-w-0 flex-1 truncate" x-text="p.name"></span><span class="min-w-0 truncate text-muted-foreground" x-text="p.stopped ? 'Asked us to stop, so left out' : p.about"></span></p>
                                    </template>
                                </div>
                            </li>
                        </template>
                        <li x-show="! call.groups.some((g) => g.n)" class="border-t border-gray-100 px-3.5 py-3 text-[13.5px] text-muted-foreground">Nobody is in this call yet.</li>
                    </ul>
                </section>
            </template>

            <div class="relative" @click.outside="open = false" @keydown.escape.stop="open = false; $refs.opener.focus()">
                <button type="button" x-ref="opener" @click="look()" :aria-expanded="open" aria-controls="call-finder" x-show="chosen.length < calls.length"
                        class="flex w-full items-center gap-3 rounded-xl border border-dashed border-input px-3.5 py-2.5 text-left text-[13.5px] font-medium hover:border-office hover:bg-office-soft">
                    <x-icon name="search" class="size-4" /><span x-text="chosen.length ? 'Add another call' : 'Choose a call'"></span></button>
                <div x-cloak x-show="open" id="call-finder" class="absolute inset-x-0 top-full z-30 mt-1.5 overflow-hidden rounded-xl border border-border bg-card shadow-pop">
                    <div class="border-b border-border p-2.5">
                        <input type="search" x-ref="find" x-model="find" @input.stop @change.stop @keydown.enter.prevent="only()" class="input" placeholder="Search by title, year or code" aria-label="Search for a call">
                    </div>
                    <div class="max-h-[340px] overflow-y-auto pb-1.5">
                        <template x-for="part in parts" :key="part.name">
                            <div>
                                <p class="px-3.5 pb-1 pt-3 text-xs font-semibold text-muted-foreground" x-text="part.name"></p>
                                <template x-for="call in part.calls" :key="call.id">
                                    <button type="button" @click="add(call)" class="flex w-full items-start gap-3 px-3.5 py-2.5 text-left hover:bg-muted focus-visible:bg-muted" :class="call.tint">
                                        <span class="mt-0.5 w-[68px] shrink-0"><span class="rounded-md bg-tint-chip px-1.5 py-0.5 font-mono text-xs font-medium text-tint-ink" x-text="call.code"></span></span>
                                        <span class="min-w-0 flex-1 leading-snug"><span class="block text-[13.5px] font-medium" x-text="call.title"></span><span class="block text-[12.5px] text-muted-foreground" x-text="call.when + ' · ' + call.applied + ' applied'"></span></span>
                                    </button>
                                </template>
                            </div>
                        </template>
                        <p x-show="! parts.length" class="px-3.5 py-4 text-[13.5px] text-muted-foreground">No call matches "<span x-text="find"></span>".</p>
                    </div>
                </div>
            </div>
        </div>
    @endif
</fieldset>
