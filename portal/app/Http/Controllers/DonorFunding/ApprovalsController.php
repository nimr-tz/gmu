<?php

namespace App\Http\Controllers\DonorFunding;

use App\Http\Controllers\Controller;
use App\Models\DonorApplication as A;
use App\Models\FundingCall;
use App\Models\User;
use App\Services\DonorFunding\Applying;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;

/** What the coordinator sent the DRCP or the Director General to approve, by call. */
class ApprovalsController extends Controller implements HasMiddleware
{
    public function __construct(private Applying $applying) {}

    public static function middleware(): array { return [new Middleware('role:drcp,dg')]; }

    public static function level(User $user): string { return $user->hasRole('dg') ? 'dg' : 'drcp'; }

    public static function waiting(User $user)
    {
        return A::with(['lead', 'call.donor', 'files', 'people.user'])->where('status', self::level($user) === 'dg' ? A::DG : A::DRCP)->orderBy('due_on')->get()->reject(fn (A $a) => $a->involves($user))->values();
    }

    /** Calls where two people want to lead and could not agree; the DRCP settles those. */
    public static function toSettle(User $user)
    {
        return self::level($user) !== 'drcp' ? collect() : FundingCall::with('donor')->whereNotNull('leads_to_drcp_at')->get();
    }

    public function index(Request $request)
    {
        $user = $request->user();
        $level = self::level($user);
        $waiting = self::waiting($user);
        $calls = $waiting->groupBy(fn (A $a) => $a->funding_call_id ?? 'own' . $a->id);
        $coming = A::with('lead')->where('route', 'lead')->whereIn('funding_call_id', $waiting->pluck('funding_call_id')->filter())->whereIn('status', [A::GMU, A::REVIEWING, A::ANSWERING, A::CHECKING])->get()->groupBy('funding_call_id');

        return view('donor.approvals', ['level' => $level, 'waiting' => $waiting, 'calls' => $calls, 'coming' => $coming, 'settle' => self::toSettle($user),
            'done' => A::with('lead')->whereNotNull($level . '_at')->latest($level . '_at')->take(6)->get()]);
    }

    public function approve(Request $request)
    {
        $user = $request->user();
        $ids = (array) $request->validate(['applications' => ['required', 'array']])['applications'];
        $mine = self::waiting($user)->whereIn('id', $ids);
        if ($mine->isEmpty()) {
            return back()->with('error', 'This has already moved on. The page now shows what is waiting.');
        }
        $mine->each(fn (A $a) => $this->applying->approve($a, $user, self::level($user)));

        return back()->with('success', ($mine->count() === 1 ? 'You approved it. It is' : 'You approved ' . $mine->count() . ' proposals. They are') . (self::level($user) === 'drcp' ? ' now with the Director General.' : ' back with GMU, who adds the signed letter.'));
    }

    public function settle(Request $request, FundingCall $call)
    {
        abort_unless(self::level($request->user()) === 'drcp' && $call->leads_to_drcp_at !== null, 404);
        $winner = $call->leads()->with('people')->findOrFail($request->input('application'));
        abort_if($call->leads()->with('people')->get()->contains(fn (A $a) => $a->involves($request->user())), 403);
        $this->applying->settleLead($call, $winner);

        return back()->with('success', $winner->lead->name . ' leads for NIMR. Everyone has been told.');
    }
}
