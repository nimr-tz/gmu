{{-- Dismissing a found call, with its reason. Expects $found, inside x-data with `no` (shown) and `why`. --}}
<form method="POST" action="{{ route('found-calls.dismiss', $found) }}" x-cloak x-show="no" class="rounded-xl border border-office-line bg-office-soft px-4 py-4">
    @csrf
    <h4 class="text-[16px] font-semibold tracking-[-0.01em]">Why is GMU not taking it up?</h4>
    <p class="mt-0.5 text-[13px] text-muted-foreground">Kept with the call. If the search finds it again, the portal skips it.</p>
    <div class="mt-3 flex flex-wrap gap-2">
        @foreach(['NIMR cannot apply', 'Not in NIMR’s field', 'Too little time left', 'GMU already has this call'] as $reason)<button type="button" x-on:click="why = @js($reason . '.'); $refs.reason.focus()" class="h-9 rounded-lg border border-input bg-card px-3 text-[13px] font-medium hover:border-office-line">{{ $reason }}</button>@endforeach
    </div>
    <textarea x-ref="reason" x-model="why" name="reason" rows="2" class="textarea mt-3" aria-label="Why GMU is not taking it up" required maxlength="1000"></textarea>
    <div class="mt-3 flex gap-2"><x-button type="submit" variant="stop" size="lg">Dismiss the call</x-button><x-button variant="ghost" size="lg" x-on:click="no = false">Keep it</x-button></div>
</form>
