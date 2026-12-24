<?php

namespace App\Http\Controllers;

use App\Models\Donor;
use App\Models\FinderRun;
use App\Models\FoundCall;
use App\Models\FundingCall;
use App\Services\CallFinder;
use App\Support\GmuWaiting;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * What GMU does with the call finder: uploads a file of found calls when the daily search could
 * not hand them over itself (FoundCallsLinkController), then takes each one through three
 * steps: read it, check every fact on the funder's page, post it. Or dismisses it. The found calls wait on GMU's dashboard (the "found" pile). These pages work
 * while the donor pages are switched off: a call is then saved as a draft.
 */
class FoundCallsController extends Controller
{
    /** A file the search left. Opening the funders' pages takes minutes, so it is checked after this page has been answered. */
    public function upload(Request $request)
    {
        $this->authorize('create', FundingCall::class);
        $request->validate(['file' => 'required|file|extensions:json|max:2048'], [
            'file.required' => 'Choose the file of found calls.', 'file.extensions' => 'Choose the found calls file: its name ends in .json.',
            'file.max' => 'This file is too large. A file of found calls is under 2 MB.']);

        $calls = CallFinder::read($request->file('file')->get());
        if (! $calls || count($calls) > CallFinder::MOST) {
            return back()->withErrors(['file' => $calls ? 'This file holds more than ' . CallFinder::MOST . ' calls. Split it and upload the parts.' : 'This is not a file of found calls, or there are no calls in it.']);
        }
        if (FinderRun::underWay()->exists()) {
            return back()->with('error', 'The portal is still checking the last file. Upload this one when it has finished.');
        }
        $run = FinderRun::create(['started_at' => now(), 'status' => 'waiting', 'requested_by' => auth()->id(), 'calls' => $calls, 'filtered' => []]);
        CallFinder::checkAfterResponse($run);

        return back()->with('success', 'The portal is checking ' . count($calls) . ' ' . str('call')->plural(count($calls)) . ' on the funders’ own pages. This takes a few minutes. You will be told when it finishes.');
    }

    /** The call's own page: checking its facts and, once every one is checked, the posting form. */
    public function show(Request $request, FoundCall $foundCall)
    {
        $this->authorize('create', FundingCall::class);
        if ($foundCall->status !== 'new') {
            return redirect()->route('dashboard')->with('error', 'GMU has already decided on this call.');
        }

        return view('calls.from-found', [
            'found'     => $foundCall,
            'step'      => $foundCall->ready() && $request->query('step') !== 'check' ? 'post' : 'check',
            'donors'    => Donor::orderBy('name')->get(),
            'draftOnly' => ! config('gmu.external_grants'),
        ]);
    }

    /** One fact, checked on the funder's page: as it stands, or corrected. */
    public function check(Request $request, FoundCall $foundCall)
    {
        $this->authorize('create', FundingCall::class);
        $fact = $request->validate(['fact' => ['required', Rule::in(array_keys(FoundCall::FACTS))]])['fact'];

        $undo = $request->boolean('undo');
        $values = $undo ? [] : $request->validate(match ($fact) {
            'link'            => ['link' => 'required|url:http,https|max:500'],
            'deadline'        => ['deadline' => ['required', 'date', 'after:today', ...($foundCall->loi_deadline ? ['after_or_equal:' . $foundCall->loi_deadline->toDateString()] : [])]],
            'amount'          => ['amount' => 'nullable|numeric|min:0|max:9999999999', 'currency' => 'nullable|required_with:amount|alpha|size:3'],
            'per_institution' => ['per_institution' => 'required|in:not_stated,no_limit,limited', 'per_institution_count' => 'nullable|required_if:per_institution,limited|integer|between:1,100'],
            'stages'          => ['stages' => 'required|in:not_stated,one,letter_of_intent_first', 'loi_deadline' => ['nullable', 'required_if:stages,letter_of_intent_first', 'date', 'after_or_equal:today', 'before_or_equal:' . $foundCall->deadline->toDateString()]],
            'eligibility'     => ['eligibility' => 'required|string|max:2000'],
        }, [
            'deadline.after' => 'The deadline must be after today. If the call has closed, dismiss it.',
            'deadline.after_or_equal' => 'The deadline cannot be before the first stage, ' . $foundCall->loi_deadline?->format('j M Y') . '.',
            'currency.*' => 'Give the currency in three letters, such as USD.',
            'per_institution_count.*' => 'Say how many applications each institution may send, from 1 to 100.',
            'loi_deadline.required_if' => 'Give the date the first stage closes.',
            'loi_deadline.*' => 'The first stage must close between today and the full application’s deadline, ' . $foundCall->deadline->format('j M Y') . '.',
            'eligibility.required' => 'Say who the funder allows to apply.',
        ]);
        $values = match (true) {
            $undo                        => [],
            $fact === 'amount'           => (float) ($values['amount'] ?? 0) > 0 ? ['amount' => $values['amount'], 'currency' => strtoupper($values['currency'])] : ['amount' => null],
            $fact === 'per_institution'  => ['per_institution' => $values['per_institution'], 'per_institution_count' => $values['per_institution'] === 'limited' ? (int) $values['per_institution_count'] : null],
            $fact === 'stages'           => ['stages' => $values['stages'], 'loi_deadline' => $values['stages'] === 'letter_of_intent_first' ? $values['loi_deadline'] : null],
            $fact === 'eligibility'      => $values + ['can_nimr_apply' => 'yes'],
            default                      => $values,
        };

        // Two people may be checking the same call: each check is written onto the latest record.
        $found = DB::transaction(function () use ($request, $foundCall, $fact, $values, $undo) {
            $found = FoundCall::whereKey($foundCall->id)->lockForUpdate()->first();
            if ($found?->status !== 'new') {
                return null;
            }
            $undo ? $found->update(['checks' => array_diff_key($found->checks ?? [], [$fact => 1])]) : $found->check($fact, $values, $request->user());

            return $found;
        });
        if (! $found) {
            return redirect()->route('dashboard')->with('error', 'GMU has already decided on this call.');
        }
        if ($found->ready()) {
            return redirect()->route('found-calls.show', $found)->with('success', 'Every fact is checked. Read what staff will see, then post it.');
        }

        return redirect()->to(route('found-calls.show', [$found, 'step' => 'check']) . '#fact-' . ($undo ? $fact : $found->leftToCheck()[0]));
    }

