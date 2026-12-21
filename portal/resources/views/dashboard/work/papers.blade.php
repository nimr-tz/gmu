{{--
    Agreements as the papers they are: issued from here once approved, and the signed copy
    dropped back onto its own sheet. Expects $pile. data: the applications, with their approvals.
--}}
@php
    use App\Support\SeedGrant as S;
    $signing = $pile['key'] === 'signed';
@endphp
<div class="grid flex-1 content-start gap-5 bg-office-soft p-6 {{ $pile['rows']->count() > 1 ? 'xl:grid-cols-2' : '' }}">
    @foreach($pile['data'] as $a)
        @php $dg = $a->approvals->whereIn('decision', ['approved', 'conditions'])->sortByDesc('id')->first(); @endphp
        <article class="{{ $a->call->tintClass() }} flex min-h-[340px] flex-col rounded-md border-t-[6px] border-tint-solid bg-card px-7 pb-6 pt-6 shadow-lift">
            <p class="flex items-baseline justify-between gap-3 text-[12.5px] text-muted-foreground"><span>Grant agreement</span><span class="font-mono text-xs">{{ $a->reference }}</span></p>
            <h3 class="mt-3 text-balance font-serif text-[20px] font-semibold leading-snug"><a href="{{ $a->gmuUrl() }}" class="hover:underline">{{ $a->title }}</a></h3>
            <p class="mt-2 font-serif text-[15px] text-gray-700">Between NIMR and {{ $a->pi?->name }}</p>
            <p class="mt-4 text-[26px] font-semibold tabular-nums tracking-[-0.03em]">{{ S::tzs($a->approved_amount) }}</p>
            <p class="mt-1 text-[13px] text-muted-foreground">{{ $signing ? 'Accepted online ' . $a->agreement_accepted_at?->format('j M Y') : 'Approved' . ($dg ? ' ' . $dg->created_at?->format('j M Y') : '') }}</p>
            @if(! $signing && $dg?->decision === 'conditions' && $dg->note)<p class="mt-3 rounded-lg bg-warn-soft px-3 py-2 text-[13px] leading-snug text-warn-ink"><b class="font-semibold">Conditions:</b> {{ $dg->note }}</p>@endif
            <div class="mt-auto pt-5">
                @if($signing)
                    <form method="POST" action="{{ route('seed.submissions.signed-agreement', $a) }}" enctype="multipart/form-data" x-data="{ name: '', over: false }">
                        @csrf
                        <label class="relative flex min-h-[72px] cursor-pointer items-center gap-3 rounded-xl border-2 border-dashed px-4 py-3 transition-colors has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-ring" :class="over || name ? 'border-office bg-office-soft' : 'border-gray-300 hover:border-office-line'">
                            <x-icon name="upload" class="size-5 shrink-0 text-office" />
                            <span class="min-w-0 text-[13.5px]"><span class="block truncate font-medium" x-text="name || 'Drop the signed copy here'">Drop the signed copy here</span><span class="block text-[12.5px] text-muted-foreground" x-text="name ? 'Press to choose another' : 'or press to choose the PDF'">or press to choose the PDF</span></span>
                            <input type="file" name="file" accept="application/pdf" required class="absolute inset-0 cursor-pointer opacity-0" x-on:change="name = $event.target.files[0]?.name ?? ''" x-on:dragenter="over = true" x-on:dragleave="over = false" x-on:drop="over = false" aria-label="Signed copy of {{ $a->reference }}, PDF">
                        </label>
                        <button type="submit" x-show="name" x-cloak class="mt-3 inline-flex h-11 w-full items-center justify-center gap-2 rounded-xl bg-office text-[14px] font-semibold text-white hover:bg-office-deep"><x-icon name="check" class="size-4" />File it and award the grant</button>
                    </form>
                @else
                    {{-- Two presses: issuing tells the applicant, so one stray click must not do it. --}}
                    <form method="POST" action="{{ route('seed.submissions.issue-agreement', $a) }}" x-data="{ sure: false }">
                        @csrf
                        <input type="hidden" name="from" value="desk">
                        <button type="button" x-show="! sure" x-on:click="sure = true; $nextTick(() => $refs.go.focus())" class="inline-flex h-11 w-full items-center justify-center gap-2 rounded-xl bg-office text-[14px] font-semibold text-white hover:bg-office-deep"><x-icon name="pen-line" class="size-4" />Issue this agreement</button>
                        <div x-show="sure" x-cloak>
                            <p class="text-[13.5px] leading-snug">{{ $a->pi?->name }} will be asked to accept it online.</p>
                            <div class="mt-2.5 flex gap-2"><button type="submit" x-ref="go" class="h-11 flex-1 rounded-xl bg-office text-[14px] font-semibold text-white hover:bg-office-deep">Issue it now</button><button type="button" x-on:click="sure = false" class="h-11 rounded-xl px-4 text-[14px] font-medium ring-1 ring-inset ring-gray-300 hover:bg-gray-100">Not yet</button></div>
                        </div>
                    </form>
                @endif
            </div>
        </article>
    @endforeach
</div>
