<?php

namespace App\Support;

use App\Models\Seed\SeedApplication;
use App\Models\Seed\SeedReviewerAssignment;
use App\Models\User;
use App\Services\SeedGrant\Workflow;
use App\Support\SeedGrant as S;
use Illuminate\Support\Collection;

/**
 * Who GMU can pick to review a concept note: people with the Reviewer role, less the
 * applicant, anyone else ruled out for this call and those already on the panel. Each comes
 * with what helps choose (centre, section, open reviews) and the name flag against this
 * note's mentor and co-investigators. Used by the note's own page and by GMU's desk.
 */
final class ReviewerPool
{
    /** @var Collection<int, User> */
    private Collection $people;

    /** @var Collection<int, int> reviews each still has to send, by person */
    private Collection $open;

    public function __construct(private Workflow $workflow)
    {
        $this->people = User::where('is_active', true)->where('is_reviewer', true)->orderBy('name')
            ->get(['id', 'name', 'designation', 'research_center', 'department']);

        $this->open = SeedReviewerAssignment::active()->whereIn('reviewer_id', $this->people->pluck('id'))
            ->whereHas('application', fn ($q) => $q->whereIn('status', [S::CONCEPT_REVIEW, S::PROPOSAL_REVIEW]))
            ->with('application.rounds.reviews')->get()
            ->reject(fn ($a) => $a->submittedIn($a->application->openRound($a->stage)) !== null)
            ->countBy('reviewer_id');
    }

    /** @param array<string, ?SeedReviewerAssignment> $slots Workflow::conceptSlots() */
    public function for(SeedApplication $application, array $slots): Collection
    {
        $out = $this->workflow->excludedReviewerIds($application)
            ->push($application->pi_id)
            ->merge(collect($slots)->filter()->pluck('reviewer_id'));

        // Anyone whose 48 hours on this very note already ran out: GMU may pick them again, knowing it.
        $ranOut = $application->assignments()->where('stage', 'concept')->whereNotNull('released_at')->pluck('reviewer_id');

        // And anyone who said they cannot review it.
        $declined = $application->assignments()->where('stage', 'concept')->whereNotNull('declined_at')->pluck('reviewer_id');

        return $this->people->whereNotIn('id', $out)->map(fn (User $u) => [
            'id'      => $u->id,
            'name'    => $u->name,
            'about'   => collect([$u->designation, $u->research_center, $u->department])->filter()->implode(' · '),
            'centre'  => $u->research_center,
            'open'    => $this->open[$u->id] ?? 0,
            'flag'    => $this->workflow->nameFlag($u, $application),
            'ranOut'  => $ranOut->contains($u->id),
            'declined' => $declined->contains($u->id),
        ])->values();
    }
}
