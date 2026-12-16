<?php

namespace App\Services;

use App\Models\CallInterest;
use App\Models\FundingCall;
use App\Models\Proposal;
use App\Models\ProposalApproval;
use App\Models\ProposalForward;
use App\Models\ProposalReview;
use App\Models\ProposalReviewEntry;
use App\Models\ProposalTeamMember;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * The donor funding proposal, from the coordinator's selection of a PI to the Director
 * General's approval (the owner, 14 Dec 2026). The GMU coordinator is the hub: she
 * selects the PIs, sends a proposal to the three reviewers, reads their comments first
 * and forwards them to the PI with her own note, sends a fully reviewed proposal to the
 * DRCP, and receives the DRCP's and the DG's returns. The DRCP's clearance goes straight
 * to the DG. Every step goes through here, and here people are told, in the portal and
 * by email.
 */
class DonorProposals
{
    public function __construct(private Notifier $notifier) {}

    // ── The call: selecting PIs ─────────────────────────────────────────────

    /**
     * Select PIs from those interested. Each one leads a new proposal on the call, up to
     * the number the call allows. Those not ticked stay as they were: they are not told
     * anything and stay available for a team.
     *
     * @param  array<int>  $userIds
     * @return array<int, Proposal>
     */
    public function selectPis(FundingCall $call, array $userIds, ?string $note, User $by, ?string $reason = null): array
    {
        // Only those who said they would lead it (the owner, 16 Dec 2026).
        $interests = $call->pendingLeads()->with('user')->whereIn('user_id', $userIds)->get();

        if ($interests->count() > $call->placesLeft()) {
            throw new RuntimeException(sprintf(
                'This call allows %d %s. You can select %d more.',
                $call->proposals_allowed, $call->proposals_allowed === 1 ? 'proposal' : 'proposals', $call->placesLeft()
            ));
        }

        // More want to lead than there are places: the coordinator says why she chose (kept for GMU, the DRCP, the DG and the audit register).
        $reason = trim((string) $reason) ?: null;
        if ($call->pendingLeads()->count() > $call->placesLeft() && $reason === null) {
            throw new RuntimeException('More people want to lead this call than it has places. Write a short reason for your choice; staff don\'t see it.');
        }

        $proposals = [];

        DB::transaction(function () use ($interests, $call, $note, $reason, $by, &$proposals) {
            foreach ($interests as $interest) {
                $interest->update(['status' => 'selected', 'gmu_notes' => $note, 'pick_reason' => $reason, 'decided_at' => now(), 'decided_by' => $by->id]);

                $proposal = Proposal::create([
                    'funding_call_id'        => $call->id,
                    'lead_pi_id'             => $interest->user_id,
                    'assigned_officer_id'    => $by->id,
                    'title'                  => $call->title,
                    'initiation_type'        => 'gmu_initiated',
                    'status'                 => 'concept',
                    'target_submission_date' => $call->deadline,
                    'currency'               => $call->currency ?: \App\Support\Money::base(),
                ]);
                $this->openTracks($proposal);

                $proposals[] = [$interest, $proposal];
            }
        });

        foreach ($proposals as [$interest, $proposal]) {
            $interest->setRelation('fundingCall', $call);
            $this->notifier->selectedToLead($interest, $proposal);
        }

        return array_column($proposals, 1);
    }

    /** Someone said they are interested in a call: GMU hears, the first time. */
    public function interestSent(CallInterest $interest, bool $first): void
    {
        if (! $first) {
            return;
        }

        $call = $interest->fundingCall;
        $this->notifier->tell(
            $this->notifier->withRole(['coordinator', 'planning_officer']),
            'call_interest',
            $interest->user->name . ' is interested in a call',
            sprintf('%s has said they are interested in "%s" and wrote why it fits their work. The coordinator selects the PI from those interested.', $interest->user->name, $call->title),
            $call,
            'gmu',
            'Read their interest'
        );
    }

    // ── The team ────────────────────────────────────────────────────────────

    public function addMember(Proposal $proposal, User $member, string $role, User $by): ProposalTeamMember
    {
        $row = $proposal->teamMembers()->create(['user_id' => $member->id, 'role' => $role]);
        $roleName = $role === 'collaborator' ? 'a collaborator' : 'a co-investigator';

        $this->notifier->tell($member, 'team_added', 'Added to a proposal team',
            sprintf('%s has added you to "%s" as %s.', $by->name, $proposal->title, $roleName), $proposal);
        $this->notifier->tell($this->notifier->coordinators(), 'team_changed', 'Team change on ' . $proposal->reference(),
            sprintf('%s added %s to the team on "%s" as %s.', $by->name, $member->name, $proposal->title, $roleName), $proposal);

        return $row;
    }

