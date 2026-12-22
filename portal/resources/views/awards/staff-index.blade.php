{{-- Their awards: the money used on each as a ring, with its health and time gone. --}}
<x-staff-list :title="$title" :description="$description" :tabs="collect($tabs)->mapWithKeys(fn ($tab, $key) => [$here($key ?: null) => $tab])->all()" :active="$here($health ?: null)"
    :action="route('awards.index')" :keep="['health' => $health]" placeholder="Title or contract" :total="$counts['all'] || $searching ? 1 : 0">
    @if($awards->isEmpty())
        <x-staff-empty icon="award" :title="$searching ? 'No awards match' : 'No awards yet'">
            @if($searching) Nothing matches these filters. <a href="{{ route('awards.index') }}" class="font-medium text-primary hover:underline">Show all awards</a>
            @else When a donor funds a proposal you lead, GMU records the award and it appears here with its budget, reports and deadlines. @endif
        </x-staff-empty>
    @else
        <ul class="grid gap-4 {{ $awards->count() > 1 ? 'xl:grid-cols-2' : '' }}">@foreach($awards as $award)<li class="rounded-[18px] border border-border bg-card p-6 shadow-lift">@include('awards.partials.spent', ['award' => $award])</li>@endforeach</ul>
        @if($awards->hasPages())<div class="mt-5">{{ $awards->links() }}</div>@endif
        <dl class="mt-5 flex flex-col gap-1 text-[13px] text-muted-foreground">
            <div><dt class="inline font-medium text-ok-ink">On track:</dt> <dd class="inline">no report overdue, nothing due in the next 14 days, under 90% of the budget spent</dd></div>
            <div><dt class="inline font-medium text-warn-ink">At risk:</dt> <dd class="inline">a deadline falls in the next 14 days, or over 90% spent</dd></div>
            <div><dt class="inline font-medium text-danger-ink">Off track:</dt> <dd class="inline">a report is overdue, or over 110% spent</dd></div>
        </dl>
    @endif
</x-staff-list>
