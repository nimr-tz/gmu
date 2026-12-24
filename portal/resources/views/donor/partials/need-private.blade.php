{{-- In a consortium, asking for more people: staff read only these words, never the donor or the call. --}}
<div x-data="{ more: @js((bool) old('needs_people')) }">
    <fieldset><legend class="mb-2 text-[14px] font-semibold">Do you need more people from NIMR?</legend>
        <div class="flex gap-2.5">
            @foreach(['No' => 'false', 'Yes' => 'true'] as $word => $is)
                <button type="button" x-on:click="more = {{ $is }}" :aria-pressed="more === {{ $is }}" :class="more === {{ $is }} ? 'border-primary bg-primary-soft' : 'border-border bg-card hover:bg-muted'" class="min-h-[44px] rounded-xl border-2 px-5 text-[14px] font-semibold">{{ $word }}</button>
            @endforeach
        </div>
    </fieldset>
    <template x-if="more">
        <div class="mt-4 flex flex-col gap-4 rounded-[14px] bg-muted p-[18px]">
            <input type="hidden" name="needs_people" value="1">
            <x-donor.input name="needs" id="p_needs" label="Who do you need?" placeholder="For example: 1 biostatistician" />
            <x-donor.input name="topic" id="p_topic" label="What is the work about?" placeholder="For example: vaccine storage" help="In general words. Staff see what you need, never the donor or the call." />
            <div class="grid gap-4 sm:grid-cols-2"><x-donor.input name="time" id="p_time" label="How much of their time?" placeholder="About 2 days a week" /><x-donor.input name="reply_by" id="p_reply" type="date" label="Reply by" /></div>
        </div>
    </template>
</div>