    public function removeMember(Proposal $proposal, ProposalTeamMember $row, User $by): void
    {
        $name = $row->user?->name ?? 'A former staff member';
        $row->delete();

        $this->notifier->tell($this->notifier->coordinators(), 'team_changed', 'Team change on ' . $proposal->reference(),
            sprintf('%s removed %s from the team on "%s".', $by->name, $name, $proposal->title), $proposal);
    }

    /** The coordinator's note to the PI about the team: a suggestion, not an approval step. */
    public function teamNote(Proposal $proposal, ?string $note, User $by): void
    {
        $proposal->update(['team_note' => $note ?: null, 'team_note_by' => $note ? $by->id : null, 'team_note_at' => $note ? now() : null]);

        if ($note) {
            $this->notifier->tell($proposal->leadPi, 'team_note', 'A note from GMU about your team',
                sprintf('%s wrote about the team on "%s": %s', $by->name, $proposal->title, $note), $proposal, 'update', 'Read the note');
        }
    }

    // ── To the reviewers and back ───────────────────────────────────────────

    /** The PI says the proposal is ready: it goes to the coordinator, and the team stops editing. */
    public function markReady(Proposal $proposal, User $by): void
    {
        if (! $proposal->isWithTeam()) {
            throw new RuntimeException('This proposal is not with the team, so it cannot be sent to GMU.');
        }
        if ($proposal->documents()->doesntExist()) {
            throw new RuntimeException('Upload the proposal before you send it to GMU.');
        }
        if (! $proposal->juniorRule()['met']) {
            throw new RuntimeException(sprintf('This call needs a junior member on the team (fewer than %d years at NIMR). Add one before you send it to GMU.', $proposal->fundingCall->junior_max_years));
        }

        $proposal->update(['ready_for_review_at' => now(), 'returned_at' => null,
            'status' => $proposal->status === 'concept' ? 'under_development' : $proposal->status]);

        $this->notifier->tell($this->notifier->coordinators(), 'proposal_ready', 'Ready for review: ' . $proposal->reference(),
            sprintf('%s has sent "%s" to GMU. Read it, then send it to the reviewers%s.', $by->name, $proposal->title,
                $proposal->isReviewComplete() ? ' or, as all three tracks already support it, to the DRCP' : ''),
            $proposal, 'gmu');
    }

    /**
     * The coordinator sends the proposal to the reviewers: a new round. Every version
     * uploaded so far is stamped with the round and can no longer be deleted. Tracks that
     * already support it stay done; the others are asked again.
     */
    public function sendToReviewers(Proposal $proposal, User $by): void
    {
        if (! $proposal->isWithGmu() || $proposal->unforwardedEntries()->exists()) {
            throw new RuntimeException('This proposal is not waiting on GMU to send it to review.');
        }

        $round = (int) $proposal->review_round + 1;

        DB::transaction(function () use ($proposal, $round) {
            $proposal->update(['status' => 'internal_review', 'review_round' => $round, 'ready_for_review_at' => null, 'returned_at' => null]);
            $proposal->documents()->whereNull('review_round')->update(['review_round' => $round]);
            $this->openTracks($proposal);
            $proposal->reviews()->where('status', '!=', 'approved')
                ->update(['status' => 'pending', 'reviewer_id' => null, 'comments' => null, 'score' => null, 'reviewed_at' => null]);
        });

        foreach (User::REVIEW_TRACKS as $role => $track) {
            if ($proposal->reviews()->where('review_type', $track)->where('status', 'approved')->exists()) {
                continue;
            }
            foreach ($this->notifier->withRole($role) as $reviewer) {
                if ($reviewer->id !== $proposal->lead_pi_id && ! $proposal->teamMembers()->where('user_id', $reviewer->id)->exists()) {
                    $this->notifier->reviewRequested($proposal, $reviewer, $track);
                }
            }
        }

        $this->notifier->tell($proposal->leadPi, 'proposal_status', 'Your proposal is in internal review',
            sprintf('GMU has sent "%s" to the reviewers (round %d). Their comments come to you through the GMU coordinator.', $proposal->title, $round),
            $proposal);
    }

