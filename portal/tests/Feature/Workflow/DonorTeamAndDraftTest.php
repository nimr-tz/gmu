<?php

namespace Tests\Feature\Workflow;

use App\Mail\SeedGrantNotice;
use App\Models\CallInterest;
use App\Models\GmuNotification;
use App\Models\ProposalDocument;
use App\Models\ProposalTeamMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Support\BuildsGrantFixtures;
use Tests\TestCase;

/**
 * The team and the draft of a donor proposal (the owner, 16 Dec 2026): any staff member
 * joins, finance included; a Co-PI role, with nobody PI or Co-PI on two proposals for one
 * call; people outside NIMR listed by name; a member can step off; anyone on the team
 * uploads; the call's document checklist must be met before the PI sends it to GMU; a late
 * first draft turns red and the PI and the coordinator are told once.
 */
class DonorTeamAndDraftTest extends TestCase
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

    private function upload(User $by, $proposal, string $type, array $extra = [])
    {
        return $this->actingAs($by)->post(route('proposals.documents.store', $proposal), $extra + [
            'title' => ucfirst(str_replace('_', ' ', $type)), 'document_type' => $type,
            'file'  => UploadedFile::fake()->create($type . '.pdf', 20, 'application/pdf'),
        ]);
    }

    private function told(User $user, string $type): int
    {
        return GmuNotification::where('user_id', $user->id)->where('type', $type)->count();
    }

    public function test_any_staff_can_join_including_finance_and_is_told(): void
    {
        $pi = $this->user('pi');
        $finance = $this->user('finance_officer');
        $proposal = $this->proposal($pi);

        $this->actingAs($pi)->post(route('proposals.team.store', $proposal), ['user_id' => $finance->id, 'role' => 'finance'])->assertSessionHas('success');

        $this->assertSame('finance', ProposalTeamMember::sole()->role);
        $this->assertSame(1, $this->told($finance, 'team_added'));
        Mail::assertSent(SeedGrantNotice::class, fn ($m) => $m->hasTo($finance->email));
        $this->actingAs($pi)->get(route('proposals.show', $proposal))->assertSee('Finance');
    }

    public function test_nobody_is_pi_or_co_pi_on_two_proposals_for_one_call(): void
    {
        $call = $this->fundingCall($this->coordinator, ['proposals_allowed' => 2]);
        [$piA, $piB, $colleague] = [$this->user('pi'), $this->user('pi'), $this->user('research_scientist')];
        $a = $this->proposal($piA, $call);
        $b = $this->proposal($piB, $call);

        $this->actingAs($piA)->post(route('proposals.team.store', $a), ['user_id' => $colleague->id, 'role' => 'co_pi'])->assertSessionHas('success');

        // Co-PI on A: can't be Co-PI on B, nor B's PI can be; can still join B in another role.
        $this->actingAs($piB)->post(route('proposals.team.store', $b), ['user_id' => $colleague->id, 'role' => 'co_pi'])->assertSessionHas('error');
        $this->actingAs($piB)->post(route('proposals.team.store', $b), ['user_id' => $piA->id, 'role' => 'co_pi'])->assertSessionHas('error');
        $this->actingAs($piB)->post(route('proposals.team.store', $b), ['user_id' => $colleague->id, 'role' => 'collaborator'])->assertSessionHas('success');

        // And the coordinator can't pick them to lead a third.
        $call->update(['proposals_allowed' => 3]);
        CallInterest::create(['funding_call_id' => $call->id, 'user_id' => $colleague->id, 'capacity' => 'lead', 'motivation' => str_repeat('fits ', 12), 'relevant_experience' => str_repeat('done ', 8), 'status' => 'pending']);
        $this->actingAs($this->coordinator)->post(route('calls.select-team', $call), ['selected_user_ids' => [$colleague->id]])->assertSessionHas('error');
        $this->assertSame(2, $call->proposals()->count());
    }

    public function test_someone_outside_nimr_is_listed_and_the_pi_uploads_their_papers(): void
    {
        $pi = $this->user('pi');
        $proposal = $this->proposal($pi, $this->fundingCall($this->coordinator, ['required_documents' => ['full_proposal', 'cv']]));

        $this->actingAs($pi)->post(route('proposals.team.outside', $proposal), [
            'outside_name' => 'Prof Grace Otieno', 'outside_institution' => 'KEMRI', 'outside_country' => 'Kenya',
            'outside_email' => 'g.otieno@example.org', 'role' => 'co_investigator',
        ])->assertSessionHas('success');

        $outside = ProposalTeamMember::sole();
        $this->assertTrue($outside->isOutside());
        $this->assertSame('Prof Grace Otieno', $outside->name());

        $this->upload($pi, $proposal, 'cv', ['proposal_team_member_id' => $outside->id])->assertSessionHas('success');
        $this->upload($pi, $proposal, 'commitment_letter', ['proposal_team_member_id' => $outside->id])->assertSessionHas('success');
        $this->assertSame($outside->id, ProposalDocument::where('document_type', 'cv')->value('proposal_team_member_id'));

        // Their CV is theirs: it doesn't tick the proposal's own CV off the checklist.
        $this->assertSame(['Full proposal', 'CV / biosketch'], $proposal->fresh()->missingForGmu());
        $this->actingAs($pi)->get(route('proposals.show', $proposal))->assertSee('Outside NIMR')->assertSee('KEMRI');

        // A paper can't be filed under another proposal's member, or a staff member.
        $staffRow = $proposal->teamMembers()->create(['user_id' => $this->user('pi')->id, 'role' => 'collaborator']);
        $this->upload($pi, $proposal, 'cv', ['proposal_team_member_id' => $staffRow->id])->assertSessionHasErrors('proposal_team_member_id');
    }

    public function test_anyone_on_the_team_uploads_and_the_rest_are_told_in_the_portal_only(): void
    {
        $pi = $this->user('pi');
        [$member, $other] = [$this->user('research_scientist'), $this->user('pi')];
        $proposal = $this->proposal($pi);
        $proposal->teamMembers()->create(['user_id' => $member->id, 'role' => 'co_investigator']);
        $proposal->teamMembers()->create(['user_id' => $other->id, 'role' => 'collaborator']);
        Mail::fake();

        $this->upload($member, $proposal, 'budget')->assertSessionHas('success');

        $this->assertSame(1, $this->told($pi, 'proposal_version'));
        $this->assertSame(1, $this->told($other, 'proposal_version'));
        $this->assertSame(0, $this->told($member, 'proposal_version'));
        Mail::assertNothingSent();

        // A member deletes their own draft, not someone else's; the PI may delete any draft.
        $this->upload($pi, $proposal, 'full_proposal');
        $mine = ProposalDocument::where('uploaded_by', $member->id)->sole();
        $theirs = ProposalDocument::where('uploaded_by', $pi->id)->sole();
        $this->actingAs($member)->delete(route('proposals.documents.destroy', [$proposal, $theirs]))->assertForbidden();
        $this->actingAs($member)->delete(route('proposals.documents.destroy', [$proposal, $mine]))->assertSessionHas('success');

        // Only the PI sends it to GMU.
        $this->actingAs($member)->post(route('proposals.ready', $proposal))->assertForbidden();
    }

    public function test_the_call_checklist_must_be_met_before_the_pi_sends_it(): void
    {
        $pi = $this->user('pi');
        $proposal = $this->proposal($pi, $this->fundingCall($this->coordinator, ['required_documents' => ['full_proposal', 'budget']]));

        $this->upload($pi, $proposal, 'full_proposal');
        $this->actingAs($pi)->post(route('proposals.ready', $proposal))->assertSessionHas('error', 'Upload budget before you send it to GMU.');
        $this->assertNull($proposal->fresh()->ready_for_review_at);

        $this->upload($pi, $proposal, 'budget');
        $this->actingAs($pi)->post(route('proposals.ready', $proposal))->assertSessionHas('success');
        $this->assertNotNull($proposal->fresh()->ready_for_review_at);
    }

    public function test_a_member_can_step_off_while_the_team_is_writing(): void
    {
        $pi = $this->user('pi');
        [$member, $later] = [$this->user('research_scientist'), $this->user('research_scientist')];
        $proposal = $this->proposal($pi);
        $proposal->teamMembers()->create(['user_id' => $member->id, 'role' => 'co_investigator']);
        $proposal->teamMembers()->create(['user_id' => $later->id, 'role' => 'collaborator']);

        $this->actingAs($member)->get(route('proposals.show', $proposal))->assertSee('step off this team');
        $this->actingAs($member)->post(route('proposals.team.leave', $proposal), ['reason' => 'On leave from March.'])->assertRedirect(route('dashboard'));

        $this->assertFalse($proposal->teamMembers()->where('user_id', $member->id)->exists());
        $this->assertSame(1, $this->told($pi, 'team_changed'));
        $this->assertTrue(GmuNotification::where('user_id', $this->coordinator->id)->where('type', 'team_changed')->where('message', 'like', '%On leave from March.%')->exists());

        // Once it is with GMU, the coordinator changes the team, not the member.
        $proposal->update(['ready_for_review_at' => now(), 'status' => 'under_development']);
        $this->actingAs($later)->post(route('proposals.team.leave', $proposal))->assertForbidden();
    }

    public function test_a_late_first_draft_turns_red_and_the_pi_and_coordinator_are_told_once(): void
    {
        $pi = $this->user('pi');
        $call = $this->fundingCall($this->coordinator, ['draft_due' => now()->subDays(2)->toDateString()]);
        $proposal = $this->proposal($pi, $call);
        $onTime = $this->proposal($this->user('pi'), $this->fundingCall($this->coordinator, ['draft_due' => now()->toDateString()]));

        $this->artisan('gmu:donor-call-notices')->assertSuccessful();
        $this->artisan('gmu:donor-call-notices')->assertSuccessful();

        $this->assertSame(1, $this->told($pi, 'proposal_late'));
        $this->assertSame(1, $this->told($this->coordinator, 'proposal_late'));
        $this->assertSame(0, $this->told($onTime->leadPi, 'proposal_late'), 'Due today is not late.');
        $this->actingAs($pi)->get(route('proposals.show', $proposal))->assertSee('· late');
    }

    public function test_posting_a_call_sets_its_document_checklist(): void
    {
        $this->actingAs($this->user('planning_officer'))->post(route('calls.store'), [
            'title' => 'Vector control trials', 'donor_id' => $this->donor()->id, 'currency' => 'USD',
            'deadline' => now()->addDays(90)->toDateString(), 'interest_deadline' => now()->addDays(5)->toDateString(),
            'initiation_type' => 'gmu_posted', 'status' => 'open', 'proposals_allowed' => 1,
            'required_documents' => ['full_proposal', 'budget', 'cv'],
        ])->assertSessionHasNoErrors();

        $call = \App\Models\FundingCall::sole();
        $this->assertSame(['full_proposal' => 'Full proposal', 'budget' => 'Budget', 'cv' => 'CV / biosketch'], $call->requiredDocuments());
        $this->actingAs($this->user('pi'))->get(route('calls.show', $call))->assertSee('Full proposal, Budget, CV / biosketch');
    }
}
