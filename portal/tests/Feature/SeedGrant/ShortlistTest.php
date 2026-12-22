<?php

namespace Tests\Feature\SeedGrant;

use App\Mail\SeedGrantNotice;
use App\Models\Seed\SeedApplication;
use App\Models\Seed\SeedCall;
use App\Models\User;
use App\Services\SeedGrant\Workflow;
use App\Support\ApplicantView;
use App\Support\GmuDesk;
use App\Support\GmuWaiting;
use App\Support\SeedGrant as S;
use App\Support\Shortlist;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Support\BuildsGrantFixtures;
use Tests\TestCase;

/**
 * The shortlist (the owner, 22 Dec 2026): GMU's decisions are held and can change; one release tells
 * every applicant, with the full proposal's deadline, and gives the DRCP and the DG a copy.
 */
class ShortlistTest extends TestCase
{
    use RefreshDatabase, BuildsGrantFixtures;

    private User $gmu;
    private User $drcp;
    private User $dg;
    private SeedCall $call;
    private SeedApplication $yes;
    private SeedApplication $no;

    protected function setUp(): void
    {
        parent::setUp();
        config(['gmu.external_grants' => false]);
        $this->travelTo(Carbon::parse('2027-01-20 09:00', 'Africa/Dar_es_Salaam'));
        Mail::fake();
        $this->gmu = $this->user('coordinator', ['name' => 'Grace Officer']);
        $this->drcp = $this->user('drcp', ['name' => 'Dr Director']);
        $this->dg = $this->user('dg', ['name' => 'Prof General']);
        $this->call = SeedCall::create([
            'title' => 'Seed Grant', 'code' => '2627', 'fiscal_year' => '2026/27', 'min_amount' => 2_000_000, 'max_amount' => 10_000_000,
            'envelope' => 50_000_000, 'duration_months' => 12, 'equipment_cap_percent' => 20, 'status' => 'open',
            'concept_deadline' => '2027-01-11', 'proposal_deadline' => '2027-03-01',
        ]);
        $this->yes = $this->reviewed('001', 'Boats for emergency care', 'Name the framework.');
        $this->no = $this->reviewed('002', 'A national survey', 'Too broad.');
    }

    /** A concept note both reviewers have sent back, with these comments. */
    private function reviewed(string $number, string $title, ?string $comments, ?User $pi = null): SeedApplication
    {
        $a = SeedApplication::forceCreate(['seed_call_id' => $this->call->id, 'pi_id' => ($pi ?? $this->user('pi', ['name' => 'Applicant ' . $number]))->id,
            'reference' => 'SG-2627-' . $number, 'title' => $title, 'status' => S::CONCEPT_REVIEW, 'concept_submitted_at' => now()->subDays(12), 'development_mark' => 7]);
        $round = $a->rounds()->create(['stage' => 'concept', 'number' => 1]);
        foreach (['A', 'B'] as $label) {
            $slot = $a->assignments()->create(['stage' => 'concept', 'label' => $label, 'coi_status' => 'none', 'assigned_by' => $this->gmu->id,
                'reviewer_id' => $this->user('research_scientist', ['is_reviewer' => true])->id, 'sent_at' => now()->subDays(3), 'due_at' => now()->subDay()]);
            $round->reviews()->create(['seed_reviewer_assignment_id' => $slot->id, 'comments' => $comments, 'total' => 60, 'scores' => [], 'submitted_at' => now()->subDays(2)]);
        }

        return $a;
    }

    private function decide(SeedApplication $a, string $decision, ?string $note = null)
    {
        return $this->actingAs($this->gmu)->post(route('seed.submissions.decide', $a), ['decision' => $decision, 'decision_note' => $note]);
    }

    private function release(?string $deadline = '2027-03-15')
    {
        return $this->actingAs($this->gmu)->post(route('seed.shortlist.release', $this->call), ['proposal_deadline' => $deadline]);
    }

    private function mailTo(User $user): SeedGrantNotice
    {
        return Mail::sent(SeedGrantNotice::class, fn ($mail) => $mail->hasTo($user->email))->last();
    }

