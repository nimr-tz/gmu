<?php

namespace App\Http\Controllers;

use App\Models\SharedCall;
use App\Services\DonorCalls;
use App\Support\GrantFiles;
use App\Support\UploadRules;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * Staff share a call they found (the owner, 16 Dec 2026): the link, donor, title, the donor's
 * deadline and why it is worth a look now, with the call document if they have it. Nothing
 * about interest or leading. GMU posts it, or says why not.
 */
class SharedCallsController extends Controller
{
    public function create(Request $request)
    {

        $mine = SharedCall::with('fundingCall')->where('shared_by', $request->user()->id)->latest()->get();

        return view('calls.share', compact('mine'));
    }

    public function store(Request $request, DonorCalls $calls)
    {

        $data = $request->validate([
            'link'       => 'required|url|max:500',
            'donor_name' => 'required|string|max:255',
            'title'      => 'required|string|max:255',
            'deadline'   => 'required|date|after_or_equal:today',
            'why'        => 'required|string|min:20|max:2000',
            'document'   => UploadRules::office(),
        ], [
            'link.url'     => 'Paste the full link to the donor’s page, starting with https://',
            'why.min'      => 'Say in a sentence or two why it is worth a look now.',
            'deadline.after_or_equal' => 'The donor’s deadline has passed.',
        ]);

        [$answer, $call] = $calls->share($request->user(), $data, $request->file('document'));

        return match ($answer) {
            'have' => $call
                ? redirect()->route('calls.show', $call)->with('success', 'GMU already has this call. If it fits your work, say here whether you would lead it or join a team.')
                : redirect()->route('shared-calls.create')->with('success', 'GMU already has this call. Staff will see it when it opens.'),
            'already' => redirect()->route('shared-calls.create')->with('success', 'Thank you. A colleague has already shared this call, and GMU will post it.'),
            default => redirect()->route('shared-calls.create')->with('success', 'Thank you. GMU will receive this and post the call.'),
        };
    }

    /** GMU is not taking it up: a short reason, which the sharer reads. */
    public function decline(Request $request, SharedCall $sharedCall, DonorCalls $calls)
    {
        $this->authorize('create', \App\Models\FundingCall::class);
        $data = $request->validate(['reason' => 'required|string|max:1000'], ['reason.required' => 'Say briefly why, for the person who shared it.']);

        try {
            $calls->declineShared($sharedCall->load('sharedBy'), $data['reason'], $request->user());
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', $sharedCall->sharedBy?->name . ' has been told why.');
    }

    public function document(Request $request, SharedCall $sharedCall)
    {
        abort_unless($request->user()->id === $sharedCall->shared_by || $request->user()->can('create', \App\Models\FundingCall::class), 403);

        return GrantFiles::download($sharedCall->document);
    }
}
