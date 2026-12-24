{{-- Who leads for one call, and bringing them together when there are too many. Expects $call, $leads, $tooMany and $own. --}}
@php $n = $leads->count(); $max = $call->applications_allowed; $drcp = (bool) $call->leads_to_drcp_at; $met = (bool) $call->leads_invited_at; @endphp
@if($tooMany)
    <h2 class="text-[21px] font-semibold tracking-[-0.015em]">{{ $drcp ? 'The DRCP is deciding who leads' : ($met ? 'They have been invited to meet' : 'Bring them together') }}</h2>
    <p class="mb-[18px] mt-1.5 max-w-[620px] text-[15px] leading-relaxed">{{ $drcp ? 'You hear as soon as the DRCP decides.' : ($met ? 'After the meeting, record who they agreed should lead. The others join the team.' : 'If NIMR sends more than ' . $max . ', the donor may reject them all. GMU does not choose: they agree on who leads, and the others join the team.') }}</p>
@elseif($n)<h2 class="mb-[18px] text-[21px] font-semibold tracking-[-0.015em]">Leading</h2>
@else<h2 class="text-[21px] font-semibold tracking-[-0.015em]">No application yet</h2><p class="mt-1.5 text-[15px]">When a colleague says “I’m applying”, you see them here.</p>@endif
<ul class="grid gap-3.5 xl:grid-cols-2">
    @foreach($leads as $a)
        <li class="flex gap-3.5 rounded-[14px] border border-border p-4"><x-donor.face :user="$a->lead" /><div class="min-w-0"><b class="font-semibold">{{ $a->lead->name }}</b><p class="text-[13.5px] text-muted-foreground">{{ collect([$a->lead->research_center, $a->team()->isNotEmpty() ? $a->team()->count() . ' on the team' : 'Needs a team'])->filter()->implode('. ') }}</p>@if(! $own)<a href="{{ route('donor.proposals.show', $a) }}" class="mt-1.5 inline-block text-[14px] font-medium text-office hover:underline">Open the application</a>@endif
            @if($tooMany && $met && ! $drcp && ! $own)<form method="POST" action="{{ route('donor.calls.settle', $call) }}" class="mt-3" onsubmit="return confirm(@js('Record that ' . $a->lead->name . ' leads? Everyone is told.'))">@csrf<x-donor.button kind="plain" name="application" :value="$a->id">{{ $a->lead->name }} leads</x-donor.button></form>@endif</div></li>
    @endforeach
</ul>
@if($own)<p class="mt-5 text-[14.5px] text-muted-foreground">You are part of an application to this call, so a colleague in GMU handles it.</p>
@elseif($tooMany && ! $drcp)
    <div class="mt-[22px] flex flex-wrap gap-2.5">@if(! $met)<form method="POST" action="{{ route('donor.calls.invite', $call) }}">@csrf<x-donor.button hue="office">Invite them to meet</x-donor.button></form>@else<form method="POST" action="{{ route('donor.calls.to-drcp', $call) }}">@csrf<x-donor.button kind="plain">They can’t agree: ask the DRCP</x-donor.button></form>@endif</div>
@endif