    public function test_a_decision_is_held_can_change_and_shows_the_applicant_nothing(): void
    {
        $this->decide($this->yes, 'decline', 'Not this time.')->assertSessionHasNoErrors();
        $this->assertSame('decline', $this->yes->fresh()->heldResult());

        $this->get(route('seed.submissions.show', $this->yes))->assertOk()->assertSee('Not shortlisted, not told yet')->assertSee('Change to shortlisted')->assertSee('Not this time.');
        $this->decide($this->yes, 'advance')->assertSessionHasNoErrors();

        $a = $this->yes->fresh();
        $this->assertSame(['advance', null, S::CONCEPT_REVIEW], [$a->heldResult(), $a->shortlist_note, $a->status]);
        $this->assertNull($a->latestRound('concept')->decision);
        $this->assertSame(0, $a->pi->notifications()->count());
        Mail::assertNothingSent();

        $this->get(route('seed.ranking', ['call' => $this->call->id, 'stage' => 'concept', 'open' => $a->id]))->assertOk()->assertSee('Not told yet');

        // Every page of theirs says the same as before.
        $this->actingAs($a->pi)->get(route('seed.applications.show', $a))->assertOk()->assertSee('GMU is deciding on your concept note')
            ->assertSee('GMU tells every applicant the result at the same time')->assertDontSee('not told yet')->assertDontSee('You are shortlisted');
        foreach (['dashboard', 'my-grants', 'seed.calls.index'] as $page) {
            $this->get(route($page))->assertOk()->assertDontSee('not told yet')->assertDontSee('You are shortlisted');
        }
        $this->assertFalse(ApplicantView::needsYou($a));
        $this->assertFalse($a->isEditableByApplicant());
        // The leaders have nothing to read yet.
        $this->actingAs($this->dg)->get(route('seed.shortlist', $this->call))->assertNotFound();
        $this->get(route('seed.approvals.index'))->assertOk()->assertDontSee(route('seed.shortlist', $this->call));
    }

    public function test_the_results_wait_for_every_note_the_deadline_and_a_proposal_date(): void
    {
        // Nobody picked yet: silence is not a decision for the whole call.
        $this->release()->assertSessionHasErrors(['release' => 'Nobody is shortlisted yet. Pick the notes to shortlist; the rest go out as not shortlisted.']);
        $this->decide($this->yes, 'advance');
        $late = $this->no->latestRound('concept')->reviews()->first();
        $late->update(['submitted_at' => null]);
        $this->release()->assertSessionHasErrors(['release' => '1 concept note is not fully reviewed yet. Everyone is told at the same time.']);
        $this->get(route('seed.shortlist', $this->call))->assertOk()->assertSee('The shortlist so far')->assertSee('A national survey')->assertDontSee('Yes, tell everyone');
        $this->assertFalse(GmuDesk::piles(GmuWaiting::seed(app(Workflow::class)))->has('release'));

        $late->update(['submitted_at' => now()]);
        $this->call->update(['concept_deadline' => '2027-01-20']);   // today still counts
        $this->release()->assertSessionHasErrors('release');
        $this->call->update(['concept_deadline' => '2027-01-11']);

        foreach ([null, '2027-01-20', '2026-12-01'] as $bad) {
            $this->release($bad)->assertSessionHasErrors('proposal_deadline');
        }
        $this->assertSame(S::CONCEPT_REVIEW, $this->yes->fresh()->status);
        $this->assertNull($this->call->fresh()->shortlist_released_at);
        Mail::assertNothingSent();

        // A note sent back at screening does not hold up the others.
        SeedApplication::forceCreate(['seed_call_id' => $this->call->id, 'pi_id' => $this->user('pi')->id, 'reference' => 'SG-2627-003', 'title' => 'Sent back',
            'status' => S::DRAFT, 'screened_at' => now(), 'screening_note' => 'Name the mentor.']);
        $this->assertTrue(Shortlist::of($this->call->fresh())->ready());
        $this->assertSame(1, GmuDesk::piles(GmuWaiting::seed(app(Workflow::class)))['release']['rows']->count());
        $this->get(route('dashboard', ['pile' => 'release']))->assertOk()->assertSee('Set the proposal deadline and release');
        $this->get(route('seed.ranking', ['call' => $this->call->id, 'stage' => 'concept']))->assertOk()->assertSee('Ready to release the results');
        $this->get(route('seed.shortlist', $this->call))->assertOk()->assertSee('Yes, tell everyone')->assertSee('Congratulations, you are shortlisted: SG-2627-001')
            ->assertSee('1 note sent back for correction')->assertDontSee('[date]')->assertSee('Dr Director and Prof General');
    }

