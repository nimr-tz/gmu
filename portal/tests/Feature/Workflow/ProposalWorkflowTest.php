<?php

namespace Tests\Feature\Workflow;

use App\Mail\SeedGrantNotice;
use App\Models\CallInterest;
use App\Models\GmuNotification;
use App\Models\Proposal;
use App\Models\ProposalApproval;
use App\Models\ProposalDocument;
use App\Models\ProposalReviewEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Support\BuildsGrantFixtures;
use Tests\TestCase;

/**
 * The donor funding proposal up to the Director General's approval, with the GMU
 * coordinator as the hub (the owner, 14 Dec 2026): she selects the PIs, sends the
 * proposal to the reviewers, reads their comments first and forwards them, and sends
 * it to the DRCP; the DRCP's clearance goes straight to the DG; returns come to her.
 * Earlier audit findings (M4, M7, M9) stay covered: notifications, artefacts, sign-off.
 */
class ProposalWorkflowTest extends TestCase
{
    use RefreshDatabase, BuildsGrantFixtures;

    private User $coordinator;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Storage::fake('local');
        $this->coordinator = $this->user('coordinator');
    }

    /** A proposal the PI has written and sent to GMU, with one version uploaded. */
    private function readyProposal(User $pi, array $attributes = []): Proposal
    {
        $proposal = $this->proposal($pi, null, $attributes + ['status' => 'under_development']);
        $this->actingAs($pi)->post(route('proposals.documents.store', $proposal), [
            'title' => 'Full proposal', 'document_type' => 'full_proposal',
            'file'  => UploadedFile::fake()->create('proposal.pdf', 20, 'application/pdf'),
        ])->assertRedirect();
        $this->actingAs($pi)->post(route('proposals.ready', $proposal))->assertSessionHas('success');

        return $proposal->fresh();
    }

    /** @return array<string, User> one reviewer per track: a scientist and a finance officer (16 Dec 2026) */
    private function reviewers(): array
    {
        return ['technical' => $this->user('research_scientist'), 'budget' => $this->user('finance_officer')];
    }

    /** The coordinator names the reviewers and sends it. */
    private function sendToReviewers(Proposal $proposal, array $reviewers)
    {
        return $this->actingAs($this->coordinator)->post(route('proposals.send-to-reviewers', $proposal),
            ['reviewers' => array_map(fn (User $u) => $u->id, $reviewers)]);
    }

    // ── Selecting the PI ────────────────────────────────────────────────────

    public function test_the_coordinator_selects_pis_up_to_the_calls_number_and_each_gets_a_proposal(): void
    {
        $call = $this->fundingCall($this->coordinator, ['proposals_allowed' => 1]);
        [$a, $b] = [$this->user('pi'), $this->user('pi')];
        foreach ([$a, $b] as $u) {
            CallInterest::create(['funding_call_id' => $call->id, 'user_id' => $u->id, 'motivation' => str_repeat('fits ', 12), 'relevant_experience' => str_repeat('done ', 8), 'status' => 'pending']);
        }

        // The planning officer prepares but does not select.
        $this->actingAs($this->user('planning_officer'))->post(route('calls.select-team', $call), ['selected_user_ids' => [$a->id]])->assertForbidden();

        // Two picks on a one-proposal call are refused.
        $this->actingAs($this->coordinator)->post(route('calls.select-team', $call), ['selected_user_ids' => [$a->id, $b->id]])->assertSessionHas('error');
        $this->assertSame(0, Proposal::count());

        // Two want to lead and there is one place: she must say why she chose.
        $this->actingAs($this->coordinator)->post(route('calls.select-team', $call), ['selected_user_ids' => [$a->id]])->assertSessionHas('error');
        $this->assertSame(0, Proposal::count());

        $this->actingAs($this->coordinator)->post(route('calls.select-team', $call), ['selected_user_ids' => [$a->id], 'gmu_notes' => 'We meet on Monday.', 'pick_reason' => 'Led two vector studies.'])->assertSessionHas('success');
        $this->assertSame('Led two vector studies.', CallInterest::where('user_id', $a->id)->value('pick_reason'));

        $proposal = Proposal::sole();
        $this->assertSame($a->id, $proposal->lead_pi_id);
        $this->assertSame('concept', $proposal->status);
        $this->assertSame(2, $proposal->reviews()->count());
        $this->assertTrue(GmuNotification::where('user_id', $a->id)->where('type', 'selection_result')->exists());
        Mail::assertSent(SeedGrantNotice::class, fn ($m) => $m->hasTo($a->email));

        // The one not ticked is not told anything and stays available.
        $this->assertSame('pending', CallInterest::where('user_id', $b->id)->value('status'));
        $this->assertFalse(GmuNotification::where('user_id', $b->id)->exists());
        Mail::assertNotSent(SeedGrantNotice::class, fn ($m) => $m->hasTo($b->email));
    }

    public function test_gmu_is_told_when_someone_sends_interest(): void
    {
        $call = $this->fundingCall($this->coordinator);
        $staff = $this->user('pi');

        $this->actingAs($staff)->post(route('calls.interest', $call), [
            'capacity' => 'lead', 'motivation' => str_repeat('This call fits my work. ', 4), 'relevant_experience' => str_repeat('Two studies. ', 4),
        ])->assertRedirect();

        $this->assertTrue(GmuNotification::where('user_id', $this->coordinator->id)->where('type', 'call_interest')->exists());
    }

    // ── The team ────────────────────────────────────────────────────────────

    public function test_team_members_can_be_added_and_are_told(): void
    {
        $pi        = $this->user('pi');
        $colleague = $this->user('research_scientist');
        $proposal  = $this->proposal($pi);

        $this->actingAs($pi)->post(route('proposals.team.store', $proposal), [
            'user_id' => $colleague->id,
            'role'    => 'co_investigator',
        ])->assertRedirect();

        $this->assertTrue($proposal->teamMembers()->where('user_id', $colleague->id)->exists());
        $this->assertTrue(GmuNotification::where('user_id', $colleague->id)->where('type', 'team_added')->exists());
        $this->assertTrue(GmuNotification::where('user_id', $this->coordinator->id)->where('type', 'team_changed')->exists());

        // Being on the team means being able to read the proposal.
        $this->actingAs($colleague)->get(route('proposals.show', $proposal))->assertOk();
    }

    public function test_a_call_that_needs_a_junior_member_holds_the_proposal_until_one_is_on_the_team(): void
    {
        $pi = $this->user('pi', ['first_appointment_date' => now()->subYears(12)]);
        $call = $this->fundingCall($this->coordinator, ['junior_max_years' => 5]);
        $proposal = $this->proposal($pi, $call, ['status' => 'under_development']);
        $this->actingAs($pi)->post(route('proposals.documents.store', $proposal), [
            'title' => 'Full proposal', 'document_type' => 'full_proposal',
            'file'  => UploadedFile::fake()->create('proposal.pdf', 20, 'application/pdf'),
        ]);

        $senior = $this->user('pi', ['first_appointment_date' => now()->subYears(9)]);
        $proposal->teamMembers()->create(['user_id' => $senior->id, 'role' => 'co_investigator']);
        $this->actingAs($pi)->post(route('proposals.ready', $proposal))->assertSessionHas('error');
        $this->assertNull($proposal->fresh()->ready_for_review_at);

        $junior = $this->user('pi', ['first_appointment_date' => now()->subYears(2)]);
        $proposal->teamMembers()->create(['user_id' => $junior->id, 'role' => 'collaborator']);
        $this->actingAs($pi)->post(route('proposals.ready', $proposal))->assertSessionHas('success');
        $this->assertNotNull($proposal->fresh()->ready_for_review_at);
    }

    public function test_the_coordinators_team_note_reaches_the_pi_only(): void
    {
        $pi = $this->user('pi');
        $proposal = $this->proposal($pi);

        $this->actingAs($this->user('planning_officer'))->post(route('proposals.team-note', $proposal), ['team_note' => 'x'])->assertForbidden();
        $this->actingAs($this->coordinator)->post(route('proposals.team-note', $proposal), ['team_note' => 'Dr Mrema is on three proposals already.'])->assertRedirect();

        $this->assertSame('Dr Mrema is on three proposals already.', $proposal->fresh()->team_note);
        $this->assertTrue(GmuNotification::where('user_id', $pi->id)->where('type', 'team_note')->exists());
    }

    // ── Versions ────────────────────────────────────────────────────────────

    public function test_documents_are_versioned_with_what_changed_and_reviewed_versions_are_kept(): void
    {
        $pi       = $this->user('pi');
        $proposal = $this->proposal($pi);
        $upload = fn (array $extra = []) => $this->actingAs($pi)->post(route('proposals.documents.store', $proposal), $extra + [
            'title' => 'Concept note', 'document_type' => 'concept_note',
            'file'  => UploadedFile::fake()->create('concept.pdf', 20, 'application/pdf'),
        ]);

        $upload()->assertRedirect();
        $upload()->assertSessionHasErrors('change_note');
        $upload(['change_note' => 'Shortened the background.'])->assertRedirect();

        $this->assertSame([1, 2], ProposalDocument::where('proposal_id', $proposal->id)->orderBy('version')->pluck('version')->all());
        $this->assertSame('Shortened the background.', ProposalDocument::where('version', 2)->value('change_note'));

        // A colleague outside the team cannot pull the file.
        $document = ProposalDocument::first();
        $this->actingAs($this->user('pi'))
            ->get(route('proposals.documents.download', [$proposal, $document]))
            ->assertForbidden();

        // Once sent to review, a version stays for the record.
        $this->actingAs($pi)->post(route('proposals.ready', $proposal));
        $this->sendToReviewers($proposal, $this->reviewers())->assertSessionHas('success');
        $this->assertSame([1, 1], ProposalDocument::pluck('review_round')->all());

        $proposal->update(['status' => 'under_development', 'returned_at' => now()]);
        $this->actingAs($pi)->delete(route('proposals.documents.destroy', [$proposal, $document]))->assertSessionHas('error');
        $this->assertSame(2, ProposalDocument::count());
    }

    // ── The coordinator is the hub ──────────────────────────────────────────

    public function test_the_pi_cannot_edit_once_the_proposal_is_with_gmu_or_set_its_stage(): void
    {
        $pi = $this->user('pi');
        $proposal = $this->proposal($pi);
        $payload = ['funding_call_id' => $proposal->funding_call_id, 'lead_pi_id' => $pi->id, 'title' => 'New', 'initiation_type' => 'gmu_initiated', 'currency' => 'USD'];

        $this->actingAs($pi)->put(route('proposals.update', $proposal), $payload + ['status' => 'approved'])->assertSessionHasErrors('status');
        $this->assertSame('concept', $proposal->fresh()->status);

        $proposal = $this->readyProposal($this->user('pi'));
        $this->actingAs($proposal->leadPi)->put(route('proposals.update', $proposal), $payload + ['lead_pi_id' => $proposal->lead_pi_id])->assertForbidden();
        $this->assertTrue(GmuNotification::where('user_id', $this->coordinator->id)->where('type', 'proposal_ready')->exists());
    }

    public function test_only_the_coordinator_sends_a_ready_proposal_to_the_reviewers_and_each_track_is_asked(): void
    {
        $pi = $this->user('pi');
        $reviewers = $this->reviewers();
        $proposal = $this->readyProposal($pi);

        $this->actingAs($this->user('planning_officer'))->post(route('proposals.send-to-reviewers', $proposal))->assertForbidden();

        // A reviewer for each track is needed, of the right kind, and not on the team.
        $this->actingAs($this->coordinator)->post(route('proposals.send-to-reviewers', $proposal), ['reviewers' => ['technical' => $reviewers['technical']->id]])->assertSessionHas('error');
        $this->actingAs($this->coordinator)->post(route('proposals.send-to-reviewers', $proposal), ['reviewers' => ['technical' => $reviewers['technical']->id, 'budget' => $this->user('research_scientist')->id]])->assertSessionHas('error');
        $this->actingAs($this->coordinator)->post(route('proposals.send-to-reviewers', $proposal), ['reviewers' => ['technical' => $pi->id, 'budget' => $reviewers['budget']->id]])->assertSessionHas('error');
        $this->assertSame('under_development', $proposal->fresh()->status);

        $bystander = $this->user('research_scientist');
        $this->sendToReviewers($proposal, $reviewers)->assertSessionHas('success');

        $proposal->refresh();
        $this->assertSame('internal_review', $proposal->status);
        $this->assertSame(1, $proposal->review_round);
        foreach ($reviewers as $reviewer) {
            $this->assertTrue(GmuNotification::where('user_id', $reviewer->id)->where('type', 'review_assigned')->exists(), 'expected a review request for ' . $reviewer->role->name);
            Mail::assertSent(SeedGrantNotice::class, fn ($m) => $m->hasTo($reviewer->email));
        }
        // Only those named are asked, each with a due date.
        $this->assertFalse(GmuNotification::where('user_id', $bystander->id)->where('type', 'review_assigned')->exists());
        $this->assertFalse(GmuNotification::where('user_id', $pi->id)->where('type', 'review_assigned')->exists());
        $this->assertSame(2, $proposal->reviews()->whereNotNull('due_on')->whereNotNull('reviewer_id')->count());
    }

    public function test_review_comments_reach_the_coordinator_first_and_the_pi_only_when_forwarded(): void
    {
        $pi = $this->user('pi');
        $reviewers = $this->reviewers();
        $proposal = $this->readyProposal($pi);
        $this->sendToReviewers($proposal, $reviewers);

        $this->actingAs($reviewers['budget'])->post(route('proposal-reviews.store', $proposal), [
            'decision' => 'needs_revision', 'comments' => 'Personnel costs exceed the donor ceiling of 30 percent.',
        ])->assertRedirect();

        // Still in review; the coordinator has it, the PI does not.
        $this->assertSame('internal_review', $proposal->fresh()->status);
        $this->assertTrue(GmuNotification::where('user_id', $this->coordinator->id)->where('type', 'review_in')->exists());
        $this->assertFalse(GmuNotification::where('user_id', $pi->id)->where('type', 'comments_forwarded')->exists());
        $this->actingAs($pi)->get(route('proposals.show', $proposal))->assertOk()->assertDontSee('Personnel costs exceed');

        // Only the coordinator forwards; the planning officer may draft her note.
        $entry = ProposalReviewEntry::sole();
        $this->actingAs($this->user('planning_officer'))->post(route('proposals.forward', $proposal), ['entries' => [$entry->id]])->assertForbidden();
        $this->actingAs($this->user('planning_officer'))->post(route('proposals.forward-draft', $proposal), ['note' => 'Please revise the budget by Friday.'])->assertRedirect();
        $this->assertSame('Please revise the budget by Friday.', $proposal->fresh()->forward_draft);

        $this->actingAs($this->coordinator)->post(route('proposals.forward', $proposal), [
            'entries' => [$entry->id], 'note' => 'Please revise the budget by Friday.',
        ])->assertSessionHas('success');

        $proposal->refresh();
        $this->assertSame('under_development', $proposal->status);
        $this->assertNotNull($proposal->returned_at);
        $this->assertNull($proposal->forward_draft);
        $this->assertNotNull($entry->fresh()->proposal_forward_id);
        $this->assertTrue(GmuNotification::where('user_id', $pi->id)->where('type', 'comments_forwarded')->exists());
        $this->actingAs($pi)->get(route('proposals.show', $proposal))->assertSee('Personnel costs exceed')->assertSee('Please revise the budget by Friday.');
    }

    public function test_each_rounds_reviews_are_kept_and_a_new_round_asks_only_the_tracks_not_yet_supporting(): void
    {
        $pi = $this->user('pi');
        $reviewers = $this->reviewers();
        $proposal = $this->readyProposal($pi);
        $this->sendToReviewers($proposal, $reviewers);

        $this->actingAs($reviewers['technical'])->post(route('proposal-reviews.store', $proposal), ['decision' => 'approved', 'comments' => 'Sound design and a feasible sample size.']);
        $this->actingAs($reviewers['budget'])->post(route('proposal-reviews.store', $proposal), ['decision' => 'needs_revision', 'comments' => 'Personnel costs exceed the donor ceiling.']);
        $this->actingAs($this->coordinator)->post(route('proposals.forward', $proposal), ['entries' => ProposalReviewEntry::pluck('id')->all()]);

        // The PI uploads v2 with what changed and sends it back.
        $this->actingAs($pi)->post(route('proposals.documents.store', $proposal), [
            'title' => 'Full proposal', 'document_type' => 'full_proposal', 'change_note' => 'Personnel cut to 28 percent.',
            'file'  => UploadedFile::fake()->create('proposal-v2.pdf', 20, 'application/pdf'),
        ]);
        $this->actingAs($pi)->post(route('proposals.ready', $proposal))->assertSessionHas('success');

        GmuNotification::query()->delete();
        $this->sendToReviewers($proposal, $reviewers);

        $this->assertSame(2, $proposal->fresh()->review_round);
        $this->assertSame(2, ProposalDocument::where('version', 2)->value('review_round'));
        $this->assertFalse(GmuNotification::where('user_id', $reviewers['technical']->id)->where('type', 'review_assigned')->exists());
        $this->assertTrue(GmuNotification::where('user_id', $reviewers['budget']->id)->where('type', 'review_assigned')->exists());

        $this->actingAs($reviewers['budget'])->post(route('proposal-reviews.store', $proposal), ['decision' => 'approved', 'comments' => 'Personnel now within the ceiling.']);

        // Round 1's budget review is still there beside round 2's.
        $this->assertSame(['needs_revision', 'approved'], ProposalReviewEntry::where('source', 'budget')->orderBy('id')->pluck('decision')->all());
        $this->assertSame([1, 2], ProposalReviewEntry::where('source', 'budget')->orderBy('id')->pluck('round')->all());
    }

    public function test_institutional_approval_runs_coordinator_then_drcp_then_dg(): void
    {
        $pi       = $this->user('pi');
        $drcp     = $this->user('drcp');
        $dg       = $this->user('dg');
        $reviewers = $this->reviewers();
        $proposal = $this->readyProposal($pi);
        $this->sendToReviewers($proposal, $reviewers);
        foreach ($reviewers as $reviewer) {
            $this->actingAs($reviewer)->post(route('proposal-reviews.store', $proposal), ['decision' => 'approved', 'comments' => 'No concerns from this track at all.']);
        }

        // The DRCP can't act before the coordinator sends it.
        $this->actingAs($drcp)->post(route('proposals.approval', $proposal), ['level' => 'drcp', 'status' => 'approved'])->assertForbidden();

        $this->actingAs($this->coordinator)->post(route('proposals.send-to-drcp', $proposal))->assertSessionHas('success');
        $this->assertSame('approved', $proposal->fresh()->status);
        $this->assertTrue(GmuNotification::where('user_id', $drcp->id)->where('type', 'proposal_to_clear')->exists());

        // The DG cannot sign before the DRCP, and a PI cannot sign at all; nor the coordinator.
        $this->actingAs($dg)->post(route('proposals.approval', $proposal), ['level' => 'dg', 'status' => 'approved'])->assertSessionHas('error');
        $this->assertFalse($proposal->fresh()->hasApprovalAt('dg'));
        $this->actingAs($pi)->post(route('proposals.approval', $proposal), ['level' => 'drcp', 'status' => 'approved'])->assertForbidden();
        $this->actingAs($this->coordinator)->post(route('proposals.approval', $proposal), ['level' => 'drcp', 'status' => 'approved'])->assertForbidden();

        $this->actingAs($drcp)->post(route('proposals.approval', $proposal), [
            'level' => 'drcp', 'status' => 'approved', 'comments' => 'Aligned with institutional priorities.',
        ])->assertSessionHas('success');
        // Straight to the DG.
        $this->assertTrue(GmuNotification::where('user_id', $dg->id)->where('type', 'proposal_to_clear')->exists());

        $this->actingAs($dg)->post(route('proposals.approval', $proposal), ['level' => 'dg', 'status' => 'approved'])->assertSessionHas('success');

        $proposal->refresh()->load('approvals');
        $this->assertTrue($proposal->isClearedForSubmission());
        $this->assertSame('approved', $proposal->status);
        $this->assertTrue(ProposalApproval::where('level', 'dg')->value('letter_of_support_issued'));
        foreach ([$pi, $this->coordinator] as $person) {
            $this->assertTrue(GmuNotification::where('user_id', $person->id)->where('type', 'proposal_cleared')->exists());
        }
    }

    public function test_the_coordinator_takes_it_back_from_the_drcp_and_forwards_their_concerns(): void
    {
        $pi       = $this->user('pi');
        $drcp     = $this->user('drcp');
        $proposal = $this->proposal($pi, null, ['status' => 'approved', 'review_round' => 1, 'sent_to_drcp_at' => now()]);
        foreach (['technical', 'budget'] as $track) {
            $proposal->reviews()->create(['review_type' => $track, 'status' => 'approved', 'reviewer_id' => $this->coordinator->id, 'reviewed_at' => now()]);
        }

        // The DRCP has one button: a return is no longer theirs to make (the owner, 16 Dec 2026).
        $this->actingAs($drcp)->post(route('proposals.approval', $proposal), ['level' => 'drcp', 'status' => 'returned', 'comments' => 'Too costly.'])->assertSessionHas('success');
        $this->assertTrue($proposal->fresh()->load('approvals')->hasApprovalAt('drcp'));

        // Concerns reach the coordinator directly; she takes it back from the DG, in their words.
        $this->actingAs($this->user('planning_officer'))->post(route('proposals.take-back', $proposal), ['concerns' => 'x'])->assertForbidden();
        $this->actingAs($this->coordinator)->post(route('proposals.take-back', $proposal), [])->assertSessionHasErrors('concerns');
        $this->actingAs($this->coordinator)->post(route('proposals.take-back', $proposal), ['concerns' => 'Budget exceeds the ceiling in the call.'])->assertRedirect();

        $proposal->refresh();
        $this->assertSame('under_development', $proposal->status);
        $this->assertTrue($proposal->isWithGmu());
        $this->assertSame('dg', ProposalReviewEntry::sole()->source);
        $this->assertFalse(GmuNotification::where('user_id', $pi->id)->where('type', 'comments_forwarded')->exists());

        $this->actingAs($this->coordinator)->post(route('proposals.forward', $proposal), [
            'entries' => ProposalReviewEntry::pluck('id')->all(), 'note' => 'Please bring the budget under the ceiling.',
        ])->assertSessionHas('success');

        $proposal->refresh();
        $this->assertTrue($proposal->isWithTeam());
        $this->assertTrue(GmuNotification::where('user_id', $pi->id)->where('type', 'comments_forwarded')->exists());
    }

    public function test_every_donor_notification_also_goes_by_email_with_a_button_to_the_page(): void
    {
        $pi = $this->user('pi');
        $this->readyProposal($pi);

        Mail::assertSent(SeedGrantNotice::class, fn ($m) => $m->hasTo($this->coordinator->email)
            && str_contains($m->actionUrl, '/proposals/') && $m->button === 'Open the proposal');

        $notification = GmuNotification::where('user_id', $this->coordinator->id)->where('type', 'proposal_ready')->sole();
        $this->assertStringContainsString('/proposals/', $notification->actionUrl());
    }
}
