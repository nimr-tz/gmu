{{-- What the approvers read at a glance: the proposal's title, money and length. --}}
<x-donor.card title="Your proposal in short" description="The DRCP and the Director General read this first.">
    <form method="POST" action="{{ route('donor.applications.details', $a) }}" class="flex flex-col gap-4 p-[22px]">@csrf @method('PATCH')
        <x-donor.input name="title" label="Title of your proposal" :value="$a->title" />
        <div class="grid gap-4 sm:grid-cols-[1fr_110px_130px]"><x-donor.input name="amount" type="number" min="1" step="any" label="It asks for" :value="$a->amount ? (float) $a->amount : null" /><x-donor.input name="currency" label="Currency" :value="$a->currency" maxlength="10" /><x-donor.input name="years" type="number" min="1" max="10" label="Length in years" :value="$a->years" /></div>
        <div><x-donor.button kind="plain">Save</x-donor.button></div>
    </form>
</x-donor.card>