    public function test_one_release_tells_every_applicant_and_copies_the_leaders(): void
    {
        $this->decide($this->yes, 'advance', 'Say who pays for the boats.');
        $this->decide($this->no, 'decline');
        $this->release()->assertSessionHasNoErrors()->assertRedirect(route('seed.shortlist', $this->call));

        $this->assertSame([S::SHORTLISTED, S::CONCEPT_DECLINED], [$this->yes->fresh()->status, $this->no->fresh()->status]);
        $this->assertSame('2027-03-15', $this->call->fresh()->proposal_deadline->toDateString());
        $this->assertSame($this->gmu->id, $this->call->fresh()->shortlist_released_by);
        Mail::assertSent(SeedGrantNotice::class, 4);

        $mail = $this->mailTo($this->yes->pi);
        $this->assertSame('Congratulations, you are shortlisted: SG-2627-001', $mail->headline);
        foreach (['by the end of 15 Mar 2027', 'your mentor commitment letter and your CV', 'A note from GMU: Say who pays for the boats.', 'The reviewers left comments', 'yours is the one going forward', 'is not yet an award'] as $words) {
            $this->assertStringContainsString($words, $mail->body);
        }
        $this->assertSame([['Full proposal due', '15 Mar 2027, end of day EAT']], $mail->facts);
        $this->assertSame('Read the comments and start', $mail->button);
        $this->assertSame($mail->body, $this->yes->pi->notifications()->latest('id')->first()->message);
        $this->assertStringNotContainsString('60', $mail->body);

        $mail = $this->mailTo($this->no->pi);
        $this->assertSame('The result of your concept note: SG-2627-002', $mail->headline);
        $this->assertStringContainsString('Unfortunately, your concept note was not shortlisted', $mail->body);
        foreach (['The selection was very tight.', 'develop the idea further', 'apply again when a new call opens'] as $words) {
            $this->assertStringContainsString($words, $mail->body);
        }
        $this->assertStringContainsString('With warm regards,', $mail->render());
        $this->assertStringNotContainsString('A note from GMU', $mail->body);
        $this->assertStringNotContainsString('15 Mar 2027', $mail->body);

        foreach ([$this->drcp, $this->dg] as $leader) {
            $mail = $this->mailTo($leader);
            $this->assertStringContainsString('nothing is needed from you', $mail->body);
            $this->assertSame([['Boats for emergency care', 'SG-2627-001 · Applicant 001']], array_map(fn ($r) => [$r[0], implode(' · ', array_slice(explode(' · ', $r[1]), 0, 2))], $mail->list));
            $this->assertStringContainsString('Boats for emergency care', $mail->render());
            $this->assertStringNotContainsString('A national survey', $mail->render());
            $this->actingAs($leader)->get($mail->actionUrl)->assertOk()->assertSee('One concept note is shortlisted')->assertSee('nothing to decide here')
                ->assertDontSee('A national survey')->assertDontSee('Release');
            $this->get(route('seed.approvals.index'))->assertOk()->assertSee(route('seed.shortlist', $this->call));
            $this->post(route('seed.shortlist.release', $this->call))->assertForbidden();
            $this->get(route('notifications.index'))->assertOk()->assertSee('See the shortlist');
        }

        // Once out, they stand; the applicant can write.
        $this->release()->assertSessionHasErrors('release');
        $this->decide($this->yes, 'decline')->assertSessionHasErrors('decision');
        Mail::assertSent(SeedGrantNotice::class, 4);
        $this->actingAs($this->yes->pi)->get(route('seed.applications.show', $this->yes))->assertOk()->assertSee('You are shortlisted')->assertSee('15 Mar 2027')->assertSee('Say who pays for the boats.');
        $this->get(route('seed.applications.edit', $this->yes))->assertOk();
        $this->get(route('seed.shortlist', $this->call))->assertForbidden();
        $this->actingAs($this->gmu)->get(route('seed.submissions.show', [$this->yes, 'step' => 'history']))->assertOk()->assertSee('GMU chose to shortlist it')->assertSee('Result released: shortlisted');
    }

