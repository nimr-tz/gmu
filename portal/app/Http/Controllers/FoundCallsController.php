<?php

namespace App\Http\Controllers;

use App\Models\FoundCall;
use App\Models\FundingCall;
use Illuminate\Http\Request;

/** GMU dismisses a call the finder found, with a reason that steers next week's search. */
class FoundCallsController extends Controller
{
    public function dismiss(Request $request, FoundCall $foundCall)
    {
        $this->authorize('create', FundingCall::class);
        $data = $request->validate(['reason' => 'required|string|max:1000'], ['reason.required' => 'Say why: the finder reads the reason and looks for fewer calls like it.']);

        if ($foundCall->status !== 'new') {
            return back()->with('error', 'GMU has already decided on this call.');
        }
        $foundCall->update(['status' => 'dismissed', 'dismiss_reason' => $data['reason'], 'decided_by' => auth()->id(), 'decided_at' => now()]);

        return redirect()->to(route('calls.index') . '#found')->with('success', 'Dismissed. Next week’s search will skip it and look for fewer calls like it.');
    }
}
