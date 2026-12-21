{{--
    The end of a concept note's review: what the marks came to, criterion by criterion, then the
    reviewer's words beside the page the applicant will read, taking shape as they write. There is
    no recommendation: the marks rank the note (the owner, 21 Dec 2026).
    Part of seed/review-concept, whose variables and conceptReview() state it uses.
--}}
@php use App\Support\SeedGrant as S; @endphp
<section id="finish" tabindex="-1" class="mt-3 scroll-mt-20 overflow-hidden rounded-[22px] border border-border bg-card shadow-lift focus-visible:ring-emerald-700" aria-labelledby="finish-title">
    <header class="flex flex-wrap items-center justify-between gap-x-8 gap-y-4 bg-emerald-800 px-6 py-6 text-white xl:px-8 xl:py-7">
        <div class="min-w-0">
            <h2 id="finish-title" class="text-[25px] font-semibold leading-tight tracking-[-0.025em] text-white">{{ $submitted ? 'Your review is in' : 'Finish your review' }}</h2>
            @if($submitted)
                <p class="mt-1.5 text-[14px] text-emerald-100">Submitted {{ $review->submitted_at->format('j M Y H:i') }}. Thank you. It can no longer be changed.</p>
            @elseif($questions)
                <p class="mt-1.5 text-[14px] text-emerald-100" x-text="left ? (left === 1 ? 'One answer is still to be marked.' : left + ' answers are still to be marked.') : 'Every answer is marked. Now your words for the applicant.'"></p>
            @else
                <p class="mt-1.5 text-[14px] text-emerald-100">Your comments go to GMU, then to the applicant.</p>
            @endif
        </div>
        @if($questions)
            <p class="leading-none"><span class="text-[58px] font-semibold tracking-[-0.045em] tabular-nums" @if($marked) x-text="total" @endif>{{ S::trimNumber($review?->total ?? 0) }}</span>@if($marked)<span class="ml-1.5 text-[18px] text-emerald-200">/ {{ S::trimNumber($maxTotal) }}</span>@endif</p>
        @endif
    </header>

    @if($criteria)
        <dl class="grid grid-cols-2 gap-2.5 px-6 pt-6 sm:grid-cols-3 xl:grid-cols-5 xl:px-8">
            @foreach($criteria as $key => [$name, , $max])
                @php $was = $marked ? null : $review?->score($key); @endphp
                <div class="flex flex-col justify-between gap-3 rounded-2xl px-4 py-3.5 {{ $looks[$key]['block'] }}">
                    <dt class="text-[12.5px] font-medium leading-snug {{ $looks[$key]['ink'] }}">{{ $name }}</dt>
                    <dd>
                        <span class="text-[26px] font-semibold leading-none tracking-[-0.03em] tabular-nums" @if($marked) x-text="started('{{ $key }}') ? earned('{{ $key }}') : '–'" @endif>{{ $was !== null ? S::trimNumber($was) : '–' }}</span><span class="ml-1 text-[13px] text-gray-600">/ {{ S::trimNumber($max) }}</span>
                    </dd>
                </div>
            @endforeach
        </dl>
    @endif

    <div class="grid items-start gap-6 px-6 py-6 xl:px-8 {{ $editable ? 'xl:grid-cols-2' : '' }}">
        @if($editable)
            <div class="flex flex-col gap-5">
                <div class="flex flex-col gap-2">
                    <label for="overall" class="text-[16px] font-semibold tracking-[-0.01em]">Your overall comment</label>
                    <textarea id="overall" class="textarea min-h-[200px] rounded-xl px-4 py-3 text-[15px]" rows="7" x-model="overall" :aria-invalid="tried && ! comments ? 'true' : 'false'" placeholder="What is strong, and what matters most to change?"></textarea>
                </div>
                <div class="flex flex-col gap-2">
                    <label for="private-note" class="flex items-center gap-1.5 text-[14px] font-semibold"><x-icon name="lock" class="size-3.5 text-muted-foreground" />Private note to GMU <span class="font-normal text-muted-foreground">(optional)</span></label>
                    <textarea id="private-note" class="textarea rounded-xl px-4 py-3 text-[14px]" rows="2" x-model="confidential" placeholder="The applicant never sees this."></textarea>
                </div>
            </div>
        @endif

        {{-- The applicant's page, as it will read --}}
        <div class="rounded-2xl bg-gray-100 p-3">
            <p class="px-2 pb-2.5 pt-0.5 text-[12.5px] font-medium text-gray-600">{{ $submitted ? 'What the applicant reads' : 'What the applicant will read' }}</p>
            <article class="flex flex-col gap-4 rounded-xl bg-card px-5 py-5 shadow-sm">
                <header class="flex items-center gap-2.5">
                    <span class="grid size-9 place-items-center rounded-full bg-emerald-700 font-mono text-[14px] font-semibold text-white">{{ $assignment->label }}</span>
                    <span class="leading-tight"><span class="block text-[14.5px] font-semibold">Reviewer {{ $assignment->label }}</span><span class="block text-[12.5px] text-muted-foreground">Never your name, and never your marks</span></span>
                </header>
                <p class="whitespace-pre-line text-[14px] leading-relaxed text-gray-800" x-show="overall.trim()" x-cloak x-text="overall"></p>
                <p class="text-[14px] leading-relaxed text-muted-foreground" x-show="! comments">Your overall comment, and any comment you left on an answer, appear here as you write them.</p>
                <ul class="flex flex-col gap-3.5" x-show="noted.length" x-cloak>
                    <template x-for="s in noted" :key="s">
                        <li class="border-t border-gray-100 pt-3.5">
                            <p class="flex items-baseline justify-between gap-3 text-[13px] font-semibold"><span x-text="sections[s]"></span>@if($editable)<button type="button" class="shrink-0 text-[12.5px] font-medium text-emerald-800 hover:underline" x-on:click="comment(s)" :aria-label="'Edit your comment on ' + sections[s]">Edit</button>@endif</p>
                            <p class="mt-1 whitespace-pre-line text-[14px] leading-relaxed text-gray-800" x-text="notes[s]"></p>
                        </li>
                    </template>
                </ul>
            </article>
            @if(! $editable && filled($config['confidential']))
                <p class="flex gap-2 px-2 pb-1 pt-3 text-[13px] leading-normal text-gray-700"><x-icon name="lock" class="mt-0.5 size-3.5 shrink-0" /><span><b class="font-semibold text-foreground">Your private note to GMU.</b> {{ $config['confidential'] }}</span></p>
            @endif
        </div>
    </div>

    @if($editable)
        <footer class="flex flex-wrap items-center justify-between gap-4 border-t border-border px-6 py-5 xl:px-8">
            <div class="min-w-0 text-[13.5px]" aria-live="polite">
                <ul class="flex flex-wrap gap-x-4 gap-y-1" x-show="missing.length" x-cloak>
                    <template x-for="m in missing" :key="m.to"><li><button type="button" class="text-left font-medium underline decoration-gray-300 underline-offset-4 hover:decoration-current" :class="tried ? 'text-danger-ink' : 'text-gray-700'" x-on:click="go(m.to)" x-text="m.text"></button></li></template>
                </ul>
                <p class="text-gray-700" x-show="! missing.length" x-cloak>Ready to send. You can’t change it afterwards.</p>
            </div>
            <div class="flex flex-wrap items-center gap-2.5">
            <button type="button" x-on:click="saveDraft()" class="inline-flex h-12 items-center gap-2 rounded-xl border border-input bg-card px-5 text-[15px] font-semibold text-foreground transition-colors hover:bg-gray-100"><x-icon name="save" class="size-4 text-gray-600" x-show="! (asked && saveState === 'saved')" /><x-icon name="check" class="size-4 text-emerald-700" x-show="asked && saveState === 'saved'" x-cloak /><span x-text="draftLabel">Save draft</span></button>
            <button type="button" x-on:click="finish()" class="inline-flex h-12 items-center gap-2 rounded-xl px-7 text-[15px] font-semibold text-white transition-colors" :class="missing.length ? 'bg-gray-400 hover:bg-gray-500' : 'bg-emerald-700 hover:bg-emerald-800'">Submit review<x-icon name="arrow-right" class="size-4" /></button>
            </div>
        </footer>
    @endif
</section>