    /**
     * A reviewer files their track's review. It is kept for good against the round, and
     * goes to the coordinator, not the PI.
     */
    public function recordReview(Proposal $proposal, User $reviewer, string $track, string $decision, string $comments, ?int $score): void
    {
        if ($proposal->status !== 'internal_review') {
            throw new RuntimeException('This proposal is not in internal review.');
        }

        ProposalReview::updateOrCreate(
            ['proposal_id' => $proposal->id, 'review_type' => $track],
            ['reviewer_id' => $reviewer->id, 'status' => $decision, 'comments' => $comments, 'score' => $score, 'reviewed_at' => now()]
        );

        // A second filing in the same round replaces the first, until the coordinator forwards it.
        $proposal->reviewEntries()->where(['round' => $proposal->review_round, 'source' => $track])->whereNull('proposal_forward_id')->delete();
        $proposal->reviewEntries()->create([
            'round' => max(1, (int) $proposal->review_round), 'source' => $track, 'author_id' => $reviewer->id,
            'decision' => $decision, 'comments' => $comments, 'score' => $score,
        ]);

        [$said] = ProposalReviewEntry::DECISIONS[$decision];
        $complete = $proposal->fresh()->isReviewComplete();
        $this->notifier->tell($this->notifier->coordinators(), 'review_in', ucfirst($track) . ' review in: ' . $proposal->reference(),
            sprintf('%s filed the %s review of "%s": %s.%s', $reviewer->name, $track, $proposal->title, strtolower($said),
                $complete ? ' All three tracks now support it: you can send it to the DRCP.' : ' Read the comments and forward them to the PI when you choose.'),
            $proposal, 'gmu', 'Read the review');
    }

    /**
     * The coordinator forwards comments to the PI, exactly as written, with her cover
     * note. If any of them asks for changes, or the proposal was waiting on GMU, the
     * proposal goes back to the team to revise.
     *
     * @param  array<int>  $entryIds
     */
    public function forward(Proposal $proposal, array $entryIds, ?string $note, User $by): ProposalForward
    {
        $entries = $proposal->unforwardedEntries()->whereIn('id', $entryIds)->get();

        if ($entries->isEmpty() && blank($note)) {
            throw new RuntimeException('Choose the comments to forward, or write a note to the PI.');
        }

        $sendsBack = $proposal->isWithGmu()
            || ($proposal->status === 'internal_review' && $entries->contains(fn ($e) => $e->asksForChanges()));

        $forward = DB::transaction(function () use ($proposal, $entries, $note, $by, $sendsBack) {
            $forward = $proposal->forwards()->create(['sent_by' => $by->id, 'note' => $note ?: null, 'sends_back' => $sendsBack]);
            $proposal->reviewEntries()->whereIn('id', $entries->pluck('id'))->update(['proposal_forward_id' => $forward->id]);

            $changes = ['forward_draft' => null, 'forward_draft_by' => null];
            if ($sendsBack) {
                $changes += ['status' => 'under_development', 'ready_for_review_at' => null, 'returned_at' => now(), 'sent_to_drcp_at' => null];
            }
            $proposal->update($changes);

            return $forward;
        });

        $count = $entries->count();
        $this->notifier->tell($proposal->leadPi,
            'comments_forwarded',
            $sendsBack ? 'Changes requested on your proposal' : 'Comments from GMU on your proposal',
            trim(sprintf('%s has sent you %s on "%s".%s %s',
                $by->name,
                $count ? $count . ' ' . ($count === 1 ? 'comment' : 'comments') . ($note ? ' with a note' : '') : 'a note',
                $proposal->title,
                $sendsBack ? ' Please revise, upload the new version with what changed, and send it back to GMU.' : '',
                $note ? '"' . $note . '"' : '')),
            $proposal, $sendsBack ? 'action' : 'update', 'Read the comments');

        return $forward;
    }

    /** The planning officer prepares the cover note; the coordinator decides and sends it. */
    public function saveForwardDraft(Proposal $proposal, ?string $note, User $by): void
    {
        $proposal->update(['forward_draft' => $note ?: null, 'forward_draft_by' => $note ? $by->id : null]);

        if ($note) {
            $this->notifier->tell($this->notifier->coordinators(), 'forward_draft', 'A cover note is ready for you: ' . $proposal->reference(),
                sprintf('%s has drafted the note to the PI on "%s". Read it, change it if you wish, and send it with the comments.', $by->name, $proposal->title),
                $proposal, 'gmu');
        }
    }

