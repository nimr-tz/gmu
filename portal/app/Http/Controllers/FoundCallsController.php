<?php

namespace App\Http\Controllers;

use App\Models\Donor;
use App\Models\FinderRun;
use App\Models\FoundCall;
use App\Models\FundingCall;
use App\Services\CallFinder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * What GMU does with the call finder: uploads a file of found calls when the daily search could
 * not hand them over itself (FoundCallsLinkController), then posts each one or dismisses it. The found calls wait on GMU's dashboard (the "found" pile). These pages work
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

    /** The posting form filled from the found call's brief, with each fact and the funder's words above it. */
    public function show(FoundCall $foundCall)
    {
        $this->authorize('create', FundingCall::class);
        if ($foundCall->status !== 'new') {
            return redirect()->route('dashboard')->with('error', 'GMU has already decided on this call.');
        }

        return view('calls.from-found', [
            'found'     => $foundCall,
            'donors'    => Donor::orderBy('name')->get(),
            'draftOnly' => ! config('gmu.external_grants'),
        ]);
    }

    public function post(Request $request, FoundCall $foundCall)
    {
        $this->authorize('create', FundingCall::class);
        // Staff cannot open donor calls while those pages are switched off, so nothing is announced.
        if (! config('gmu.external_grants')) {
            $request->merge(['status' => 'draft']);
        }

        $call = DB::transaction(function () use ($request, $foundCall) {
            $found = FoundCall::whereKey($foundCall->id)->lockForUpdate()->first();
            if ($found?->status !== 'new') {
                return null;
            }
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

        return $this->next(match (true) {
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

        return $this->next('“' . $foundCall->title . '” is dismissed. If a later file brings it again, the portal skips it.');
    }

    /** Back to the found calls on the dashboard, where the next one waits. */
    private function next(string $done)
    {
        return redirect()->route('dashboard', ['pile' => 'found'])->with('success', $done);
    }
}
