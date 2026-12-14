{{-- What these tools are, said the same way on each AI page. Honest about whether an outside service is in use. --}}
<div role="status" class="mb-4 flex items-start gap-2.5 rounded-[10px] bg-gray-100 px-3.5 py-2.5 text-[13.5px] leading-5 text-gray-700">
    <x-icon name="info" class="mt-0.5 size-4 shrink-0" />
    @if($llmActive)
        <span><b class="font-semibold">Suggestions only.</b> These tools send portal data to an outside AI service that NIMR pays for. Their results are suggestions: GMU checks them before acting.</span>
    @else
        <span><b class="font-semibold">Suggestions only.</b> No outside AI service is connected, so these results come from rules in the portal, read from its own records. They are suggestions: GMU checks them before acting.</span>
    @endif
</div>
