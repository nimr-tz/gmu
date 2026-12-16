{{--
    The funding call form's sections, shared by Post and Edit (the owner's design,
    "Post / edit a funding call"): the opportunity, budget, dates for every step, publication,
    and the call document. Expects $donors and, when editing, $call.
--}}
@php
    $call ??= null;
    $shared ??= null; // a call a staff member shared, being posted
    $found ??= null;  // a call the finder found, being checked and posted
    $foundRate = $found?->currency && in_array($found->currency, \App\Support\Money::supported(), true);
    $route = old('pi_route', $call?->pi_route ?? 'open');
    $role = old('nimr_role', $call?->nimr_role ?? 'lead');
    $stages = old('stages', ($call?->loi_deadline || $found?->loi_deadline) ? 'two' : 'one');
    $sharedDonor = $shared ? $donors->first(fn ($d) => strcasecmp(trim($d->name), trim($shared->donor_name)) === 0 || ($d->acronym && strcasecmp($d->acronym, trim($shared->donor_name)) === 0)) : null;
@endphp
@if($shared)
    <input type="hidden" name="shared_call_id" value="{{ $shared->id }}">
    <x-alert tone="neutral" title="Shared by {{ $shared->sharedBy?->name }} on {{ $shared->created_at->format('j M Y') }}">{{ $shared->why }} They are told when you post it.</x-alert>
@endif
@if($found)
    <input type="hidden" name="found_call_id" value="{{ $found->id }}">
    <x-card title="Found by the call finder on {{ $found->created_at->format('j M Y') }}" description="Check each fact marked Check against the funder’s own words, correct the form below where they differ, then post. Facts marked Confirmed were found in the funder’s text.">
        <dl class="divide-y divide-gray-100 text-sm">
            @foreach(\App\Models\FoundCall::FACTS as $key => $label)
                @php $fact = $found->facts[$key] ?? null; @endphp
                @continue(! $fact)
                <div class="grid gap-1 py-2.5 sm:grid-cols-[11rem_1fr]">
                    <dt class="text-muted-foreground">{{ $label }}</dt>
                    <dd>
                        <span class="font-medium">{{ $fact['value'] }}</span>
                        @if($fact['confirmed'])<x-badge tone="pass" class="ml-1.5">Confirmed</x-badge>@else<x-badge tone="warn" class="ml-1.5">Check</x-badge>@endif
                        @if($fact['quote'])
                            <details class="mt-1 text-[13px] text-muted-foreground"><summary class="cursor-pointer text-primary">The funder’s words</summary><blockquote class="mt-1 border-l-2 border-border pl-2.5 italic">“{{ $fact['quote'] }}”</blockquote></details>
                        @else
                            <p class="mt-0.5 text-[13px] text-muted-foreground">The funder’s text does not say.</p>
                        @endif
                    </dd>
                </div>
            @endforeach
            @if($found->why_it_fits)
                <div class="grid gap-1 py-2.5 sm:grid-cols-[11rem_1fr]"><dt class="text-muted-foreground">Why it fits</dt><dd>{{ $found->why_it_fits }}</dd></div>
            @endif
            <div class="grid gap-1 py-2.5 sm:grid-cols-[11rem_1fr]">
                <dt class="text-muted-foreground">Sources</dt>
                <dd class="flex flex-wrap gap-x-3 gap-y-1">
                    @foreach(array_unique([$found->link, ...($found->sources ?? [])]) as $i => $src)
                        <a href="{{ $src }}" target="_blank" rel="noopener" class="text-primary hover:underline">{{ $i === 0 ? 'Call page' : parse_url($src, PHP_URL_HOST) }}</a>
                    @endforeach
                </dd>
            </div>
        </dl>
    </x-card>
@endif

