<?php

namespace Tests\Feature\Workflow;

use App\Mail\SeedGrantNotice;
use App\Models\CallInterest;
use App\Models\FundingCall;
use App\Models\GmuNotification;
use App\Models\Proposal;
use App\Models\SharedCall;
use App\Models\User;
use App\Support\CallDates;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Support\BuildsGrantFixtures;
use Tests\TestCase;

/**
 * The other routes into donor funding (the owner, 16 Dec 2026): staff share a call they
 * found; a PI named to GMU starts at the team; a letter of intent and NIMR's part in a
 * partner bid get the coordinator's check only, and an invited letter goes on to the full
 * proposal with the same team.
 */
class DonorRoutesTest extends TestCase
{
    use RefreshDatabase, BuildsGrantFixtures;

    private User $coordinator;
    private User $planning;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Storage::fake('local');
        $this->coordinator = $this->user('coordinator');
        $this->planning = $this->user('planning_officer');
    }

    private function told(User $user, string $type): int
    {
        return GmuNotification::where('user_id', $user->id)->where('type', $type)->count();
    }

    private function share(User $by, array $fields = [])
    {
        return $this->actingAs($by)->post(route('shared-calls.store'), $fields + [
            'link' => 'https://grants.example.org/calls/amr-2027', 'donor_name' => 'Fleming Fund',
            'title' => 'Antimicrobial resistance surveillance', 'deadline' => now()->addDays(40)->toDateString(),
            'why' => 'It funds AMR surveillance in East Africa and closes in six weeks.',
        ]);
    }

    /** The team uploads what the checklist asks for, and the PI sends it to GMU. */
    private function sentToGmu(Proposal $proposal, string $type): Proposal
    {
        $this->actingAs($proposal->leadPi)->post(route('proposals.documents.store', $proposal), [
            'title' => 'Draft', 'document_type' => $type, 'file' => UploadedFile::fake()->create('d.pdf', 10, 'application/pdf'),
        ])->assertSessionHas('success');
        $this->actingAs($proposal->leadPi)->post(route('proposals.ready', $proposal))->assertSessionHas('success');

        return $proposal->fresh();
    }

    public function test_staff_share_a_call_and_gmu_posts_it_or_says_why_not(): void
    {
        $sharer = $this->user('pi');
        $this->share($sharer)->assertRedirect(route('shared-calls.create'))->assertSessionHas('success', 'Thank you. GMU will receive this and post the call.');
        $shared = SharedCall::sole();
        $this->assertSame(1, $this->told($this->coordinator, 'call_shared'));
        $this->assertSame(1, $this->told($this->planning, 'call_shared'));

        // The same call again, the link written differently: nothing new.
        $this->share($this->user('research_scientist'), ['link' => 'http://www.grants.example.org/calls/amr-2027/#apply'])
            ->assertSessionHas('success', 'Thank you. A colleague has already shared this call, and GMU will post it.');
        $this->assertSame(1, SharedCall::count());

        // GMU sees it, and posts it from the shared details.
        $this->actingAs($this->planning)->get(route('calls.index'))->assertSee('Shared by staff')->assertSee($shared->title)->assertSee('Post this call');
        $this->actingAs($this->planning)->get(route('calls.create', ['shared' => $shared->id]))->assertOk()
            ->assertSee('Shared by ' . $sharer->name)->assertSee('value="Antimicrobial resistance surveillance"', false);
        $this->actingAs($this->planning)->post(route('calls.store'), [
            'title' => $shared->title, 'donor_id' => $this->donor()->id, 'currency' => 'USD',
            'deadline' => $shared->deadline->toDateString(), 'interest_deadline' => now()->addDays(4)->toDateString(),
            'initiation_type' => 'researcher_initiated', 'status' => 'open', 'proposals_allowed' => 1, 'shared_call_id' => $shared->id,
        ])->assertSessionHasNoErrors();
        $call = FundingCall::sole();
        $this->assertSame('posted', $shared->fresh()->status);
        $this->assertSame($shared->link, $call->link);
        $this->assertSame(1, $this->told($sharer, 'shared_call_posted'));
        $this->actingAs($this->planning)->get(route('calls.show', $call))->assertSee('Shared by ' . $sharer->name);

        // Sharing a call GMU has posted takes you to it.
        $this->share($this->user('pi'))->assertRedirect(route('calls.show', $call));

        // Another one GMU turns down: only GMU may, and the sharer hears why.
        $this->share($sharer, ['link' => 'https://example.org/other', 'title' => 'Something else']);
        $other = SharedCall::where('title', 'Something else')->sole();
        $this->actingAs($sharer)->post(route('shared-calls.decline', $other), ['reason' => 'x'])->assertForbidden();
        $this->actingAs($this->coordinator)->post(route('shared-calls.decline', $other), [])->assertSessionHasErrors('reason');
        $this->actingAs($this->coordinator)->post(route('shared-calls.decline', $other), ['reason' => 'NIMR is not eligible: it funds universities only.'])->assertSessionHas('success');
        $this->assertStringContainsString('NIMR is not eligible', GmuNotification::where('user_id', $sharer->id)->where('type', 'shared_call_declined')->value('message'));
        Mail::assertSent(SeedGrantNotice::class, fn ($m) => $m->hasTo($sharer->email));
        $this->actingAs($sharer)->get(route('shared-calls.create'))->assertSee('Not taken up')->assertSee('Posted')->assertSee('NIMR is not eligible');
    }

    public function test_a_pi_named_to_gmu_starts_at_the_team_and_the_call_is_never_announced(): void
    {
        $staff = $this->user('research_scientist');
        $named = $this->user('pi');
        $this->actingAs($this->planning)->post(route('calls.store'), [
            'title' => 'Wellcome named fellowship', 'donor_id' => $this->donor()->id, 'currency' => 'GBP',
            'deadline' => now()->addDays(60)->toDateString(), 'pi_route' => 'named',
            'initiation_type' => 'gmu_posted', 'status' => 'open', 'proposals_allowed' => 1,
        ])->assertSessionHasNoErrors()->assertSessionHas('success', fn ($m) => str_contains($m, 'not announced'));
        $call = FundingCall::sole();

        $this->assertNull($call->interest_deadline);
        $this->assertSame(0, $this->told($staff, 'new_call'));
        $this->actingAs($staff)->get(route('calls.show', $call))->assertForbidden();
        $this->actingAs($staff)->get(route('calls.index'))->assertDontSee('Wellcome named fellowship');
        $this->actingAs($staff)->post(route('calls.interest', $call), ['capacity' => 'lead'])->assertForbidden();

        // The coordinator records the person named; the planning officer can't.
        $this->actingAs($this->planning)->post(route('calls.named-pi', $call), ['user_id' => $named->id, 'named_by' => 'Wellcome Trust'])->assertForbidden();
        $this->actingAs($this->coordinator)->post(route('calls.named-pi', $call), ['user_id' => $named->id])->assertSessionHasErrors('named_by');
        $this->actingAs($this->coordinator)->post(route('calls.named-pi', $call), ['user_id' => $named->id, 'named_by' => 'Wellcome Trust'])->assertSessionHas('success');

        $proposal = Proposal::sole();
        $this->assertSame($named->id, $proposal->lead_pi_id);
        $this->assertTrue($proposal->isWithTeam());
        $this->assertSame('Named by Wellcome Trust.', CallInterest::sole()->pick_reason);
        $this->assertStringContainsString('Wellcome Trust named you', GmuNotification::where('user_id', $named->id)->where('type', 'selection_result')->value('message'));
        $this->actingAs($named)->get(route('calls.show', $call))->assertOk();

        // One place: no second PI.
        $this->actingAs($this->coordinator)->post(route('calls.named-pi', $call), ['user_id' => $staff->id, 'named_by' => 'Wellcome Trust'])->assertSessionHas('error');
        $this->assertSame(1, Proposal::count());
    }

    public function test_nimr_as_partner_gets_the_coordinators_check_only(): void
    {
        $pi = $this->user('pi');
        $call = $this->fundingCall($this->planning, ['nimr_role' => 'partner', 'lead_institution' => 'KEMRI', 'required_documents' => ['budget']]);
        $proposal = $this->sentToGmu($this->proposal($pi, $call, ['status' => 'under_development']), 'budget');
        $this->assertTrue($proposal->checkedByGmuOnly());

        // No reviewers, no DRCP.
        $this->actingAs($this->coordinator)->post(route('proposals.send-to-reviewers', $proposal), ['reviewers' => []])->assertSessionHas('error');
        $this->actingAs($this->coordinator)->get(route('proposals.show', $proposal))->assertSee('Clear and send to the PI')->assertDontSee('Name the reviewers');
        $this->actingAs($this->planning)->post(route('proposals.clear', $proposal))->assertForbidden();

        $this->actingAs($this->coordinator)->post(route('proposals.clear', $proposal))->assertSessionHas('success');
        $proposal->refresh();
        $this->assertSame('approved', $proposal->status);
        $this->assertNotNull($proposal->sent_to_pi_at);
        $this->assertTrue($proposal->isFrozen());
        $this->assertNull($proposal->load('approvals')->awaitingApprovalAt());
        $this->assertStringContainsString('send it to KEMRI', GmuNotification::where('user_id', $pi->id)->where('type', 'proposal_sent_to_pi')->value('message'));
        $this->actingAs($pi)->get(route('proposals.pack', $proposal))->assertOk();
        $this->actingAs($pi)->get(route('proposals.show', $proposal))->assertSee('Cleared by GMU')->assertSee('Checked by GMU');

        // Never on the approvers' page as waiting.
        $this->actingAs($this->user('drcp'))->get(route('proposal-approvals.index'))->assertSee('Nothing is waiting for your approval');
    }

    public function test_a_letter_of_intent_is_checked_then_the_invited_team_writes_the_full_proposal(): void
    {
        $pi = $this->user('pi');
        $call = $this->fundingCall($this->planning, ['loi_deadline' => now()->addDays(20), 'deadline' => now()->addDays(90), 'proposals_allowed' => 1]);
        CallInterest::create(['funding_call_id' => $call->id, 'user_id' => $pi->id, 'capacity' => 'lead', 'motivation' => str_repeat('a', 60), 'relevant_experience' => str_repeat('b', 40), 'status' => 'pending']);
        $this->actingAs($this->coordinator)->post(route('calls.select-team', $call), ['selected_user_ids' => [$pi->id]])->assertSessionHas('success');

        $proposal = Proposal::sole();
        $this->assertTrue($proposal->atLetterOfIntent());
        $this->assertSame(['Letter of intent'], collect($proposal->checklist())->pluck(0)->all());

        $proposal = $this->sentToGmu($proposal, 'letter_of_intent');
        $this->actingAs($this->coordinator)->post(route('proposals.clear', $proposal))->assertSessionHas('success');
        $proposal->refresh();
        $this->assertNotNull($proposal->loi_sent_at);
        $this->actingAs($this->planning)->get(route('proposals.show', $proposal))->assertSee('Full proposal invited')->assertSee('Not invited');

        // The donor invites a full proposal: the same team writes it, through the full chain.
        $this->actingAs($pi)->post(route('proposals.loi-answer', $proposal), ['answer' => 'invited'])->assertForbidden();
        $this->actingAs($this->planning)->post(route('proposals.loi-answer', $proposal), ['answer' => 'invited'])->assertSessionHas('success');
        $proposal->refresh();
        $this->assertFalse($proposal->atLetterOfIntent());
        $this->assertFalse($proposal->checkedByGmuOnly());
        $this->assertTrue($proposal->isWithTeam());
        $this->assertFalse($proposal->isFrozen());
        $this->assertSame(1, $this->told($pi, 'loi_invited'));
        $this->assertSame(0, \App\Models\ProposalDocument::where('document_type', 'letter_of_intent')->whereNull('review_round')->count()); // kept for the record
        $this->actingAs($pi)->get(route('proposals.show', $proposal))->assertSee('Full proposal invited');

        // Once recorded, the answer can't be given again.
        $this->actingAs($this->planning)->post(route('proposals.loi-answer', $proposal), ['answer' => 'not_invited'])->assertSessionHas('error');
    }

    public function test_a_letter_the_donor_does_not_answer_with_an_invitation_ends_there(): void
    {
        $pi = $this->user('pi');
        $call = $this->fundingCall($this->planning, ['loi_deadline' => now()->addDays(20), 'deadline' => now()->addDays(90)]);
        $proposal = $this->sentToGmu($this->proposal($pi, $call, ['status' => 'under_development', 'stage' => 'loi']), 'letter_of_intent');
        $this->actingAs($this->coordinator)->post(route('proposals.clear', $proposal));
        $this->actingAs($this->coordinator)->post(route('proposals.loi-answer', $proposal->fresh()), ['answer' => 'not_invited'])->assertSessionHas('success');

        $proposal->refresh();
        $this->assertSame('declined', $proposal->status);
        $this->assertSame(1, $this->told($pi, 'loi_not_invited'));
        $this->actingAs($pi)->get(route('proposals.show', $proposal))->assertSee('Not invited');
    }

    public function test_suggested_dates_follow_the_route(): void
    {
        $partner = CallDates::suggestFor('2027-02-01', '2027-04-02', partner: true);
        $this->assertSame(['interest_deadline', 'team_due', 'draft_due'], array_keys($partner));
        $this->assertTrue($partner['draft_due'] < '2027-04-02');

        $two = CallDates::suggestFor('2027-02-01', '2027-06-30', loi: '2027-03-15');
        $this->assertSame(['interest_deadline', 'team_due', 'draft_due', 'review_due', 'drcp_due', 'dg_due'], array_keys($two));
        $this->assertTrue($two['draft_due'] < '2027-03-15' && '2027-03-15' < $two['review_due']);
        $this->assertTrue($two['review_due'] < $two['drcp_due'] && $two['drcp_due'] < $two['dg_due'] && $two['dg_due'] < '2027-06-30');

        // The posting form refuses a letter of intent's deadline after the full proposal's.
        $this->actingAs($this->planning)->post(route('calls.store'), [
            'title' => 'Two stages', 'donor_id' => $this->donor()->id, 'currency' => 'USD', 'deadline' => now()->addDays(60)->toDateString(),
            'interest_deadline' => now()->addDays(3)->toDateString(), 'stages' => 'two', 'loi_deadline' => now()->addDays(70)->toDateString(),
            'initiation_type' => 'gmu_posted', 'status' => 'open', 'proposals_allowed' => 1,
        ])->assertSessionHasErrors('loi_deadline');
    }
}
