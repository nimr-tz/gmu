<?php

namespace Tests\Feature;

use App\Models\Award;
use App\Models\Proposal;
use App\Models\Report;
use App\Models\Seed\SeedApplication;
use App\Models\Seed\SeedReview;
use App\Models\User;
use App\Services\SeedGrant\Workflow;
use App\Support\GmuDesk;
use App\Support\GmuWaiting;
use App\Support\SeedGrant as S;
use Database\Seeders\DemoDataSeeder;
use Database\Seeders\SeedGrantDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * GMU's desk on the dashboard: every pile opens as a workspace made for its job, and
 * what is done there comes back to the same pile, so GMU carries on with the next one.
 */
class DeskTest extends TestCase
{
    use RefreshDatabase;

    private User $gmu;

    protected function setUp(): void
    {
        parent::setUp();
        config(['gmu.external_grants' => true]);
        $this->seed(DemoDataSeeder::class);
        $this->seed(SeedGrantDemoSeeder::class);
        User::query()->update(['must_change_password' => false]);
        $this->gmu = User::whereHas('role', fn ($q) => $q->where('name', 'coordinator'))->firstOrFail();
    }

    /** The first application waiting in a pile. */
    private function first(string $pile): SeedApplication
    {
        $rows = GmuDesk::piles(GmuWaiting::seed(app(Workflow::class)))->get($pile)['rows'] ?? null;
        $this->assertNotNull($rows, "Nothing waits in {$pile}");

        return $rows->first()['model'];
    }

