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
 * selects the PIs, sends a proposal to its two named reviewers, reads their comments first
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

        // A Co-PI on another proposal of this call can't also lead one (the owner, 16 Dec 2026).
        foreach ($interests as $interest) {
            if ($this->leadsOnCall($call, $interest->user_id)) {
                throw new RuntimeException($interest->user->name . ' is already Co-PI on another proposal for this call, so can\'t also lead one.');
            }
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

    /**
     * Whether someone already leads a proposal on this call, as its PI or a Co-PI. When a
     * call allows several NIMR proposals, one person may be on more than one team, but PI
     * or Co-PI on only one of them (the owner, 16 Dec 2026).
     */
    public function leadsOnCall(FundingCall $call, int $userId, ?Proposal $except = null): bool
    {
        return Proposal::where('funding_call_id', $call->id)
            ->whereNotIn('status', ['withdrawn'])
            ->when($except, fn ($q) => $q->where('id', '!=', $except->id))
            ->where(fn ($q) => $q->where('lead_pi_id', $userId)
                ->orWhereHas('teamMembers', fn ($m) => $m->where('user_id', $userId)->where('role', 'co_pi')))
            ->exists();
    }

    /** Add a staff member to the team: they are told, and may step off. */
    public function addMember(Proposal $proposal, User $member, string $role, User $by): ProposalTeamMember
    {
        if ($role === 'co_pi' && $proposal->fundingCall && $this->leadsOnCall($proposal->fundingCall, $member->id, $proposal)) {
            throw new RuntimeException($member->name . ' already leads another proposal for this call, as PI or Co-PI. They can join this team in another role.');
        }

        $row = $proposal->teamMembers()->create(['user_id' => $member->id, 'role' => $role]);
        $roleName = strtolower(ProposalTeamMember::ROLES[$role] ?? $role);
        $roleName = $role === 'co_pi' ? 'Co-PI' : $roleName;

        $this->notifier->tell($member, 'team_added', 'Added to a proposal team',
            sprintf('%s has added you to "%s" as %s. If you can\'t take part, you can step off the team from the proposal page.', $by->name, $proposal->title, $roleName), $proposal);
        $this->notifier->tell($this->notifier->coordinators(), 'team_changed', 'Team change on ' . $proposal->reference(),
            sprintf('%s added %s to the team on "%s" as %s.', $by->name, $member->name, $proposal->title, $roleName), $proposal);

        return $row;
    }

    /**
     * List someone outside NIMR on the team (the owner, 16 Dec 2026): name, institution,
     * country and email, no sign-in for now. The PI uploads their papers.
     *
     * @param  array{outside_name: string, outside_institution: string, outside_country: string, outside_email: ?string, role: string}  $details
     */
    public function addOutside(Proposal $proposal, array $details, User $by): ProposalTeamMember
    {
        $row = $proposal->teamMembers()->create($details + ['user_id' => null]);

        $this->notifier->tell($this->notifier->coordinators(), 'team_changed', 'Team change on ' . $proposal->reference(),
            sprintf('%s listed %s (%s, %s) on the team on "%s", from outside NIMR.', $by->name, $row->outside_name, $row->outside_institution, $row->outside_country, $proposal->title), $proposal);

        return $row;
    }

    public function removeMember(Proposal $proposal, ProposalTeamMember $row, User $by): void
    {
        $name = $row->name();
        $row->delete();

        $this->notifier->tell($this->notifier->coordinators(), 'team_changed', 'Team change on ' . $proposal->reference(),
            sprintf('%s removed %s from the team on "%s".', $by->name, $name, $proposal->title), $proposal);
    }

    /** A member steps off the team themselves: the PI and the coordinator are told. */
    public function stepOff(Proposal $proposal, ProposalTeamMember $row, ?string $reason): void
    {
        $name = $row->name();
        $row->delete();

        $this->notifier->tell(collect([$proposal->leadPi])->concat($this->notifier->coordinators()), 'team_changed', $name . ' stepped off ' . $proposal->reference(),
            sprintf('%s has stepped off the team on "%s".%s', $name, $proposal->title, $reason ? ' Their reason: ' . $reason : ''), $proposal, 'update', 'Open the team');
    }

    /** A new version: the rest of the team is told in the portal only, not by email (the owner, 16 Dec 2026). */
    public function versionUploaded(Proposal $proposal, \App\Models\ProposalDocument $document, User $by): void
    {
        $team = $proposal->teamMembers()->with('user')->get()->pluck('user')->filter()->push($proposal->leadPi)
            ->filter(fn ($u) => $u && $u->id !== $by->id && $u->is_active)->unique('id');

        $this->notifier->send($team, 'proposal_version', 'New version on ' . $proposal->reference(),
            sprintf('%s uploaded %s, version %d, on "%s".', $by->name, $document->title, $document->version, $proposal->title), $proposal);
    }

    /**
     * Tell the PI and the coordinator, once, when a first draft is past the call's date for
     * it and the team still has it. The date is a target, not a block. Returns whether it went.
     */
    public function tellIfDraftLate(Proposal $proposal): bool
    {
        if ($proposal->draft_late_told_at !== null || ! $proposal->draftIsLate()) {
            return false;
        }

        $proposal->forceFill(['draft_late_told_at' => now()])->saveQuietly();
        $due = $proposal->fundingCall->draft_due->format('j M Y');

        $this->notifier->tell(collect([$proposal->leadPi])->concat($this->notifier->coordinators()), 'proposal_late', 'Draft late: ' . $proposal->reference(),
            sprintf('The draft of "%s" was due with GMU on %s. The donor\'s deadline is %s, so the reviews and approvals now have less time. Send it to GMU as soon as you can, or tell the coordinator what is holding it.',
                $proposal->title, $due, $proposal->fundingCall->deadline?->format('j M Y') ?? 'not set'),
            $proposal, 'update', 'Open the proposal');

        return true;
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
        // The call's document checklist must be met (the owner, 16 Dec 2026).
        if ($missing = $proposal->missingForGmu()) {
            $list = count($missing) > 1 ? implode(', ', array_slice($missing, 0, -1)) . ' and ' . end($missing) : $missing[0];
            throw new RuntimeException('Upload ' . strtolower($list) . ' before you send it to GMU.');
        }
        if (! $proposal->juniorRule()['met']) {
            throw new RuntimeException(sprintf('This call needs a junior member on the team (fewer than %d years at NIMR). Add one before you send it to GMU.', $proposal->fundingCall->junior_max_years));
        }

        $proposal->update(['ready_for_review_at' => now(), 'returned_at' => null,
            'status' => $proposal->status === 'concept' ? 'under_development' : $proposal->status]);

        $this->notifier->tell($this->notifier->coordinators(), 'proposal_ready', 'Ready for review: ' . $proposal->reference(),
            sprintf('%s has sent "%s" to GMU. Read it, then send it to the reviewers%s.', $by->name, $proposal->title,
                $proposal->isReviewComplete() ? ' or, as both reviews already support it, to the DRCP' : ''),
            $proposal, 'gmu');
    }

    /**
     * The coordinator sends the proposal to the reviewers: a new round. She names a reviewer
     * for every track that doesn't yet support it (the owner, 16 Dec 2026): a scientist for
     * the technical review, a finance officer for the budget, never someone on the team.
     * Every version uploaded so far is stamped with the round and can no longer be deleted.
     *
     * @param  array<string, int>  $named  track => user id
     */
    public function sendToReviewers(Proposal $proposal, User $by, array $named = []): void
    {
        if (! $proposal->isWithGmu() || $proposal->unforwardedEntries()->exists()) {
            throw new RuntimeException('This proposal is not waiting on GMU to send it to review.');
        }

        $this->openTracks($proposal);
        $open = $proposal->reviews()->whereIn('review_type', array_keys(Proposal::TRACKS))->where('status', '!=', 'approved')->get();
        $people = [];
        foreach ($open as $review) {
            $people[$review->review_type] = $this->checkReviewer($proposal, $review->review_type, $named[$review->review_type] ?? null);
        }

        $round = (int) $proposal->review_round + 1;
        $due = $this->reviewDueDate($proposal);

        DB::transaction(function () use ($proposal, $round, $open, $people, $due) {
            $proposal->update(['status' => 'internal_review', 'review_round' => $round, 'ready_for_review_at' => null, 'returned_at' => null]);
            $proposal->documents()->whereNull('review_round')->update(['review_round' => $round]);
            foreach ($open as $review) {
                $review->update(['reviewer_id' => $people[$review->review_type]->id, 'status' => 'pending', 'comments' => null, 'score' => null,
                    'reviewed_at' => null, 'due_on' => $due, 'assigned_at' => now(), 'declined_reason' => null, 'late_told_at' => null]);
            }
        });

        foreach ($open as $review) {
            $this->notifier->reviewRequested($proposal, $people[$review->review_type], $review->fresh());
        }

        $this->notifier->tell($proposal->leadPi, 'proposal_status', 'Your proposal is in internal review',
            sprintf('GMU has sent "%s" to the reviewers (round %d). Their comments come to you through the GMU coordinator.', $proposal->title, $round),
            $proposal);
    }

    /** The coordinator names a reviewer for a track during the review, for example after someone said they can't. */
    public function assignReviewer(Proposal $proposal, string $track, ?int $userId, User $by): ProposalReview
    {
        if ($proposal->status !== 'internal_review') {
            throw new RuntimeException('Reviewers are named while the proposal is in internal review.');
        }
        $review = $proposal->reviews()->where('review_type', $track)->firstOrFail();
        if ($review->status === 'approved') {
            throw new RuntimeException('That review already supports the proposal.');
        }
        $person = $this->checkReviewer($proposal, $track, $userId);

        $review->update(['reviewer_id' => $person->id, 'status' => 'pending', 'assigned_at' => now(), 'late_told_at' => null,
            'due_on' => $review->due_on && ! $review->due_on->isPast() ? $review->due_on : $this->reviewDueDate($proposal)]);
        $this->notifier->reviewRequested($proposal, $person, $review->fresh());

        return $review;
    }

    /** A reviewer can't review it: the track waits for the coordinator to name someone else. */
    public function declineReview(Proposal $proposal, User $reviewer, string $reason): void
    {
        $review = $proposal->trackFor($reviewer);
        if (! $review || ! $review->isOpen() || $proposal->status !== 'internal_review') {
            throw new RuntimeException('You have no open review on this proposal.');
        }

        $review->update(['reviewer_id' => null, 'declined_reason' => $reviewer->name . ': ' . $reason, 'late_told_at' => null]);

        $this->notifier->tell($this->notifier->coordinators(), 'review_declined', $reviewer->name . ' can\'t review ' . $proposal->reference(),
            sprintf('%s can\'t do the %s of "%s". Their reason: %s Name another reviewer.', $reviewer->name, strtolower($review->trackName()), $proposal->title, $reason),
            $proposal, 'gmu', 'Name another reviewer');
    }

    /** Tell the coordinator and the reviewer, once, when a review is past its due day. */
    public function tellIfReviewLate(ProposalReview $review): bool
    {
        if ($review->late_told_at !== null || ! $review->isLate() || $review->proposal?->status !== 'internal_review') {
            return false;
        }

        $review->forceFill(['late_told_at' => now()])->saveQuietly();
        $proposal = $review->proposal;

        $this->notifier->tell(collect([$review->reviewer])->concat($this->notifier->coordinators()), 'review_late', 'Review late: ' . $proposal->reference(),
            sprintf('The %s of "%s" by %s was due on %s. File it as soon as you can, or say you can\'t review it so GMU can name someone else.',
                strtolower($review->trackName()), $proposal->title, $review->reviewer?->name ?? 'the reviewer', $review->due_on->format('j M Y')),
            $proposal, 'review', 'Open the review');

        return true;
    }

    /**
     * The reviewers' due date (the owner, 16 Dec 2026): the first 60% of the time left to the
     * call's date for reviews and revision, the rest kept for the revision; at least three
     * working days. Without a call date, five working days.
     */
    public function reviewDueDate(Proposal $proposal): string
    {
        $target = $proposal->fundingCall?->review_due;
        $least = now()->startOfDay()->addWeekdays(3);
        if (! $target || ! $target->isFuture()) {
            return now()->startOfDay()->addWeekdays(5)->toDateString();
        }

        $days = (int) now()->startOfDay()->diffInDays($target->copy()->startOfDay());

        return now()->startOfDay()->addDays((int) ceil($days * 0.6))->max($least)->toDateString();
    }

    /** Who may be named to a track: active, of the track's roles, not on the team. */
    public function reviewerCandidates(Proposal $proposal, string $track)
    {
        $team = $proposal->teamMembers()->pluck('user_id')->push($proposal->lead_pi_id)->filter()->all();

        return User::whereHas('role', fn ($q) => $q->whereIn('name', User::TRACK_ROLES[$track] ?? []))
            ->where('is_active', true)->whereNotIn('id', $team)->orderBy('name')->get();
    }

    private function checkReviewer(Proposal $proposal, string $track, ?int $userId): User
    {
        $label = strtolower(Proposal::TRACKS[$track] ?? $track);
        if (! $userId) {
            throw new RuntimeException('Name a reviewer for the ' . $label . '.');
        }
        $person = $this->reviewerCandidates($proposal, $track)->firstWhere('id', $userId);
        if (! $person) {
            throw new RuntimeException('That person can\'t do the ' . $label . ': ' . ($track === 'budget' ? 'it needs a finance officer' : 'it needs a scientist') . ' who is not on the team.');
        }

        return $person;
    }

    /**
     * The named reviewer files their review: Supports, Needs changes or Doesn't support.
     * It is kept against the round and goes to the coordinator, not the PI. They can change
     * it until the coordinator forwards it.
     */
    public function recordReview(Proposal $proposal, User $reviewer, string $decision, ?string $comments): void
    {
        $review = $proposal->trackFor($reviewer);
        if ($proposal->status !== 'internal_review' || ! $review) {
            throw new RuntimeException('This proposal is not waiting on your review.');
        }
        $round = max(1, (int) $proposal->review_round);
        if ($proposal->reviewEntries()->where(['round' => $round, 'source' => $review->review_type])->whereNotNull('proposal_forward_id')->exists()) {
            throw new RuntimeException('The GMU coordinator has already forwarded your review, so it can no longer be changed.');
        }

        $review->update(['status' => $decision, 'comments' => $comments, 'score' => null, 'reviewed_at' => now()]);

        // A second filing in the same round replaces the first, until the coordinator forwards it.
        $proposal->reviewEntries()->where(['round' => $round, 'source' => $review->review_type])->whereNull('proposal_forward_id')->delete();
        $proposal->reviewEntries()->create([
            'round' => $round, 'source' => $review->review_type, 'author_id' => $reviewer->id,
            'decision' => $decision, 'comments' => $comments,
        ]);

        [$said] = ProposalReviewEntry::DECISIONS[$decision];
        $complete = $proposal->fresh()->isReviewComplete();
        $this->notifier->tell($this->notifier->coordinators(), 'review_in', $review->trackName() . ' in: ' . $proposal->reference(),
            sprintf('%s filed the %s of "%s": %s.%s', $reviewer->name, strtolower($review->trackName()), $proposal->title, strtolower($said),
                $complete ? ' Both reviews now support it: you can send it to the DRCP.' : ' Read the comments and forward them to the PI when you choose.'),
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

    /** Both reviews support it: the coordinator sends it to the DRCP. */
    public function sendToDrcp(Proposal $proposal, User $by): void
    {
        if (! $proposal->isReviewComplete() || ! ($proposal->status === 'internal_review' || $proposal->isWithGmu())) {
            throw new RuntimeException('Only a proposal that both reviews support, and that is with GMU, can go to the DRCP.');
        }

        DB::transaction(function () use ($proposal) {
            // A new pass through the DRCP and the DG; earlier decisions stay in the history.
            $proposal->approvals()->delete();
            $proposal->documents()->whereNull('review_round')->update(['review_round' => max(1, (int) $proposal->review_round)]);
            $proposal->update(['status' => 'approved', 'sent_to_drcp_at' => now(), 'ready_for_review_at' => null, 'returned_at' => null]);
        });

        $this->notifier->tell($this->notifier->withRole('drcp'), 'proposal_to_clear', 'Proposal to approve: ' . $proposal->reference(),
            trim(sprintf('The GMU coordinator has sent "%s", %s\'s proposal to %s, for your approval. Both internal reviews support it. Open it to see the call, the team and the final documents, then approve it for the Director General. %s',
                $proposal->title, $proposal->leadPi?->name ?? 'the PI', $proposal->fundingCall?->donor?->name ?? 'the donor', $this->othersInCall($proposal))),
            $proposal, 'approval', 'Open and approve');
        $this->notifier->tell($proposal->leadPi, 'proposal_status', 'Your proposal is with the DRCP',
            sprintf('Both internal reviews support "%s". GMU has sent it to the DRCP for approval.', $proposal->title), $proposal);
    }

    // ── The DRCP and the Director General ───────────────────────────────────

    /**
     * The DRCP or the Director General approves (the owner, 16 Dec 2026): one button each.
     * The DRCP's approval goes straight to the DG; the DG's signs NIMR's letter of support
     * and freezes the versions. Concerns go to the coordinator directly, who can take it back.
     */
    public function decide(Proposal $proposal, string $level, User $by): ProposalApproval
    {
        if ($proposal->status !== 'approved' || $proposal->awaitingApprovalAt() !== $level) {
            throw new RuntimeException($level === 'dg' && ! $proposal->hasApprovalAt('drcp')
                ? 'The DRCP has not approved this proposal yet.'
                : 'This proposal is not waiting on your approval.');
        }

        $approval = ProposalApproval::updateOrCreate(
            ['proposal_id' => $proposal->id, 'level' => $level],
            ['status' => 'approved', 'decided_by' => $by->id, 'decided_at' => now(), 'comments' => null,
                'letter_of_support_issued' => $level === 'dg']
        );
        $proposal->load('approvals');

        if ($level === 'drcp') {
            $this->notifier->tell($this->notifier->withRole('dg'), 'proposal_to_clear', 'Proposal to approve: ' . $proposal->reference(),
                trim(sprintf('The DRCP has approved "%s", %s\'s proposal to %s. Approving it signs NIMR\'s letter of support. %s',
                    $proposal->title, $proposal->leadPi?->name ?? 'the PI', $proposal->fundingCall?->donor?->name ?? 'the donor', $this->othersInCall($proposal))),
                $proposal, 'approval', 'Open and approve');
            $this->notifier->tell(collect([$proposal->leadPi])->concat($this->notifier->coordinators()), 'proposal_status',
                'Approved by the DRCP: ' . $proposal->reference(),
                sprintf('The DRCP has approved "%s". It is now with the Director General.', $proposal->title), $proposal);

            return $approval;
        }

        $this->notifier->tell($this->notifier->withRole('planning_officer'), 'letter_to_upload', 'Upload the letter of support: ' . $proposal->reference(),
            sprintf('The Director General has approved "%s". Upload the signed letter of support, then send everything to %s so they can apply.', $proposal->title, $proposal->leadPi?->name ?? 'the PI'),
            $proposal, 'gmu', 'Upload and send');
        $this->notifier->tell(collect([$proposal->leadPi])->concat($this->notifier->coordinators()), 'proposal_cleared',
            'Approved by the Director General: ' . $proposal->reference(),
            sprintf('The Director General has approved "%s". The versions are now final. GMU sends you the signed letter of support and the pack to apply with.', $proposal->title),
            $proposal, 'outcome');

        return $approval;
    }

    /**
     * The coordinator takes a proposal back from the DRCP or the DG, with their concerns in
     * their words. It comes back to her, to forward to the PI like a review.
     */
    public function takeBack(Proposal $proposal, string $concerns, User $by): void
    {
        $level = $proposal->status === 'approved' ? $proposal->awaitingApprovalAt() : null;
        if (! $level) {
            throw new RuntimeException('Only a proposal waiting on the DRCP or the Director General can be taken back.');
        }

        DB::transaction(function () use ($proposal, $level, $concerns, $by) {
            $proposal->reviewEntries()->create(['round' => max(1, (int) $proposal->review_round), 'source' => $level,
                'author_id' => $by->id, 'decision' => 'returned', 'comments' => $concerns]);
            $proposal->update(['status' => 'under_development', 'ready_for_review_at' => now(), 'sent_to_drcp_at' => null]);
        });

        $who = $level === 'dg' ? 'Director General' : 'DRCP';
        $this->notifier->send($this->notifier->withRole($level), 'proposal_returned', 'Taken back: ' . $proposal->reference(),
            sprintf('The GMU coordinator has taken back "%s" to pass your concerns to the team. It comes back to you when it is ready.', $proposal->title),
            $proposal);
        $this->notifier->tell($this->notifier->coordinators()->reject(fn ($c) => $c->id === $by->id), 'proposal_returned', 'Taken back from the ' . $who . ': ' . $proposal->reference(),
            sprintf('%s took "%s" back from the %s. Forward the concerns to the PI.', $by->name, $proposal->title, $who), $proposal, 'gmu');
    }

    /**
     * The planning officer sends the PI everything to apply with (the owner, 16 Dec 2026):
     * the DG has approved, and the signed letter of support is uploaded. Pre-award ends
     * here; the PI applies to the donor outside the portal.
     */
    public function sendToPi(Proposal $proposal, User $by): void
    {
        if (! $proposal->isFrozen()) {
            throw new RuntimeException('Only a proposal the Director General has approved can go to the PI.');
        }
        if ($proposal->sent_to_pi_at) {
            throw new RuntimeException('It was already sent to the PI on ' . $proposal->sent_to_pi_at->format('j M Y') . '.');
        }
        if (! $proposal->documents()->where('document_type', 'letter_of_support')->exists()) {
            throw new RuntimeException('Upload the signed letter of support first.');
        }

        $proposal->update(['sent_to_pi_at' => now(), 'sent_to_pi_by' => $by->id]);
        $call = $proposal->fundingCall;

        $this->notifier->tell($proposal->leadPi, 'proposal_sent_to_pi', 'Approved: everything is ready to apply',
            trim(sprintf('The Director General has approved "%s" and NIMR has signed the letter of support. Download the pack (the final version of each document and the letter) from the proposal page and apply to %s%s, on the donor\'s own site or by email. Good luck.',
                $proposal->title, $call?->donor?->name ?? 'the donor', $call?->deadline ? ' by ' . $call->deadline->format('j M Y') : '')),
            $proposal, 'outcome', 'Download the pack');

        $team = $proposal->teamMembers()->whereNotNull('user_id')->with('user')->get()->pluck('user')->filter();
        $this->notifier->send($team, 'proposal_sent_to_pi', 'Ready to apply: ' . $proposal->reference(),
            sprintf('GMU has sent %s the approved pack for "%s", with NIMR\'s letter of support. They apply to the donor.', $proposal->leadPi?->name ?? 'the PI', $proposal->title),
            $proposal);
        $this->notifier->tell($this->notifier->coordinators()->reject(fn ($c) => $c->id === $by->id), 'proposal_sent_to_pi', 'Sent to the PI: ' . $proposal->reference(),
            sprintf('%s sent %s the approved pack for "%s". Pre-award ends here; the PI applies to the donor.', $by->name, $proposal->leadPi?->name ?? 'the PI', $proposal->title),
            $proposal, 'gmu');
    }

    /** Where the call's other proposals are, for the DRCP and the DG: "2 more in this call: …". */
    public function othersInCall(Proposal $proposal): string
    {
        $others = Proposal::with('leadPi', 'approvals')->where('funding_call_id', $proposal->funding_call_id)->where('id', '!=', $proposal->id)
            ->whereNotIn('status', ['withdrawn', 'declined'])->get();
        if ($others->isEmpty()) {
            return '';
        }

        return sprintf('%d more %s in this call: %s.', $others->count(), $others->count() === 1 ? 'proposal' : 'proposals',
            $others->map(fn ($p) => ($p->leadPi?->name ?? 'a PI') . '\'s team, ' . strtolower(\App\Support\DonorLook::whereItIs($p)))->implode('; '));
    }

    /** The review tracks, open and not yet named. */
    public function openTracks(Proposal $proposal): void
    {
        foreach (array_keys(Proposal::TRACKS) as $type) {
            ProposalReview::firstOrCreate(['proposal_id' => $proposal->id, 'review_type' => $type], ['reviewer_id' => null, 'status' => 'pending']);
        }
    }
}