<x-card title="The opportunity">
    <div class="grid gap-4 sm:grid-cols-2">
        <x-field label="Title" name="title" required class="sm:col-span-2">
            <input id="title" name="title" class="input" value="{{ old('title', $call?->title ?? $shared?->title ?? $found?->title) }}" required maxlength="255" @error('title') aria-invalid="true" @enderror>
        </x-field>
        <x-field label="Donor" name="donor_id" required>
            <select id="donor_id" name="donor_id" class="select" required @error('donor_id') aria-invalid="true" @enderror>
                <option value="">Choose a donor</option>
                @foreach($donors as $donor)
                    <option value="{{ $donor->id }}" @selected((string) old('donor_id', $call?->donor_id ?? request('donor_id') ?? $sharedDonor?->id ?? $found?->donor_id) === (string) $donor->id)>{{ $donor->name }}</option>
                @endforeach
            </select>
            @if($shared && ! $sharedDonor)<span class="help">Shared as “{{ $shared->donor_name }}”.</span>@endif
            @if($found && ! $found->donor_id)<span class="help">Found as “{{ $found->funder }}”.</span>@endif
            @can('create', App\Models\Donor::class)
                <span class="help">Not listed? <a href="{{ route('donors.create') }}" class="text-primary hover:underline">Add a donor</a></span>
            @endcan
        </x-field>
        <x-field label="Theme" name="theme" help="Malaria, HIV, One Health: used to match staff to the call">
            <input id="theme" name="theme" class="input" value="{{ old('theme', $call?->theme ?? $found?->theme) }}" maxlength="255">
        </x-field>
        <x-field label="Link to the call" name="link" class="sm:col-span-2" help="The donor’s page for the call. A staff member who shares the same link is told GMU already has it.">
            <input id="link" type="url" name="link" class="input" value="{{ old('link', $call?->link ?? $shared?->link ?? $found?->link) }}" maxlength="500" placeholder="https://" @error('link') aria-invalid="true" @enderror>
        </x-field>
        <x-field label="Description" name="description" class="sm:col-span-2">
            <textarea id="description" name="description" rows="3" class="textarea">{{ old('description', $call?->description ?? $found?->what_it_funds) }}</textarea>
        </x-field>
        <x-field label="Eligibility" name="eligibility" class="sm:col-span-2" help="Who may apply, and any limits per institution">
            <textarea id="eligibility" name="eligibility" rows="2" class="textarea">{{ old('eligibility', $call?->eligibility ?? $found?->eligibility) }}</textarea>
        </x-field>
    </div>
</x-card>

<x-card title="Budget">
    <div class="grid gap-4 sm:grid-cols-3">
        <x-field label="Estimated budget" name="estimated_budget" help="Leave blank if the donor gives no figure">
            <input id="estimated_budget" type="number" step="0.01" min="0" name="estimated_budget" class="input font-mono text-[13px]" value="{{ old('estimated_budget', $call?->estimated_budget !== null ? (float) $call->estimated_budget : ($foundRate && $found->amount ? (float) $found->amount : null)) }}" @error('estimated_budget') aria-invalid="true" @enderror>
        </x-field>
        <x-field label="Currency" name="currency" required>
            <select id="currency" name="currency" class="select" required>
                @foreach(\App\Support\Money::supported() as $code)
                    <option value="{{ $code }}" @selected(old('currency', $call?->currency ?? ($foundRate ? $found->currency : \App\Support\Money::base())) === $code)>{{ $code }}</option>
                @endforeach
            </select>
        </x-field>
        <x-field label="Solicitation number" name="solicitation_number">
            <input id="solicitation_number" name="solicitation_number" class="input font-mono text-[13px]" value="{{ old('solicitation_number', $call?->solicitation_number ?? $found?->reference) }}" maxlength="100">
        </x-field>
    </div>
</x-card>

