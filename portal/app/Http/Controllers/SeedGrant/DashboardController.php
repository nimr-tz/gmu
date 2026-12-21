<?php

namespace App\Http\Controllers\SeedGrant;

use App\Http\Controllers\Controller;
use App\Models\Seed\SeedApplication;
use App\Models\Seed\SeedCall;
use App\Models\Seed\SeedReviewerAssignment;
use App\Models\User;
use App\Services\SeedGrant\Workflow;

/** The seed grant dashboard each role lands on. */
class DashboardController extends Controller
{
    public function __construct(private Workflow $workflow) {}

    public function render(User $user)
    {
        $call = SeedCall::current();

        if ($user->can('manage-seed-grants')) {
            return SeedCall::exists() ? app(\App\Http\Controllers\DashboardController::class)->office($user, $this->workflow) : view('seed.dashboard-no-call', ['user' => $user]);
        }
        if ($call && ApprovalsController::levelFor($user)) {
            return redirect()->route('seed.approvals.index');
        }

        // An applicant's dashboard (the owner's design): all their applications, what needs
        // them first; or, before they apply, the calls open for concept notes.
        $applications = SeedApplication::with(['rounds.reviews.assignment', 'budgetItems', 'call'])
            ->where('pi_id', $user->id)->latest('id')->get();

        $reviewing = SeedReviewerAssignment::where('reviewer_id', $user->id)->whereNull('removed_at')->exists();
        if (\App\Support\RoleSwitch::startsAtReviews($user)) {
            return redirect()->route('seed.reviews.index');
        }

        $calls = SeedCall::where('status', '!=', 'draft')->orderBy('concept_deadline')->get();

        return view('seed.dashboard-applicant', [
            'user'         => $user,
            'applications' => $applications,
            'openCalls'    => $calls->filter->acceptingConceptNotes()->values(),
            'closedCalls'  => $calls->reject->acceptingConceptNotes()->sortByDesc('id')->values(),
            'reviewing'    => $reviewing,
        ]);
    }

    /** The seed grant overview's old address: GMU has one dashboard now. */
    public function overview()
    {
        abort_unless(auth()->user()->can('manage-seed-grants'), 403);

        return redirect()->route('dashboard');
    }
}
