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

        $donor = [];
        if (! $approver) {
            $donor[] = ['Funding calls', route('calls.index'), 'globe', 'calls.*', $gmu ? GmuWaiting::found()->count() ?: null : null];
        }
        if ($approver) {
            $toClear = Proposal::where('status', 'approved')->with('approvals')
                ->withCount(['reviews as approved_reviews_count' => fn ($q) => $q->where('status', 'approved')])
                ->get()->filter(fn ($p) => DonorLook::awaiting($p) === $role)->count();
            $donor[] = ['Proposals to clear', route('proposals.index', ['stage' => 'clearance']), 'file-text', 'proposals.*', $toClear ?: null];
        } elseif ($role !== 'finance_officer') {
            $donor[] = [$staff ? 'My proposals' : 'Proposals', route('proposals.index'), 'file-text', 'proposals.*', null];
        }
        // Staff see My awards and My reports once they lead or work on an award (or while on one of
        // those pages): before that both are empty.
        $awards = $role !== 'pi' || request()->routeIs('awards.*', 'reports.*') || StaffNav::hasAwards($user);
        if ($awards) {
            $donor[] = [$staff ? 'My awards' : 'Awards', route('awards.index'), 'award', 'awards.*', null];
        }
        if (! $approver && $awards) {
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
