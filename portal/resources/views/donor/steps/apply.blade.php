{{-- Approved: everything in one download, the donor's own site, and telling GMU it was sent. --}}
@php use App\Models\DonorApplication as A; $sent = $a->status === A::APPLIED; $files = [...A::FILES, 'letter' => 'NIMR’s letter of support']; @endphp
@if($sent)
    <x-donor.next label="Sent to the donor" :title="'You applied on ' . $day($a->applied_at)" text="The donor decides now. When you hear from them, please tell GMU." />
@else
    <x-donor.next label="Approved by the Director General" title="You can now apply to the donor" :text="'Download everything, then send it on the donor’s own site by ' . $day($a->closes()) . '.'">
        <x-donor.button kind="white" :href="route('donor.applications.everything', $a)" icon="download">Download everything</x-donor.button>
        @if($a->link)<x-donor.button kind="outline" :href="$a->link" target="_blank" rel="noopener" arrow>Go to the donor’s site</x-donor.button>@endif
    </x-donor.next>
@endif
<x-donor.card title="What is in the download" description="These are the approved versions. Please send them as they are.">
    @foreach($files as $kind => $name)
        @if($f = $a->file($kind))<div class="flex items-center gap-3.5 border-b border-gray-100 px-[22px] py-3.5 last:border-0"><x-icon name="file-text" class="size-5 text-violet-700" /><b class="min-w-0 flex-1 font-semibold">{{ $name }}</b><span class="text-[14px] text-muted-foreground">{{ $kind === 'letter' ? 'Signed' : 'Version ' . $f->version }}</span><a href="{{ route('donor.applications.files.show', [$a, $f]) }}" class="text-[14px] font-medium text-primary hover:underline">Open<span class="sr-only"> {{ $name }}</span></a></div>@endif
    @endforeach
</x-donor.card>
@if($leads && ! $sent)
    <section class="flex flex-wrap items-center justify-between gap-4 rounded-[16px] border border-border bg-card px-[22px] py-5"><div><h2 class="text-[18px] font-semibold tracking-[-0.015em]">Have you sent it?</h2><p class="text-[14px] text-muted-foreground">Tell us once it is on the donor’s site, so GMU can follow it up.</p></div><form method="POST" action="{{ route('donor.applications.applied', $a) }}">@csrf<x-donor.button kind="plain" icon="check">Yes, I have applied</x-donor.button></form></section>
@endif
