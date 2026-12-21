<?php

namespace Tests\Feature\SeedGrant;

use App\Models\Seed\SeedApplication;
use App\Models\Seed\SeedCall;
use App\Models\Seed\SeedReviewerAssignment;
use App\Models\User;
use App\Services\SeedGrant\Reminders;
use App\Services\SeedGrant\Workflow;
use App\Support\NameCheck;
use App\Support\SeedGrant as S;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsGrantFixtures;
use Tests\TestCase;

/**
 * Concept review as the owner set it on 15 Dec 2026: Reviewer A and B sent
 * together, 72 hours each from that moment, GMU's decision locked until both
 * are in, two Revise recommendations sent back on their own, and every other
 * pair decided by GMU.
 */
class ConceptReviewTest extends TestCase
{
    use RefreshDatabase, BuildsGrantFixtures;

    private User $pi;
    private User $gmu;
    private User $a;
    private User $b;
    private SeedApplication $application;

    protected function setUp(): void
    {
        parent::setUp();
        config(['gmu.external_grants' => false]);
        $this->travelTo(Carbon::parse('2026-12-14 09:00', 'Africa/Dar_es_Salaam'));

        $call = SeedCall::create([
            'title' => 'Early-Career Researchers’ Implementation Science Seed Grant', 'code' => '2627', 'fiscal_year' => '2026/27',
            'min_amount' => 2_000_000, 'max_amount' => 10_000_000, 'envelope' => 50_000_000, 'duration_months' => 12,
            'equipment_cap_percent' => 20, 'status' => 'open',
        ]);
        $this->pi = $this->user('pi', ['name' => 'Neema Mushi', 'employment_type' => 'permanent', 'first_appointment_date' => now()->subYears(3)]);
        $this->gmu = $this->user('coordinator');
        $this->a = $this->user('research_scientist', ['name' => 'Peter Mboya', 'is_reviewer' => true]);
        $this->b = $this->user('research_scientist', ['name' => 'Sara Kimaro', 'is_reviewer' => true]);

        $this->application = SeedApplication::forceCreate([
            'seed_call_id' => $call->id, 'pi_id' => $this->pi->id, 'reference' => 'SG-2627-001', 'title' => 'Nurse-led follow-up calls',
            'status' => S::SCREENED, 'mentor_name' => 'Dr. Joseph Kweka', 'concept_submitted_at' => now(),
            'concept' => ['co_investigators' => 'Dr Halima Said, district hospital; Mr Ally Juma, NIMR Tanga'],
        ]);
    }