    /** All three tracks support it: the coordinator sends it to the DRCP. */
    public function sendToDrcp(Proposal $proposal, User $by): void
    {
        if (! $proposal->isReviewComplete() || ! ($proposal->status === 'internal_review' || $proposal->isWithGmu())) {
            throw new RuntimeException('Only a proposal that all three reviews support, and that is with GMU, can go to the DRCP.');
        }

        DB::transaction(function () use ($proposal) {
            // A new pass through the DRCP and the DG; earlier decisions stay in the history.
            $proposal->approvals()->delete();
            $proposal->documents()->whereNull('review_round')->update(['review_round' => max(1, (int) $proposal->review_round)]);
            $proposal->update(['status' => 'approved', 'sent_to_drcp_at' => now(), 'ready_for_review_at' => null, 'returned_at' => null]);
        });

        $this->notifier->tell($this->notifier->withRole('drcp'), 'proposal_to_clear', 'Proposal to clear: ' . $proposal->reference(),
            sprintf('The GMU coordinator has sent "%s" for institutional clearance. All three internal reviews support it. Clear it for the Director General, or return it with your comments.', $proposal->title),
            $proposal, 'approval', 'Open and decide');
        $this->notifier->tell($proposal->leadPi, 'proposal_status', 'Your proposal is with the DRCP',
            sprintf('All three internal reviews support "%s". GMU has sent it to the DRCP for clearance.', $proposal->title), $proposal);
    }

    // ── The DRCP and the Director General ───────────────────────────────────

    public function decide(Proposal $proposal, string $level, string $status, ?string $comments, User $by): ProposalApproval
    {
        if ($proposal->status !== 'approved' || $proposal->awaitingApprovalAt() !== $level) {
            throw new RuntimeException($level === 'dg' && ! $proposal->hasApprovalAt('drcp')
                ? 'The DRCP has not cleared this proposal yet.'
                : 'This proposal is not waiting on this decision.');
        }

        $approval = ProposalApproval::updateOrCreate(
            ['proposal_id' => $proposal->id, 'level' => $level],
            ['status' => $status, 'decided_by' => $by->id, 'decided_at' => now(), 'comments' => $comments ?: null,
                'letter_of_support_issued' => $level === 'dg' && $status === 'approved']
        );
        $proposal->load('approvals');
        $who = $level === 'dg' ? 'The Director General' : 'The DRCP';

        if ($status === 'returned') {
            // It comes back to the coordinator, who forwards the comments to the PI.
            $proposal->reviewEntries()->create(['round' => max(1, (int) $proposal->review_round), 'source' => $level,
                'author_id' => $by->id, 'decision' => 'returned', 'comments' => $comments ?: null]);
            $proposal->update(['status' => 'under_development', 'ready_for_review_at' => now(), 'sent_to_drcp_at' => null]);

            $this->notifier->tell($this->notifier->coordinators(), 'proposal_returned', $who . ' returned ' . $proposal->reference(),
                sprintf('%s returned "%s"%s. Read the comments and forward them to the PI.', $who, $proposal->title, $comments ? ' with comments' : ''),
                $proposal, 'gmu', 'Read and forward');

            return $approval;
        }

        if ($level === 'drcp') {
            $this->notifier->tell($this->notifier->withRole('dg'), 'proposal_to_clear', 'Proposal to approve: ' . $proposal->reference(),
                sprintf('The DRCP has cleared "%s". Approve it and sign the letter of support, or return it with your comments.', $proposal->title),
                $proposal, 'approval', 'Open and decide');
            $this->notifier->tell(collect([$proposal->leadPi])->concat($this->notifier->coordinators()), 'proposal_status',
                'Cleared by the DRCP: ' . $proposal->reference(),
                sprintf('The DRCP has cleared "%s". It is now with the Director General.', $proposal->title), $proposal);

            return $approval;
        }

        $this->notifier->tell(collect([$proposal->leadPi, $proposal->assignedOfficer])->filter()->concat($this->notifier->coordinators()),
            'proposal_cleared', 'Approved by the Director General: ' . $proposal->reference(),
            sprintf('The Director General has approved "%s" and signed the letter of support. GMU prepares the submission to the donor.', $proposal->title),
            $proposal, 'outcome');

        return $approval;
    }

    /** The three review tracks, open and unclaimed. */
    public function openTracks(Proposal $proposal): void
    {
        foreach (array_values(User::REVIEW_TRACKS) as $type) {
            ProposalReview::firstOrCreate(['proposal_id' => $proposal->id, 'review_type' => $type], ['reviewer_id' => null, 'status' => 'pending']);
        }
    }
}