    private function open(string $pile): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($this->gmu)->get(route('dashboard', ['pile' => $pile]))->assertOk();
    }

    /** Seeding the demo data takes longest, so the jobs share one run of it. */
    public function test_work_done_at_the_desk_comes_back_to_its_pile(): void
    {
        $this->markMentorship();
        $this->pickReviewers();
        $this->replaceAReviewerWhoCannotReview();
        $this->issueAnAgreement();
        $this->recordAReportAsSent();
    }

    public function test_each_workspace_shows_what_its_job_needs(): void
    {
        $this->aProposalShowsItsSteps();
        $this->signOffStartsTickedAsFarAsTheMoneyGoes();
        $this->theFinanceOfficerSeesDonorPilesOnly();
    }

    public function test_every_pile_opens_as_its_own_workspace(): void
    {
        // The states the demo data has no example of.
        [$late, $done, $stepped] = SeedApplication::where('status', S::SHORTLISTED)->orWhere('status', S::PROPOSAL_SUBMITTED)->orWhere('status', S::PROPOSAL_REVIEW)->take(3)->get()->all();
        $reviewers = User::where('is_reviewer', true)->take(2)->pluck('id');
        foreach ([$late, $done, $stepped] as $a) {
            $a->forceFill(['status' => S::PROPOSAL_REVIEW])->save();
            $a->assignments()->where('stage', 'proposal')->delete();
            $a->rounds()->where('stage', 'proposal')->delete();
            $round = $a->rounds()->create(['stage' => 'proposal', 'number' => 1, 'due_at' => $a->is($late) ? now()->subDays(3) : now()->addDays(3)]);
            foreach ($reviewers as $n => $id) {
                $slot = $a->assignments()->create(['stage' => 'proposal', 'reviewer_id' => $id, 'label' => ['A', 'B'][$n],
                    'coi_status' => $a->is($stepped) && $n ? 'conflict' : 'none', 'assigned_by' => $this->gmu->id]);
                if ($a->is($done)) {
                    $scores = collect($a->call->form()->criteria('proposal'))->map(fn ($c) => $c[2] - $n)->all();
                    $review = new SeedReview(['seed_reviewer_assignment_id' => $slot->id, 'recommendation' => 'accept', 'comments' => 'Sound.',
                        'scores' => $scores, 'total' => array_sum($scores), 'submitted_at' => now()]);
                    $round->reviews()->save($review);
                }
            }
        }
        Report::where('status', 'approved')->firstOrFail()->update(['status' => 'submitted', 'sent_to_donor_on' => null]);
        Award::where('status', 'active')->firstOrFail()->update(['end_date' => now()->subDays(5)]);

        $piles = GmuDesk::piles(GmuWaiting::seed(app(Workflow::class))->concat(GmuWaiting::donor()));
        foreach (['reassign', 'overdue', 'round', 'report', 'closeout'] as $key) {
            $this->assertTrue($piles->has($key), "Nothing waits in {$key}");
        }

        $page = $this->open('round');
        foreach ($piles as $pile) {
            $page->assertSee($pile['title']);
        }
        $page->assertSee('declared a conflict')->assertSee('late since')->assertSee('the pass mark of')
            ->assertSee('Read the report')->assertSee('Start closeout');
    }

    private function aProposalShowsItsSteps(): void
    {
        $proposal = Proposal::with('approvals')->where('status', 'internal_review')->firstOrFail();
        $this->open('internal')->assertSee($proposal->title)->assertSee('Technical review')->assertSee('Sign-off')->assertSee('Open the review');
    }

    private function markMentorship(): void
    {
        $note = $this->first('mentorship');
        $this->open('mentorship')->assertSee($note->mentor_name)->assertSee('Save and go to the next');

        $this->from(route('dashboard', ['pile' => 'mentorship']))
            ->post(route('seed.submissions.mark-development', $note), ['development_mark' => 7.5])
            ->assertRedirect(route('dashboard', ['pile' => 'mentorship']));
        $this->assertSame(7.5, (float) $note->fresh()->development_mark);
        $this->open('mentorship')->assertSee('Mentorship on ' . $note->reference . ' marked 7.5 out of 10.');
    }

    private function pickReviewers(): void
    {
        $note = $this->first('reviewers');
        $pool = (new \App\Support\ReviewerPool(app(Workflow::class)))->for($note, app(Workflow::class)->conceptSlots($note));
        $this->assertFalse($pool->contains('id', $note->pi_id));
        $this->open('reviewers')->assertSee($pool->first()['name'])->assertSee('48 hours start');

        // Nobody picked: nothing is sent, and the note keeps waiting.
        $this->from(route('dashboard', ['pile' => 'reviewers']))
            ->post(route('seed.submissions.send-to-reviewers', $note), ['from' => 'desk', 'reviewers' => ['A' => '', 'B' => '']])
            ->assertRedirect(route('dashboard', ['pile' => 'reviewers']))->assertSessionHasErrors();
        $this->assertSame(S::SCREENED, $note->fresh()->status);

        $this->post(route('seed.submissions.send-to-reviewers', $note), ['from' => 'desk', 'reviewers' => ['A' => $pool[0]['id'], 'B' => $pool[1]['id']]])
            ->assertRedirect(route('dashboard', ['pile' => 'reviewers']));
        $this->assertSame(S::CONCEPT_REVIEW, $note->fresh()->status);
        $this->open('reviewers')->assertSee($note->reference . ' is sent.');
    }

    /** A reviewer says no: GMU finds it on the desk as its own job, with the reason, and picks someone else there. */
    private function replaceAReviewerWhoCannotReview(): void
    {
        $workflow = app(Workflow::class);
        $note = SeedApplication::where('status', S::CONCEPT_REVIEW)->get()
            ->first(fn ($a) => $a->activeAssignments('concept')->filter(fn ($as) => ! $as->submittedIn($a->openRound('concept')))->count() === 2);
        [$gone, $stays] = $note->activeAssignments('concept')->sortBy('label')->values()->all();

        $this->actingAs($gone->reviewer);
        $gone->reviewer->forceFill(['reviewer_agreed_at' => now()])->save();
        $this->post(route('seed.reviews.decline', $gone), ['decline_note' => 'I supervised this applicant.'])->assertSessionHasNoErrors()->assertRedirect(route('seed.reviews.index'));

        // The desk opens on it, says why, and warns before the same person is asked again.
        $rows = GmuDesk::piles(GmuWaiting::seed($workflow))['replace']['rows'];
        $row = $rows->first(fn ($r) => $r['model']->is($note));
        $this->assertNotNull($row);
        $this->assertFalse($row['late']);
        $this->assertTrue($row['since']->eq($gone->fresh()->removed_at));
        $this->open('replace')->assertSee('Replace a reviewer')->assertSee($gone->reviewer->name . ' cannot review this note')->assertSee('I supervised this applicant.')
            ->assertSee('Was Reviewer ' . $gone->label)->assertSee('Has it until')->assertSee('Said they cannot review this note');
        $this->get(route('seed.submissions.show', $note))->assertOk()->assertSee('Pick a new Reviewer ' . $gone->label)->assertSee('I supervised this applicant.');
        $this->assertSame('Pick a new reviewer', \App\Support\NotificationLook::button('seed_conflict', $this->gmu, $note->fresh()));

        $pool = (new \App\Support\ReviewerPool($workflow))->for($note, $workflow->conceptSlots($note));
        $this->assertTrue($pool->firstWhere('id', $gone->reviewer_id)['declined']);
        $new = $pool->firstWhere('declined', false);
        $this->post(route('seed.submissions.send-to-reviewers', $note), ['from' => 'desk', 'reviewers' => [$gone->label => $new['id']]])
            ->assertSessionHasNoErrors()->assertRedirect(route('dashboard', ['pile' => 'replace']))
            ->assertSessionHas('success', fn ($said) => str_contains($said, 'is sent to ' . $new['name'] . ' as Reviewer ' . $gone->label));
        $this->assertTrue($note->fresh()->leftPlaces()->isEmpty());
        $this->assertTrue($stays->fresh()->isActive());
        $this->assertNull((GmuDesk::piles(GmuWaiting::seed($workflow))['replace']['rows'] ?? collect())->first(fn ($r) => $r['model']->is($note)));
        $this->assertSame('Open submission', \App\Support\NotificationLook::button('seed_conflict', $this->gmu, $note->fresh()));
    }

    private function issueAnAgreement(): void
    {
        $grant = $this->first('agreement');
        $this->open('agreement')->assertSee(S::tzs($grant->approved_amount))->assertSee('Issue this agreement');

        $this->post(route('seed.submissions.issue-agreement', $grant), ['from' => 'desk'])->assertRedirect(route('dashboard', ['pile' => 'agreement']));
        $this->assertSame(S::AGREEMENT_ISSUED, $grant->fresh()->status);
    }

    private function signOffStartsTickedAsFarAsTheMoneyGoes(): void
    {
        $call = $this->first('ranking')->call;
        $ladder = fn () => \App\Support\DeskWork::prepare(GmuDesk::piles(GmuWaiting::seed(app(Workflow::class))), GmuDesk::applications(), app(Workflow::class))
            ->get('ranking')['data']->first(fn ($c) => $c['call']->is($call));

        $call->update(['envelope' => 1_000_000_000]);
        $this->assertCount($ladder()['items']->count(), $ladder()['on']);

        $now = $ladder();
        $call->update(['envelope' => $now['approved'] + $now['ahead'] + $now['items'][0]['amount']]);
        $this->assertSame([$now['items'][0]['row']['model']->id], $ladder()['on']->all());

        $call->update(['envelope' => max(1, $now['approved'] + $now['ahead'])]);
        $this->assertCount(0, $ladder()['on']);
        $this->open('ranking')->assertSee($call->title)->assertSee('send to the DRCP');
    }

    private function recordAReportAsSent(): void
    {
        $report = Report::where('status', 'approved')->whereNull('sent_to_donor_on')->orderBy('due_date')->firstOrFail();
        $this->open('send')->assertSee($report->title)->assertSee('Record as sent');

        $this->put(route('reports.update', $report), ['from' => 'desk', 'report_type' => $report->report_type, 'title' => $report->title,
            'due_date' => $report->due_date->toDateString(), 'status' => 'approved', 'sent_to_donor_on' => now()->toDateString()])
            ->assertRedirect(route('dashboard', ['pile' => 'send']));
        $this->assertNotNull($report->fresh()->sent_to_donor_on);
        $this->assertSame($this->gmu->id, $report->fresh()->sent_by);
    }

    private function theFinanceOfficerSeesDonorPilesOnly(): void
    {
        $finance = User::whereHas('role', fn ($q) => $q->where('name', 'finance_officer'))->firstOrFail();
        $this->actingAs($finance)->get(route('dashboard'))->assertOk()->assertSee('Send reports to donors')->assertDontSee('Mark mentorship')->assertDontSee('Screen concept notes');
    }
}
