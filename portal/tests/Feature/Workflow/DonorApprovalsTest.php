<?php

namespace Tests\Feature\Workflow;

use App\Mail\SeedGrantNotice;
use App\Models\CallInterest;
use App\Models\GmuNotification;
use App\Models\Proposal;
use App\Models\ProposalDocument;
use App\Models\User;
use App\Support\DonorNav;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Support\BuildsGrantFixtures;
use Tests\TestCase;

/**
 * The DRCP and the Director General, then the hand-over (the owner, 16 Dec 2026): they see
 * the calls with proposals under them and approve with one button each; the DG's approval
 * freezes the versions; the planning officer uploads the signed letter of support and sends
 * the PI everything to apply with, downloadable in one go. Pre-award ends there.
 */
class DonorApprovalsTest extends TestCase
{
    use RefreshDatabase, BuildsGrantFixtures;

    private User $coordinator;
    private User $planning;
    private User $drcp;
    private User $dg;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Storage::fake('local');
        $this->coordinator = $this->user('coordinator');
        $this->planning = $this->user('planning_officer');
        $this->drcp = $this->user('drcp');
        $this->dg = $this->user('dg');
    }

    private function upload(User $by, Proposal $proposal, string $type, array $extra = [])
    {
        return $this->actingAs($by)->post(route('proposals.documents.store', $proposal), $extra + [
            'title' => ucfirst(str_replace('_', ' ', $type)), 'document_type' => $type,
            'file'  => UploadedFile::fake()->create($type . '.pdf', 20, 'application/pdf'),
        ]);
    }

    /** A proposal both reviews support, sent up to the DRCP by the coordinator. */
    private function sentUp(?\App\Models\FundingCall $call = null, ?User $pi = null): Proposal
    {
        $pi ??= $this->user('pi');
        $proposal = $this->proposal($pi, $call, ['status' => 'under_development']);
        $this->upload($pi, $proposal, 'full_proposal')->assertSessionHas('success');
        $this->upload($pi, $proposal, 'full_proposal', ['change_note' => 'Tightened the aims.'])->assertSessionHas('success');
        $proposal->update(['status' => 'internal_review', 'review_round' => 1]);
        foreach (['technical', 'budget'] as $track) {
            $proposal->reviews()->updateOrCreate(['review_type' => $track], ['status' => 'approved', 'reviewer_id' => $this->coordinator->id, 'reviewed_at' => now()]);
        }
        $this->actingAs($this->coordinator)->post(route('proposals.send-to-drcp', $proposal))->assertSessionHas('success');

        return $proposal->fresh();
    }

    private function approve(User $who, Proposal $proposal, string $level)
    {
        return $this->actingAs($who)->post(route('proposals.approval', $proposal), ['level' => $level]);
    }

    public function test_the_drcp_and_dg_see_each_proposal_under_its_call_and_approve_with_one_button(): void
    {
        $call = $this->fundingCall($this->coordinator, ['proposals_allowed' => 2]);
        $writing = $this->proposal($pi2 = $this->user('pi'), $call, ['status' => 'under_development']);
        CallInterest::create(['funding_call_id' => $call->id, 'user_id' => $pi2->id, 'motivation' => 'x', 'relevant_experience' => 'y', 'status' => 'selected', 'pick_reason' => 'Ran the last two TB trials.']);
        $proposal = $this->sentUp($call);

        // The DRCP's email says where the call's other proposals are.
        $this->assertStringContainsString('1 more proposal in this call: ' . $pi2->name . '\'s team, writing',
            GmuNotification::where('user_id', $this->drcp->id)->where('type', 'proposal_to_clear')->value('message'));

        $this->actingAs($this->drcp)->get(route('proposal-approvals.index'))->assertOk()
            ->assertSee('One proposal is waiting for your approval')
            ->assertSee($call->title)->assertSee($proposal->title)->assertSee($writing->title)
            ->assertSee('Ran the last two TB trials.')->assertSee('Approve');
        $this->actingAs($this->user('pi'))->get(route('proposal-approvals.index'))->assertForbidden();
        $this->assertSame(1, collect(DonorNav::groups($this->drcp))->flatten(1)->keyBy(0)->get('Proposals to approve')[4]);

        // The DG can't act first; the DRCP approves and it goes straight to the DG.
        $this->approve($this->dg, $proposal, 'dg')->assertSessionHas('error');
        $this->approve($this->drcp, $proposal, 'drcp')->assertSessionHas('success');
        $this->assertTrue(GmuNotification::where('user_id', $this->dg->id)->where('type', 'proposal_to_clear')->exists());
        $this->actingAs($this->drcp)->get(route('proposal-approvals.index'))->assertSee('Nothing is waiting for your approval')->assertSee('With the Director General');

        $this->approve($this->dg, $proposal, 'dg')->assertSessionHas('success');
        $proposal->refresh()->load('approvals');
        $this->assertTrue($proposal->isFrozen());
        $this->assertTrue($proposal->approvals->firstWhere('level', 'dg')->letter_of_support_issued);
        $this->assertSame(1, GmuNotification::where('user_id', $this->planning->id)->where('type', 'letter_to_upload')->count());

        // The approvers read the final version of each document only.
        $this->actingAs($this->dg)->get(route('proposals.show', $proposal))->assertOk()->assertSee('v2')->assertDontSee('>v1<', false);
    }

    public function test_the_dgs_approval_freezes_the_versions_except_the_letter_of_support(): void
    {
        $proposal = $this->sentUp();
        $pi = $proposal->leadPi;
        $this->approve($this->drcp, $proposal, 'drcp');
        $this->approve($this->dg, $proposal, 'dg');

        $this->upload($this->planning, $proposal, 'full_proposal', ['change_note' => 'Late change.'])->assertSessionHas('error');
        $this->upload($pi, $proposal, 'full_proposal', ['change_note' => 'Late change.'])->assertForbidden();
        $this->upload($this->planning, $proposal, 'letter_of_support')->assertSessionHas('success');

        $final = ProposalDocument::where('document_type', 'full_proposal')->where('version', 2)->first();
        $letter = ProposalDocument::where('document_type', 'letter_of_support')->first();
        $this->actingAs($this->coordinator)->delete(route('proposals.documents.destroy', [$proposal, $final]))->assertSessionHas('error');
        $this->assertNotNull($final->fresh());
        $this->assertTrue($this->planning->can('deleteDocument', [$proposal->fresh(), $letter]));

        // The team is final too.
        $this->assertFalse($this->coordinator->can('manageTeam', $proposal->fresh()));
    }

    public function test_the_planning_officer_sends_the_pi_everything_to_apply_with(): void
    {
        $team = $this->user('research_scientist');
        $proposal = $this->sentUp();
        $proposal->teamMembers()->create(['user_id' => $team->id, 'role' => 'co_investigator']);
        $pi = $proposal->leadPi;

        // Not before the DG approves.
        $this->actingAs($this->planning)->post(route('proposals.send-to-pi', $proposal))->assertSessionHas('error');
        $this->actingAs($pi)->get(route('proposals.pack', $proposal))->assertNotFound();

        $this->approve($this->drcp, $proposal, 'drcp');
        $this->approve($this->dg, $proposal, 'dg');

        // The letter comes first, and only GMU sends.
        $this->actingAs($this->planning)->post(route('proposals.send-to-pi', $proposal))->assertSessionHas('error');
        $this->upload($this->planning, $proposal, 'letter_of_support');
        $this->actingAs($pi)->post(route('proposals.send-to-pi', $proposal))->assertForbidden();
        $this->actingAs($this->planning)->post(route('proposals.send-to-pi', $proposal))->assertSessionHas('success');

        $proposal->refresh();
        $this->assertNotNull($proposal->sent_to_pi_at);
        $this->assertSame($this->planning->id, $proposal->sent_to_pi_by);
        $this->assertStringContainsString('Good luck', GmuNotification::where('user_id', $pi->id)->where('type', 'proposal_sent_to_pi')->value('message'));
        Mail::assertSent(SeedGrantNotice::class, fn ($m) => $m->hasTo($pi->email));
        $this->assertTrue(GmuNotification::where('user_id', $team->id)->where('type', 'proposal_sent_to_pi')->exists());
        Mail::assertNotSent(SeedGrantNotice::class, fn ($m) => $m->hasTo($team->email) && str_contains($m->envelope()->subject ?? '', 'Ready to apply'));
        $this->assertTrue(GmuNotification::where('user_id', $this->coordinator->id)->where('type', 'proposal_sent_to_pi')->exists());

        // Once only; and nothing more can be added.
        $this->actingAs($this->planning)->post(route('proposals.send-to-pi', $proposal))->assertSessionHas('error');
        $this->upload($this->planning, $proposal, 'letter_of_support')->assertSessionHas('error');
        $this->actingAs($pi)->get(route('proposals.show', $proposal))->assertSee('Sent to the PI')->assertSee('Download the pack');
    }

    public function test_the_pack_holds_the_final_version_of_each_document_and_the_letter(): void
    {
        $proposal = $this->sentUp();
        $this->approve($this->drcp, $proposal, 'drcp');
        $this->approve($this->dg, $proposal, 'dg');
        $this->upload($this->planning, $proposal, 'letter_of_support');

        $response = $this->actingAs($proposal->leadPi)->get(route('proposals.pack', $proposal));
        $response->assertOk()->assertHeader('content-type', 'application/zip');
        $zip = file_get_contents($response->baseResponse->getFile()->getPathname());

        $this->assertStringStartsWith("PK\x03\x04", $zip);
        $this->assertStringContainsString('Full proposal - v2.pdf', $zip);
        $this->assertStringContainsString('Letter of support - v1.pdf', $zip);
        $this->assertStringNotContainsString('Full proposal - v1.pdf', $zip);

        if (class_exists(\ZipArchive::class)) {
            $path = tempnam(sys_get_temp_dir(), 'z');
            file_put_contents($path, $zip);
            $archive = new \ZipArchive();
            $this->assertTrue($archive->open($path, \ZipArchive::CHECKCONS));
            $this->assertSame(2, $archive->numFiles);
            $archive->close();
            unlink($path);
        }

        // Someone outside the proposal can't download it.
        $this->actingAs($this->user('pi'))->get(route('proposals.pack', $proposal))->assertForbidden();
    }
}