    private function send(array $picks): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($this->gmu)->post(route('seed.submissions.send-to-reviewers', $this->application), ['reviewers' => $picks]);
    }

    private function slot(string $label): SeedReviewerAssignment
    {
        return SeedReviewerAssignment::where('label', $label)->whereNull('removed_at')->firstOrFail();
    }

    private function review(string $label, string $recommendation): void
    {
        $slot = $this->slot($label);
        $this->actingAs($slot->reviewer)->put(route('seed.reviews.save', $slot), [
            'action' => 'submit', 'recommendation' => $recommendation, 'comments' => 'Comments from ' . $label . '.',
        ])->assertSessionHasNoErrors();
    }

    private function told(User $user, string $type): int
    {
        return $user->notifications()->where('type', $type)->count();
    }

    // ────────────────────────────────────────────────────────────────────────

    public function test_sending_starts_each_reviewers_72_hours_and_tells_them_once(): void
    {
        $this->send(['A' => $this->a->id, 'B' => $this->b->id])->assertSessionHasNoErrors();

        $this->assertSame(S::CONCEPT_REVIEW, $this->application->fresh()->status);
        $round = $this->application->fresh()->openRound('concept');
        $this->assertSame(1, $round->number);
        $this->assertNull($round->due_at);   // no due date: each reviewer has their own clock

        foreach (['A' => $this->a, 'B' => $this->b] as $label => $who) {
            $slot = $this->slot($label);
            $this->assertSame($who->id, $slot->reviewer_id);
            $this->assertTrue($slot->due_at->eq(now()->addHours(72)));
            $this->assertSame('none', $slot->coi_status);
            $this->assertSame(1, $this->told($who, 'seed_review'));
        }
        $this->assertStringContainsString('17 Dec 2026 09:00 EAT', $this->a->notifications()->first()->message);
    }

    public function test_nobody_reviews_their_own_note_and_only_the_reviewer_role_can_be_picked(): void
    {
        $plain = $this->user('research_scientist');
        $this->send(['A' => $this->pi->id, 'B' => $plain->id])->assertSessionHasErrors(['reviewers.A', 'reviewers.B']);
        $this->send(['A' => $this->a->id, 'B' => $this->a->id])->assertSessionHasErrors('reviewers');
        $this->assertSame(0, SeedReviewerAssignment::count());
        $this->assertSame(S::SCREENED, $this->application->fresh()->status);
    }

    public function test_a_reviewer_who_shares_a_name_with_the_mentor_or_team_is_flagged_not_blocked(): void
    {
        $kweka = $this->user('research_scientist', ['name' => 'Dr Joseph Kweka', 'is_reviewer' => true]);
        $juma = $this->user('research_scientist', ['name' => 'Ally Juma', 'is_reviewer' => true]);
        $workflow = app(Workflow::class);

        $flag = fn (User $u) => $workflow->nameFlags($u, $this->application);

        $this->assertSame('danger', $flag($kweka)[0]['tone']);
        $this->assertStringContainsString('the mentor in this note', $flag($kweka)[0]['text']);
        $this->assertStringContainsString('the co-investigator in this note', $flag($juma)[0]['text']);
        $this->assertSame([], $flag($this->a));
        // Titles alone never match, nor do job titles and workplaces.
        $this->assertSame([], $flag($this->user('research_scientist', ['name' => 'Dr Mr Prof'])));
        $this->assertSame([], $flag($this->user('research_scientist', ['name' => 'Tanga Hospital'])));

        // GMU sees the warning in the picker, and can still send.
        $this->actingAs($this->gmu)->get(route('seed.submissions.show', $this->application))->assertOk()->assertSee('Likely the same person as the mentor');
        $this->send(['A' => $kweka->id, 'B' => $this->b->id])->assertSessionHasNoErrors();
        $this->assertNotNull($this->slot('A')->name_warning);
        // The reviewer never sees it: they read the note without the team.
        $this->actingAs($kweka)->get(route('seed.reviews.show', $this->slot('A')))->assertOk()->assertDontSee('Likely the same person');
    }

    public function test_every_name_is_checked_however_the_team_is_typed_and_the_closest_match_wins(): void
    {
        $tone = fn (string $reviewer, ?string $mentor, ?string $team) => NameCheck::match($reviewer, NameCheck::people($mentor, $team))['tone'] ?? null;

        foreach (['Ally Juma, Sara Kimaro, Peter Mboya', 'Ally Juma and Sara Kimaro', "1. Ally Juma\n2. Sara Kimaro", 'Ally Juma (NIMR); Sara Kimaro (MUHAS)',
            'Ally Juma, Lab scientist; Sara Kimaro, Epidemiologist', 'Kimaro, Sara', 'S. Kimaro', 'Principal Scientist Sara Kimaro'] as $team) {
            $this->assertSame('danger', $tone('Dr Sara Kimaro', 'Joseph Kweka', $team), $team);
        }

        // One shared name is only worth a look, and never hides a closer match further on.
        $this->assertSame('warn', $tone('John Mushi', 'Dr John Massawe', null));
        $this->assertSame('danger', $tone('John Mushi', 'Dr John Massawe', 'John Mushi, Statistician'));
        // Two people named side by side don't add up to one.
        $this->assertSame('warn', $tone('John Mushi', null, 'John Massawe, Grace Mushi'));
        $this->assertNull($tone('Sara Kimaro', null, null));
    }

    public function test_someone_named_on_any_note_sent_in_the_call_is_flagged_on_every_note(): void
    {
        $workflow = app(Workflow::class);
        $mentor = $this->user('research_scientist', ['name' => 'Grace Temu', 'is_reviewer' => true]);
        $other = SeedApplication::forceCreate([
            'seed_call_id' => $this->application->seed_call_id, 'pi_id' => $this->user('pi')->id, 'reference' => 'SG-2627-014', 'title' => 'Another note',
            'status' => S::DRAFT, 'mentor_name' => 'Prof Grace Temu', 'concept' => ['co_investigators' => 'Sara Mwakyusa'],
        ]);

        // A draft nobody has sent doesn't count.
        $this->assertSame([], $workflow->nameFlags($mentor, $this->application));

        $other->forceFill(['status' => S::SUBMITTED, 'concept_submitted_at' => now()])->save();
        $this->assertSame([['tone' => 'danger', 'text' => 'Likely involved in this call: mentor on SG-2627-014.']], $workflow->nameFlags($mentor, $this->application));
        // Sharing one name with someone on another note is not enough.
        $this->assertSame([], $workflow->nameFlags($this->b, $this->application));

        // Flagged, not blocked; and it stays beside them once sent.
        $this->actingAs($this->gmu)->get(route('seed.submissions.show', $this->application))->assertOk()->assertSee('mentor on SG-2627-014');
        $this->send(['A' => $mentor->id, 'B' => $this->b->id])->assertSessionHasNoErrors();
        $this->assertStringContainsString('SG-2627-014', $this->slot('A')->name_warning);
        $this->actingAs($this->gmu)->get(route('seed.submissions.show', $this->application))->assertOk()->assertSee('mentor on SG-2627-014');

        // Another call is another matter.
        $call = SeedCall::create(['title' => 'Next call', 'code' => '2728', 'fiscal_year' => '2027/28', 'min_amount' => 1, 'max_amount' => 2, 'envelope' => 3,
            'duration_months' => 12, 'equipment_cap_percent' => 20, 'status' => 'open']);
        $other->forceFill(['seed_call_id' => $call->id])->save();
        $this->assertSame([], $workflow->nameFlags($mentor, $this->application));
    }

    public function test_gmu_is_told_when_a_revision_names_one_of_its_reviewers(): void
    {
        foreach ([['Dr Halima Said, district hospital; Mr Ally Juma, NIMR Tanga', false], ['Ally Juma, Sara Kimaro', true]] as [$team, $told]) {
            $this->application->forceFill(['status' => S::SCREENED])->save();
            SeedReviewerAssignment::query()->delete();
            $this->application->rounds()->delete();
            $this->gmu->notifications()->delete();

            $this->send(['A' => $this->a->id, 'B' => $this->b->id])->assertSessionHasNoErrors();
            $this->review('A', 'revise');
            $this->review('B', 'revise');
            $application = $this->application->fresh();
            $application->forceFill(['concept' => ['co_investigators' => $team] + $application->concept])->save();

            // The rest of the form isn't what this is about.
            $workflow = \Mockery::mock(Workflow::class, [app(\App\Services\Notifier::class)])->makePartial();
            $workflow->shouldReceive('completenessProblems')->andReturn([]);
            $workflow->resubmit($application->fresh(), 'Added a co-investigator.');

            $message = $this->gmu->notifications()->where('type', 'seed_resubmitted')->firstOrFail()->message;
            $told ? $this->assertStringContainsString('Reviewer B (' . $this->b->name . ') is likely the same person as the co-investigator now named in it: Sara Kimaro.', $message)
                : $this->assertStringNotContainsString('Check this first', $message);
            $this->assertSame($told, $this->slot('B')->name_warning !== null);
            $this->application = $application->fresh();
        }
    }

    public function test_two_revise_recommendations_go_back_to_the_applicant_on_their_own(): void
    {
        $this->send(['A' => $this->a->id, 'B' => $this->b->id]);
        $this->review('A', 'revise');
        $this->assertSame(S::CONCEPT_REVIEW, $this->application->fresh()->status);
        $this->review('B', 'revise');

        $application = $this->application->fresh();
        $round = $application->latestRound('concept');
        $this->assertSame(S::CONCEPT_REVISION, $application->status);
        $this->assertSame('revise', $round->decision);
        $this->assertNull($round->decided_by);
        $this->assertNull($round->response_due_at);
        $this->assertSame(1, $this->told($this->pi, 'seed_decision'));
        $this->assertSame(1, $this->gmu->notifications()->where('title', 'like', 'Sent back for revision%')->count());

        // The applicant reads both by letter.
        $this->actingAs($this->pi)->get(route('seed.applications.show', $application))->assertOk()
            ->assertSee('Comments from A.')->assertSee('Comments from B.')->assertDontSee('Peter Mboya')->assertDontSee('Sara Kimaro');
    }

    public function test_every_other_pair_comes_to_gmu_and_nothing_is_accepted_on_its_own(): void
    {
        foreach ([['accept', 'accept'], ['accept', 'revise'], ['reject', 'reject'], ['accept', 'reject']] as $i => [$ra, $rb]) {
            if ($i > 0) {
                $this->freshNote();
            }
            $this->send(['A' => $this->a->id, 'B' => $this->b->id])->assertSessionHasNoErrors();
            $this->review('A', $ra);
            $this->review('B', $rb);

            $this->assertSame(S::CONCEPT_REVIEW, $this->application->fresh()->status, "$ra + $rb");
            $this->assertSame(1, $this->gmu->notifications()->where('type', 'seed_reviews_in')->where('related_id', $this->application->id)->count());
            $this->actingAs($this->gmu)->get(route('seed.submissions.show', $this->application))->assertOk()
                ->assertSee('Your decision')->assertSee('Shortlist')->assertSee('Send for revision')->assertSee('Do not shortlist');
        }

        // GMU decides; the note is optional and a concept revision has no response date.
        $this->actingAs($this->gmu)->post(route('seed.submissions.decide', $this->application), ['decision' => 'revise'])->assertSessionHasNoErrors();
        $this->assertSame(S::CONCEPT_REVISION, $this->application->fresh()->status);
        $this->assertNull($this->application->fresh()->latestRound('concept')->response_due_at);
    }

    /** A fresh screened note for the same reviewers. */
    private function freshNote(): void
    {
        $pi = $this->user('pi', ['employment_type' => 'permanent', 'first_appointment_date' => now()->subYears(2)]);
        $this->application = SeedApplication::forceCreate([
            'seed_call_id' => $this->application->seed_call_id, 'pi_id' => $pi->id, 'reference' => 'SG-2627-' . str_pad((string) (SeedApplication::count() + 1), 3, '0', STR_PAD_LEFT),
            'title' => 'Another note', 'status' => S::SCREENED, 'concept_submitted_at' => now(),
        ]);
        SeedReviewerAssignment::query()->update(['removed_at' => now()]);
    }

    public function test_the_decision_is_locked_until_both_are_in(): void
    {
        $this->send(['A' => $this->a->id, 'B' => $this->b->id]);
        $this->review('A', 'accept');

        $this->actingAs($this->gmu)->post(route('seed.submissions.decide', $this->application), ['decision' => 'advance'])->assertSessionHasErrors('decision');
        $this->actingAs($this->gmu)->get(route('seed.submissions.show', $this->application))->assertOk()
            ->assertSee('Waiting for Reviewer B')->assertDontSee('Do not shortlist');
    }

    public function test_gmu_withdraws_only_a_reviewer_who_has_not_submitted_and_refills_the_slot(): void
    {
        $this->send(['A' => $this->a->id, 'B' => $this->b->id]);
        $this->review('A', 'accept');

        $this->actingAs($this->gmu)->delete(route('seed.submissions.unassign', [$this->application, $this->slot('A')]))->assertSessionHasErrors('reviewers');
        $this->actingAs($this->gmu)->delete(route('seed.submissions.unassign', [$this->application, $this->slot('B')]))->assertSessionHasNoErrors();
        $this->assertSame(1, $this->told($this->b, 'seed_review_withdrawn'));

        // Withdrawing B leaves one review in: still GMU's to wait for, not to decide.
        $this->actingAs($this->gmu)->post(route('seed.submissions.decide', $this->application), ['decision' => 'advance'])->assertSessionHasErrors('decision');

        $c = $this->user('research_scientist', ['is_reviewer' => true]);
        $this->send(['B' => $c->id])->assertSessionHasNoErrors();
        $this->assertSame($c->id, $this->slot('B')->reviewer_id);
        $this->assertSame($this->a->id, $this->slot('A')->reviewer_id);
        $this->assertTrue($this->slot('B')->due_at->eq(now()->addHours(72)));
    }

    public function test_a_reviewer_can_say_they_cannot_review_it_and_gmu_is_told_at_once(): void
    {
        $this->send(['A' => $this->a->id, 'B' => $this->b->id]);
        $slot = $this->slot('B');

        $this->actingAs($this->b)->post(route('seed.reviews.decline', $slot), ['decline_note' => 'I know who wrote it.'])
            ->assertRedirect(route('seed.reviews.index'));

        $slot->refresh();
        $this->assertNotNull($slot->declined_at);
        $this->assertFalse($slot->isActive());
        $this->assertStringContainsString('I know who wrote it.', $this->gmu->notifications()->where('type', 'seed_conflict')->first()->message);
        $this->actingAs($this->gmu)->get(route('seed.submissions.show', $this->application))->assertOk()->assertSee('Send to Reviewer B');
        $this->actingAs($this->b)->get(route('seed.reviews.show', $slot))->assertForbidden();
    }

    public function test_the_clock_tells_gmu_when_unopened_the_reviewer_with_a_day_left_and_both_when_time_is_up(): void
    {
        $this->send(['A' => $this->a->id, 'B' => $this->b->id]);
        $this->actingAs($this->a)->get(route('seed.reviews.show', $this->slot('A')))->assertOk();   // A opens it; B never does
        $reminders = app(Reminders::class);

        $this->travel(23)->hours();
        $this->assertSame(0, array_sum($reminders->clocks()));

        $this->travel(2)->hours();   // 25 hours: B has not opened it
        $this->assertSame(['review-unopened' => 1, 'review-left' => 0, 'review-over' => 0, 'review-over-gmu' => 0], $reminders->clocks());
        $this->assertStringContainsString('Reviewer B', $this->gmu->notifications()->latest('id')->first()->message);

        $this->travel(24)->hours();  // 49 hours: a day left for both
        $this->assertSame(2, $reminders->clocks()['review-left']);

        $this->review('A', 'accept');
        $this->travel(24)->hours();  // 73 hours: B's time is up
        $counts = $reminders->clocks();
        $this->assertSame(1, $counts['review-over']);
        $this->assertSame(1, $counts['review-over-gmu']);
        $this->assertSame(0, array_sum($reminders->clocks()));   // each notice once

        // Nothing happens on its own: B stays, and GMU sees the time is up.
        $this->assertSame($this->b->id, $this->slot('B')->reviewer_id);
        $this->actingAs($this->gmu)->get(route('seed.submissions.show', $this->application))->assertOk()
            ->assertSee('Time is up for Reviewer B')->assertSee('00:00:00');
    }

    public function test_my_reviews_shows_each_reviewers_own_time_and_turns_red_when_it_runs_out(): void
    {
        $this->send(['A' => $this->a->id, 'B' => $this->b->id]);

        $this->actingAs($this->a)->get(route('seed.reviews.index'))->assertOk()
            ->assertSee('Soonest time left')->assertSee('72:00:00')->assertSee('You are Reviewer A')->assertSee('Not opened yet')
            ->assertSee('Your time ends 17 Dec 2026 09:00 EAT');

        $this->travel(73)->hours();
        $this->actingAs($this->a)->get(route('seed.reviews.index'))->assertOk()->assertSee('Time is up')->assertSee('Your time ended');
        $this->actingAs($this->a)->get(route('seed.reviews.show', $this->slot('A')))->assertOk()
            ->assertSee('Time is up')->assertSee('00:00:00')->assertSee('hours have ended');
    }

    public function test_done_reviews_show_what_became_of_the_note(): void
    {
        $this->send(['A' => $this->a->id, 'B' => $this->b->id]);
        $this->review('A', 'accept');
        $this->review('B', 'accept');
        $this->actingAs($this->gmu)->post(route('seed.submissions.decide', $this->application), ['decision' => 'advance'])->assertSessionHasNoErrors();

        $this->actingAs($this->a)->get(route('seed.reviews.index'))->assertOk()
            ->assertSee('You said Accept')->assertSee(S::STATUS_LABELS[S::SHORTLISTED]);
    }

    public function test_a_revised_note_shows_its_reviewer_what_changed(): void
    {
        $workflow = app(Workflow::class);
        $this->send(['A' => $this->a->id, 'B' => $this->b->id]);
        $this->review('A', 'revise');
        $this->review('B', 'revise');
        $this->assertSame('Nurse-led follow-up calls', $this->application->fresh()->latestRound('concept')->snapshot['title']);

        // The applicant changes the title and section B1, then the revision goes back (as resubmit does).
        $application = $this->application->fresh();
        $application->forceFill(['title' => 'Nurse-led follow-up calls in Mwanza', 'concept' => $application->concept + ['problem' => 'A sharper problem.']])->save();
        $application->latestRound('concept')->update(['response' => 'Sharpened the problem.', 'responded_at' => now()]);
        $round2 = $application->rounds()->create(['stage' => 'concept', 'number' => 2, 'snapshot' => $workflow->snapshot($application, 'concept')]);
        $application->forceFill(['status' => S::CONCEPT_REVIEW])->save();

        $this->assertSame(['title', 'problem'], $workflow->changedSince($round2->fresh()));
        $this->actingAs($this->a)->get(route('seed.reviews.show', $this->slot('A')))->assertOk()
            ->assertSee('Revised concept note')->assertSee('What changed since round 1')->assertSee('Sharpened the problem.')
            ->assertSee('1. Research problem and justification')->assertSee('Changed');
    }
}
