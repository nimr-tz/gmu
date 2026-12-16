<?php

namespace App\Support;

use App\Models\Proposal;
use App\Models\Report;
use App\Models\User;

/**
 * The donor funding (external grants) groups of the side panel, by role, from the
 * owner's "Side panel by role" design: Donor funding, Resources and Insight, each
 * with its coloured mark. Only shown while GMU_EXTERNAL_GRANTS is on.
 * Each item: [label, url, icon, active route pattern, count or null].
 */
final class DonorNav
{
    /** Group marks: the small square before each heading. */
    public const MARKS = [
        'Seed grant (internal)'    => 'bg-primary',
        'Donor funding (external)' => 'bg-violet-500',
        'Resources'                => 'bg-sky-500',
        'Insight'                  => 'bg-pink-500',
        'Review panel'             => 'bg-emerald-500',
    ];

    /** @return array<string, array<int, array{0:string,1:string,2:string,3:string,4:?int}>> */
    public static function groups(User $user): array
    {
        if ($user->isSystemAdmin()) {
            return []; // no part in grants
        }

        $role = $user->role?->name;
        $gmu = in_array($role, ['coordinator', 'planning_officer'], true);
        $staff = in_array($role, User::RESEARCH_ROLES, true);
        $approver = in_array($role, ['drcp', 'dg'], true);
        $atAward = $user->startsAtAward(); // Finance and Legal: no calls, no proposals

        $donor = [];
        if (! $approver && ! $atAward) {
            // GMU: calls staff shared, waiting to be posted or turned down.
            $shared = $gmu ? \App\Models\SharedCall::where('status', 'new')->count()
                + \App\Models\FoundCall::where('status', 'new')->whereDate('deadline', '>=', today())->count() : 0;
            $donor[] = ['Funding calls', route('calls.index'), 'globe', 'calls.*', $shared ?: null];
        }
        if ($staff) {
            $donor[] = ['Share a call', route('shared-calls.create'), 'link', 'shared-calls.*', null];
        }
        if ($approver) {
            $toClear = Proposal::where('status', 'approved')->with('approvals')
                ->withCount(['reviews as approved_reviews_count' => fn ($q) => $q->where('status', 'approved')->whereIn('review_type', array_keys(\App\Models\Proposal::TRACKS))])
                ->get()->filter(fn ($p) => DonorLook::awaiting($p) === $role)->count();
            $donor[] = ['Proposals to approve', route('proposal-approvals.index'), 'check-circle', 'proposal-approvals.*', $toClear ?: null];
            $donor[] = ['All proposals', route('proposals.index'), 'file-text', 'proposals.*', null];
        } elseif (! $atAward) {
            $donor[] = [$staff ? 'My proposals' : 'Proposals', route('proposals.index'), 'file-text', 'proposals.*', null];
        }
        // Named for a proposal's technical or budget review, now or before (the owner, 16 Dec 2026).
        if (in_array($role, array_merge(...array_values(User::TRACK_ROLES)), true)) {
            $tracks = array_keys(Proposal::TRACKS);
            $open = \App\Models\ProposalReview::where('reviewer_id', $user->id)->whereIn('review_type', $tracks)->where('status', 'pending')
                ->whereHas('proposal', fn ($q) => $q->where('status', 'internal_review'))->count();
            if ($open || \App\Models\ProposalReview::where('reviewer_id', $user->id)->whereIn('review_type', $tracks)->exists()
                || \App\Models\ProposalReviewEntry::where('author_id', $user->id)->whereIn('source', $tracks)->exists()) {
                $donor[] = ['Reviews for you', route('proposal-reviews.index'), 'clipboard-check', 'proposal-reviews.*', $open ?: null];
            }
        }
        $donor[] = [$staff ? 'My awards' : 'Awards', route('awards.index'), 'award', 'awards.*', null];
        if (! $approver) {
            $late = Report::where('status', 'pending')->whereDate('due_date', '<', today())
                ->when($staff, fn ($q) => $q->whereHas('award.proposal', fn ($p) => $p->where('lead_pi_id', $user->id)))
                ->count();
            $donor[] = [$staff ? 'My reports' : 'Reports', route('reports.index'), 'clipboard-list', 'reports.*', $late ?: null];
        }

        $resources = [['Documents', route('documents.index'), 'folder', 'documents.*', null]];
        if ($gmu) {
            $resources[] = ['Donors', route('donors.index'), 'building', 'donors.*', null];
        }
        if ($role !== 'finance_officer') {
            $resources[] = ['Donor policies', route('donor-policies.index'), 'book', 'donor-policies.*', null];
        }
        if ($gmu || $staff) {
            $resources[] = ['Proposal library', route('library.index'), 'layers', 'library.*', null];
        }
        if ($gmu) {
            $resources[] = ['Researcher profiles', route('researchers.index'), 'users', 'researchers.*', null];
        }

        $insight = [];
        if ($user->can('view-analytics')) {
            $insight[] = ['Analytics', route('analytics'), 'chart', 'analytics', null];
        }
        if (in_array($role, ['coordinator', 'planning_officer', 'finance_officer'], true)) {
            $insight[] = ['AI tools', route('ai.hub'), 'sparkles', 'ai.*', null];
        }

        return array_filter([
            'Donor funding (external)' => $donor,
            'Resources'                => $resources,
            'Insight'                  => $insight,
        ]);
    }
}