    public function post(Request $request, FoundCall $foundCall)
    {
        $this->authorize('create', FundingCall::class);
        if ($foundCall->status === 'new' && ! $foundCall->ready()) {
            return redirect()->route('found-calls.show', $foundCall)->with('error', 'Check every fact on the funder’s page before you post this call.');
        }
        // Staff cannot open donor calls while those pages are switched off, so nothing is announced.
        if (! config('gmu.external_grants')) {
            $request->merge(['status' => 'draft']);
        }

        $call = DB::transaction(function () use ($request, $foundCall) {
            $found = FoundCall::whereKey($foundCall->id)->lockForUpdate()->first();
            if ($found?->status !== 'new') {
                return null;
            }
            // What was checked is what is posted; it is changed by checking it again.
            $request->merge(['link' => $found->link, 'deadline' => $found->deadline->toDateString(), 'eligibility' => $found->whoCanApply()]
                + ($found->amount === null ? ['estimated_budget' => null, 'currency' => Money::base()] : ($found->heldCurrency() ? ['estimated_budget' => $found->amount, 'currency' => $found->currency] : [])));
            if ($request->input('donor_id') === 'new') {
                $request->merge(['donor_id' => Donor::firstOrCreate(['name' => $found->funder], ['type' => 'other'])->id]);
            }
            $call = CallsController::record($request);
            $found->update(['status' => 'posted', 'funding_call_id' => $call->id, 'decided_by' => auth()->id(), 'decided_at' => now()]);

            return $call;
        });
        if (! $call) {
            return redirect()->route('dashboard')->with('error', 'GMU has already decided on this call.');
        }

        return $this->next($foundCall, match (true) {
            $call->status === 'open' => '“' . $call->title . '” is posted. Staff can now say they are interested.',
            default                  => '“' . $call->title . '” is saved as a draft. Staff do not see it yet.',
        });
    }

    public function dismiss(Request $request, FoundCall $foundCall)
    {
        $this->authorize('create', FundingCall::class);
        $data = $request->validate(['reason' => 'required|string|max:1000'], ['reason.required' => 'Say why GMU is not taking it up.']);

        if ($foundCall->status !== 'new') {
            return back()->with('error', 'GMU has already decided on this call.');
        }
        $foundCall->update(['status' => 'dismissed', 'dismiss_reason' => $data['reason'], 'decided_by' => auth()->id(), 'decided_at' => now()]);

        return $this->next($foundCall, '“' . $foundCall->title . '” is dismissed. If the search finds it again, the portal skips it.');
    }

    /** Back to the found calls on the dashboard, with the next to close open. */
    private function next(FoundCall $finished, string $done)
    {
        $next = GmuWaiting::found()->pluck('model')->first(fn ($call) => $call->firstDeadline()->gte($finished->firstDeadline()));

        return redirect()->route('dashboard', ['pile' => 'found'] + ($next ? ['call' => $next->id] : []))->with('success', $done);
    }
}