    public function test_a_reviewed_note_gmu_did_not_pick_goes_out_as_not_shortlisted(): void
    {
        $poor = $this->reviewed('003', 'A poor note', null);
        $this->decide($this->yes, 'advance');
        $this->decide($this->no, 'decline', 'Too broad for one district.');

        $this->get(route('seed.shortlist', $this->call))->assertOk()->assertSee('A poor note')->assertSee('Includes the 1 note you did not pick')->assertSee('Yes, tell everyone');
        $this->assertNull($poor->fresh()->heldResult());
        $this->release()->assertSessionHasNoErrors()->assertSessionHas('success', 'The results are out. 3 applicants told: 1 shortlisted, 2 not shortlisted.');

        $poor = $poor->fresh();
        $this->assertSame([S::CONCEPT_DECLINED, 'decline', $this->gmu->id], [$poor->status, $poor->latestRound('concept')->decision, $poor->latestRound('concept')->decided_by]);
        $this->assertStringContainsString('Unfortunately, your concept note was not shortlisted', $this->mailTo($poor->pi)->body);
        $this->assertStringContainsString('Too broad for one district.', $this->mailTo($this->no->pi)->body);
        $this->assertStringContainsString('1 shortlisted and 2 not shortlisted', $this->mailTo($this->dg)->body);
    }

    public function test_the_letter_fits_what_there_is_to_read(): void
    {
        $quiet = $this->reviewed('003', 'A quiet note', null);
        $this->decide($this->yes, 'decline');
        $this->decide($this->no, 'decline');
        $this->decide($quiet, 'decline');
        // Nobody shortlisted: no proposal date is needed, and the copy says so.
        $this->release(null)->assertSessionHasNoErrors();
        $this->assertSame('2027-03-01', $this->call->fresh()->proposal_deadline->toDateString());

        $mail = $this->mailTo($quiet->pi);
        $this->assertStringNotContainsString('comments', $mail->body);
        // Everyone not shortlisted reads it, whatever the numbers.
        $this->assertStringContainsString('The selection was very tight.', $mail->body);
        $this->assertStringContainsString('write to us at', $mail->body);
        $this->assertSame('Open your application', $mail->button);
        $this->assertSame('No concept note shortlisted: Seed Grant', $this->mailTo($this->dg)->headline);
        $this->actingAs($this->dg)->get(route('seed.shortlist', $this->call))->assertOk()->assertSee('No concept note was shortlisted');
    }

    public function test_nobody_releases_a_call_with_their_own_note_in_it(): void
    {
        $own = $this->reviewed('003', 'My own idea', 'Good.', $this->gmu);
        $other = $this->user('coordinator');
        foreach ([$this->yes, $this->no, $own] as $a) {
            $this->actingAs($other)->post(route('seed.submissions.decide', $a), ['decision' => 'decline'])->assertSessionHasNoErrors();
        }
        $this->release()->assertSessionHasErrors('release');
        $this->get(route('seed.shortlist', $this->call))->assertRedirect(route('seed.ranking', ['call' => $this->call->id, 'stage' => 'concept']));
        $this->get(route('seed.ranking', ['call' => $this->call->id, 'stage' => 'concept']))->assertOk()->assertSee('someone else in GMU does that')->assertDontSee('My own idea');
        $this->assertFalse(GmuDesk::piles(GmuWaiting::seed(app(Workflow::class)))->has('release'));

        $this->actingAs($other)->post(route('seed.shortlist.release', $this->call))->assertSessionHasNoErrors();
        $this->assertSame(S::CONCEPT_DECLINED, $own->fresh()->status);
    }

    public function test_a_later_release_tells_earlier_ones_if_their_date_moves(): void
    {
        $this->decide($this->yes, 'advance');
        $this->decide($this->no, 'decline');
        $this->release();
        $late = $this->reviewed('003', 'A corrected note', 'Good.');
        $this->decide($late, 'advance');
        $this->release('2027-03-20')->assertSessionHasNoErrors();

        $this->assertSame(S::SHORTLISTED, $late->fresh()->status);
        $this->assertStringContainsString('from 15 Mar 2027 to the end of 20 Mar 2027', $this->mailTo($this->yes->pi)->body);
        $this->assertStringContainsString('20 Mar 2027', $this->mailTo($late->pi)->body);
    }
}