{{-- Dates: the donor's deadline, then a target for every step counted back from it (the owner, 16 Dec 2026). --}}
@php
    $told = $call?->announced_at && $call?->interest_deadline;
    $steps = collect(\App\Support\CallDates::STEPS)->map(fn ($step, $field) => old($field, $call?->{$field}?->toDateString()))->all();
@endphp
<div class="contents" x-data="{ open: {{ Js::from(old('open_date', $call?->open_date?->toDateString())) }}, deadline: {{ Js::from(old('deadline', $call?->deadline?->toDateString() ?? $shared?->deadline?->toDateString() ?? $found?->deadline?->toDateString())) }}, loi: {{ Js::from(old('loi_deadline', $call?->loi_deadline?->toDateString() ?? $found?->loi_deadline?->toDateString())) }}, steps: {{ Js::from($steps) }}, busy: false, note: '', told: {{ Js::from((bool) $told) }},
            route: {{ Js::from($route) }}, role: {{ Js::from($role) }}, stages: {{ Js::from($stages) }},
            async suggest() {
                if (! this.deadline) { this.note = 'Set the donor’s deadline first.'; return; }
                if (this.stages === 'two' && ! this.loi) { this.note = 'Set the letter of intent’s deadline first.'; return; }
                this.busy = true; this.note = '';
                const res = await fetch('{{ route('calls.suggest-dates') }}?' + new URLSearchParams({ open_date: this.open || '', deadline: this.deadline, loi_deadline: this.stages === 'two' ? this.loi : '', nimr_role: this.role }), { headers: { Accept: 'application/json' } });
                const body = res.ok ? await res.json() : { dates: null };
                this.busy = false;
                if (! body.dates) { this.note = 'There is too little time before the donor’s deadline to share out. Set the dates yourself.'; return; }
                if (this.told || this.route === 'named') delete body.dates.interest_deadline;
                Object.assign(this.steps, body.dates);
                this.note = 'Suggested. Check them, then save.';
            } }"
     x-on:change="if (['pi_route', 'nimr_role', 'stages'].includes($event.target.name)) { ({ pi_route: () => route = $event.target.value, nimr_role: () => role = $event.target.value, stages: () => stages = $event.target.value })[$event.target.name]() }">
{{-- How the call runs (the owner, 16 Dec 2026): who leads, NIMR's role, and the donor's stages. Until the call finder reads them from the call, GMU sets them here. --}}
<x-card title="How it runs" description="From what the call says. They set who hears of it and which checks the proposal goes through.">
    <div class="grid gap-5">
        <fieldset>
            <legend class="label">Who leads</legend>
            <div class="mt-1.5 grid gap-2 sm:grid-cols-2">
                <x-choice name="pi_route" value="open" label="Open to staff" sub="Announced to all staff; they say they’d lead or join, and the coordinator picks the PI." :checked="$route === 'open'" />
                <x-choice name="pi_route" value="named" label="PI named to GMU" sub="The donor or a partner named the PI. Never announced: GMU sets the PI, who builds the team." :checked="$route === 'named'" />
            </div>
            @error('pi_route')<p class="error-text">{{ $message }}</p>@enderror
        </fieldset>
        <fieldset>
            <legend class="label">NIMR’s role</legend>
            <div class="mt-1.5 grid gap-2 sm:grid-cols-2">
                <x-choice name="nimr_role" value="lead" label="NIMR leads the bid" sub="Two reviews, the DRCP and the Director General before it goes to the donor." :checked="$role === 'lead'" />
                <x-choice name="nimr_role" value="partner" label="NIMR is a partner" sub="Another institution leads. NIMR’s part needs the coordinator’s check only." :checked="$role === 'partner'" />
            </div>
            <div class="mt-3 max-w-md" x-cloak x-show="role === 'partner'">
                <x-field label="Institution leading the bid" name="lead_institution">
                    <input id="lead_institution" name="lead_institution" class="input" value="{{ old('lead_institution', $call?->lead_institution) }}" maxlength="255" @error('lead_institution') aria-invalid="true" @enderror>
                </x-field>
            </div>
        </fieldset>
        <fieldset>
            <legend class="label">Donor’s stages</legend>
            <div class="mt-1.5 grid gap-2 sm:grid-cols-2">
                <x-choice name="stages" value="one" label="One stage: the full proposal" :checked="$stages === 'one'" />
                <x-choice name="stages" value="two" label="Two stages: a letter of intent first" sub="The coordinator checks the letter. If the donor invites a full proposal, the same PI and team write it." :checked="$stages === 'two'" />
            </div>
        </fieldset>
    </div>
</x-card>

<x-card title="Dates" description="Every date runs to the end of that day, East Africa Time. Suggest dates shares the time out fairly, counted back from the donor's deadline; change any of them.">
    <x-slot:actions>
        <x-button type="button" icon="sparkles" x-on:click="suggest()" x-bind:disabled="busy">Suggest dates</x-button>
    </x-slot:actions>
    <div class="grid gap-4 sm:grid-cols-3">
        <x-field label="Opens" name="open_date" help="Leave blank to open on saving. A later date holds the call: staff see it, and are told, that day.">
            <input id="open_date" type="date" name="open_date" class="input" x-model="open" @error('open_date') aria-invalid="true" @enderror>
        </x-field>
        <x-field label="Donor's letter of intent deadline" name="loi_deadline" x-cloak x-show="stages === 'two'">
            <input id="loi_deadline" type="date" name="loi_deadline" class="input" x-model="loi" x-bind:disabled="stages !== 'two'" @error('loi_deadline') aria-invalid="true" @enderror>
        </x-field>
        <x-field label="Donor's deadline" name="deadline" required>
            <span class="help" x-cloak x-show="stages === 'two'">For the full proposal</span>
            <input id="deadline" type="date" name="deadline" class="input" x-model="deadline" required @error('deadline') aria-invalid="true" @enderror>
        </x-field>
    </div>
    <ol class="mt-4 grid gap-4 border-t border-border pt-4 sm:grid-cols-3">
        @foreach(\App\Support\CallDates::STEPS as $field => [$label, $share])
            @php $help = match ($field) {
                'interest_deadline' => $told ? 'Staff were told ' . $call->interest_deadline->format('j M Y') . '. You can extend it, not bring it forward.' : "GMU's own deadline for staff to say they are interested",
                'dg_due' => 'Then ' . \App\Support\CallDates::SPARE . "% of the time is kept spare before the donor's deadline",
                default => $share . '% of the time',
            }; @endphp
            @php $hide = match ($field) { 'interest_deadline' => "route === 'named'", 'review_due', 'drcp_due', 'dg_due' => "role === 'partner'", default => 'false' }; @endphp
            <li x-show="! ({{ $hide }})">
                <x-field :label="$label" :name="$field" :help="$help">
                    @if($field === 'draft_due')<span class="label -mt-1 block" x-cloak x-show="stages === 'two'">The letter of intent</span>@endif
                    <input id="{{ $field }}" type="date" name="{{ $field }}" class="input" x-model="steps.{{ $field }}" x-bind:disabled="{{ $hide }}" @if($field === 'interest_deadline') x-bind:required="route !== 'named'" @endif @error($field) aria-invalid="true" @enderror>
                </x-field>
            </li>
        @endforeach
    </ol>
    <p class="mt-3 text-[13px] text-muted-foreground" x-cloak x-show="note" x-text="note" role="status"></p>
</x-card>
</div>
<x-card title="Proposals and team" description="What the call allows: the coordinator selects one PI per proposal">
    <div class="grid gap-4 sm:grid-cols-2">
        <x-field label="Proposals NIMR may send" name="proposals_allowed" required help="Usually 1. The coordinator can select this many PIs, each leading one proposal.">
            <input id="proposals_allowed" type="number" min="1" max="20" name="proposals_allowed" class="input font-mono text-[13px]" value="{{ old('proposals_allowed', $call?->proposals_allowed ?? $found?->per_institution_count ?? 1) }}" required @error('proposals_allowed') aria-invalid="true" @enderror>
        </x-field>
        <x-field label="Junior member required" name="junior_max_years" help="Leave blank if not. Otherwise each team needs a member with fewer than this many years at NIMR.">
            <div class="flex items-center gap-2">
                <input id="junior_max_years" type="number" min="1" max="40" name="junior_max_years" class="input w-28 font-mono text-[13px]" value="{{ old('junior_max_years', $call?->junior_max_years) }}" @error('junior_max_years') aria-invalid="true" @enderror>
                <span class="text-[13px] text-muted-foreground">years at NIMR</span>
            </div>
        </x-field>
    </div>
    {{-- The documents the donor asks for: each proposal needs them before it goes to GMU (the owner, 16 Dec 2026). --}}
    @php $required = old('required_documents', $call ? ($call->required_documents ?? []) : App\Models\FundingCall::DEFAULT_REQUIRED_DOCUMENTS); @endphp
    <fieldset class="mt-4 border-t border-border pt-4">
        <legend class="label">Documents the donor asks for</legend>
        <p class="help">Each proposal needs these before the PI can send it to GMU. NIMR's letter of support comes after the DG approves.</p>
        <div class="mt-2 flex flex-wrap gap-x-5 gap-y-2">
            @foreach(collect(App\Http\Controllers\ProposalDocumentsController::TYPES)->except(['letter_of_support', 'commitment_letter', 'other']) as $type => $label)
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="required_documents[]" value="{{ $type }}" class="checkbox" @checked(in_array($type, (array) $required, true))>{{ $label }}</label>
            @endforeach
        </div>
        @error('required_documents')<p class="error-text">{{ $message }}</p>@enderror
    </fieldset>
</x-card>

<x-card title="Publication">
    <div class="grid gap-4 sm:grid-cols-2">
        <x-field label="Status" name="status" required>
            <select id="status" name="status" class="select" required>
                @foreach(['open' => 'Open, visible to all staff from its opening date', 'draft' => 'Draft, visible to GMU only', 'closed' => 'Closed', 'archived' => 'Archived'] as $value => $label)
                    @continue(! $call && in_array($value, ['closed', 'archived'], true))
                    <option value="{{ $value }}" @selected(old('status', $call?->status ?? 'open') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </x-field>
        <x-field label="Origin" name="initiation_type" required>
            <select id="initiation_type" name="initiation_type" class="select" required>
                <option value="gmu_posted" @selected(old('initiation_type', $call?->initiation_type) === 'gmu_posted')>Found by GMU</option>
                <option value="researcher_initiated" @selected(old('initiation_type', $call?->initiation_type ?? ($shared ? 'researcher_initiated' : null)) === 'researcher_initiated')>Shared by staff</option>
            </select>
        </x-field>
    </div>
</x-card>

<x-card title="Call document">
    <x-field :label="$call?->call_document ? 'Replace the call document' : 'Call document'" name="call_document" help="PDF or Word">
        @if($call?->call_document)
            <p class="mb-2 text-[13px] text-gray-700">On file: <a href="{{ route('calls.document', $call) }}" class="text-primary hover:underline">{{ basename($call->call_document) }}</a></p>
        @endif
        <label class="flex min-h-11 cursor-pointer items-center gap-2.5 rounded-lg border border-dashed border-input px-3 py-2 hover:bg-muted @error('call_document') border-danger @enderror"
               x-data="{ name: '' }">
            <x-icon name="upload" class="text-muted-foreground" />
            <span class="flex-1 text-[13.5px] text-gray-700" x-text="name || 'Choose a file'">Choose a file</span>
            <input id="call_document" type="file" name="call_document" accept=".pdf,.doc,.docx" class="sr-only" x-on:change="name = $event.target.files[0]?.name || ''">
        </label>
    </x-field>
</x-card>
