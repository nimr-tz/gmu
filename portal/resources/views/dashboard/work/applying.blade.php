{{--
    A donor application, one at a time, with its job done here: the same form as on its own page
    (donor/office/jobs). Expects $pile.
--}}
@php
    use App\Http\Controllers\DonorFunding\OfficeController;
    $job = ['panel' => 'reviewers', 'comments' => 'comments', 'version' => 'check', 'letter' => 'letter', 'part' => 'part', 'newlead' => 'lead'][$pile['key']];
@endphp
<div class="flex flex-1 flex-col" x-data="{ at: 0 }">
    @if($pile['rows']->count() > 1)
        <div class="grid gap-2 border-b border-border px-6 py-4 sm:grid-cols-2 xl:grid-cols-3">
            @foreach($pile['rows']->values() as $i => $row)
                <button type="button" x-on:click="at = {{ $i }}" :aria-pressed="at === {{ $i }}" class="flex flex-col rounded-xl border px-3.5 py-3 text-left transition-colors" :class="at === {{ $i }} ? 'border-office bg-office-soft' : 'border-border hover:border-office-line'"><span class="line-clamp-2 text-[14px] font-medium leading-snug">{{ $row['title'] }}</span><span class="mt-1 text-[13px] {{ $row['late'] ? 'font-medium text-danger-ink' : 'text-muted-foreground' }}">{{ $row['late'] ? 'Late, was due' : 'By' }} {{ $row['date']?->format('j M Y') }}</span></button>
            @endforeach
        </div>
    @endif
    @foreach($pile['rows']->values() as $i => $row)
        @php $a = $row['model']; @endphp
        <section x-show="at === {{ $i }}" @if($i) x-cloak @endif class="flex flex-1 flex-col gap-5 px-6 py-5">
            <div class="flex flex-wrap items-start justify-between gap-x-8 gap-y-2">
                <div class="min-w-0 flex-1 basis-[300px]"><p class="text-[13.5px] text-muted-foreground">{{ $a->isConsortium() ? 'In a consortium led by ' . $a->consortium_lead : $a->donor_name }}. {{ $a->lead->name }}</p><h3 class="mt-1 text-balance text-[20px] font-semibold leading-snug tracking-[-0.02em]"><a href="{{ $row['url'] }}" class="hover:text-office">{{ $a->name() }}</a></h3>
                    @if($a->files->isNotEmpty())<p class="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-[14px]">@foreach($a->kinds() as $kind => $name)@if($f = $a->file($kind))<a href="{{ route('donor.applications.files.show', [$a, $f]) }}" class="font-medium text-office hover:underline">{{ $name }}</a>@endif @endforeach</p>@endif</div>
                <p class="shrink-0 text-right text-[13.5px] text-muted-foreground">Donor closes<b class="block text-[17px] font-semibold tracking-[-0.01em] text-foreground">{{ $a->closes()->format('j M Y') }}</b></p>
            </div>
            @include('donor.office.jobs.' . $job, OfficeController::job($a))
        </section>
    @endforeach
</div>
