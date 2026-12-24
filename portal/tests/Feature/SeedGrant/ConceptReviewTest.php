<?php

namespace Tests\Feature\SeedGrant;

use App\Http\Controllers\SeedGrant\RankingController;
use App\Models\Seed\SeedApplication;
use App\Models\Seed\SeedCall;
use App\Models\Seed\SeedReview;
use App\Models\Seed\SeedReviewerAssignment;
use App\Models\User;
use App\Services\SeedGrant\Reminders;
use App\Services\SeedGrant\Workflow;
use App\Support\CallForm;
use App\Support\NameCheck;
use App\Support\SeedGrant as S;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsGrantFixtures;
use Tests\TestCase;

/**
 * Concept review as the owner set it on 15 Dec 2026: Reviewer A and B sent
 * together, with no time limit (21 Dec 2026), GMU's decision locked until both
 * are in, and every note decided by GMU: reviewers mark and comment, and no
 * longer recommend (21 Dec 2026).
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

    /** 66 of 90: relevance 15, science 20, feasibility 14, impact 11, innovation 6. */
    private const MARKS = [
        'problem' => 12, 'objectives' => 2, 'fit' => 3, 'approach' => 2, 'methods' => 12, 'outcomes' => 4, 'benefit' => 3,
        'stakeholders' => 4, 'innovation' => 4, 'pathway' => 2, 'risks' => 4, 'outputs' => 4, 'workplan' => 5, 'budget' => 5,
    ];

    private function review(string $label, array $marks = self::MARKS): void
    {
        $slot = $this->slot($label);
        $this->actingAs($slot->reviewer)->put(route('seed.reviews.save', $slot), [
            'action' => 'submit', 'comments' => 'Comments from ' . $label . '.', 'marks' => $marks,
        ])->assertSessionHasNoErrors();
    }

    private function told(User $user, string $type): int
    {
        return $user->notifications()->where('type', $type)->count();
    }

    // ────────────────────────────────────────────────────────────────────────

    public function test_sending_records_when_and_tells_each_reviewer_once(): void
    {
        $this->send(['A' => $this->a->id, 'B' => $this->b->id])->assertSessionHasNoErrors();

        $this->assertSame(S::CONCEPT_REVIEW, $this->application->fresh()->status);
        $round = $this->application->fresh()->openRound('concept');
        $this->assertSame(1, $round->number);
        $this->assertNull($round->due_at);   // no due date: each reviewer has their own 48 hours

        foreach (['A' => $this->a, 'B' => $this->b] as $label => $who) {
            $slot = $this->slot($label);
            $this->assertSame($who->id, $slot->reviewer_id);
            $this->assertTrue($slot->sent_at->eq(now()));
            $this->assertTrue($slot->due_at->eq(now()->addHours(48)));
            $this->assertSame('none', $slot->coi_status);
            $this->assertSame(1, $this->told($who, 'seed_review'));
        }
        $this->assertStringContainsString('48 hours, until 16 Dec 2026 09:00 EAT', $this->a->notifications()->first()->message);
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

        $flag = fn (User $u) => $workflow->nameFlag($u, $this->application);

        $this->assertSame('danger', $flag($kweka)['tone']);
        $this->assertStringContainsString('the mentor in this note', $flag($kweka)['text']);
        $this->assertStringContainsString('the co-investigator in this note', $flag($juma)['text']);
        $this->assertNull($flag($this->a));
        // Titles alone never match, nor do job titles and workplaces.
        $this->assertNull($flag($this->user('research_scientist', ['name' => 'Dr Mr Prof'])));
        $this->assertNull($flag($this->user('research_scientist', ['name' => 'Tanga Hospital'])));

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

    public function test_someone_named_on_another_note_in_the_call_is_not_flagged_on_this_one(): void
    {
        $mentor = $this->user('research_scientist', ['name' => 'Grace Temu', 'is_reviewer' => true]);
        $other = SeedApplication::forceCreate([
            'seed_call_id' => $this->application->seed_call_id, 'pi_id' => $this->user('pi')->id, 'reference' => 'SG-2627-014', 'title' => 'Another note',
            'status' => S::SCREENED, 'mentor_name' => 'Prof Grace Temu', 'concept' => [], 'concept_submitted_at' => now(),
        ]);

        $this->assertNotNull(app(Workflow::class)->nameFlag($mentor, $other));
        $this->assertNull(app(Workflow::class)->nameFlag($mentor, $this->application));
        $this->send(['A' => $mentor->id, 'B' => $this->b->id])->assertSessionHasNoErrors();
        $this->assertNull($this->slot('A')->name_warning);
    }

    public function test_full_proposal_reviewers_are_flagged_the_same_way(): void
    {
        $mentor = $this->user('research_scientist', ['name' => 'Joseph Kweka']);
        $kweka = $this->user('research_scientist', ['name' => 'Daudi Kweka']);
        $this->application->forceFill(['status' => S::PROPOSAL_SUBMITTED, 'proposal' => [], 'proposal_submitted_at' => now()])->save();
        $page = fn () => $this->actingAs($this->gmu)->get(route('seed.submissions.show', $this->application))->assertOk();

        $page()->assertSeeInOrder(['Daudi Kweka', 'shares a name', 'Joseph Kweka', 'flagged']);

        // Flagged, not blocked: GMU can add them, and the flag stays beside them.
        foreach ([$mentor, $kweka, $this->a] as $who) {
            $this->post(route('seed.submissions.assign', $this->application), ['reviewer_id' => $who->id])->assertSessionHasNoErrors();
        }
        $kept = SeedReviewerAssignment::where('stage', 'proposal')->pluck('name_warning', 'reviewer_id');
        $this->assertStringContainsString('Likely the same person as the mentor', $kept[$mentor->id]);
        $this->assertStringContainsString('Shares “Kweka”', $kept[$kweka->id]);
        $this->assertNull($kept[$this->a->id]);
        $page()->assertSee('Likely the same person as the mentor in this note')->assertSee('Shares “Kweka” with the mentor in this note');

        // The reviewer never sees it.
        $slot = SeedReviewerAssignment::where('stage', 'proposal')->where('reviewer_id', $mentor->id)->firstOrFail();
        $this->actingAs($mentor)->get(route('seed.reviews.show', $slot))->assertOk()->assertDontSee('Likely the same person');
    }

    public function test_gmu_is_told_when_a_revision_names_one_of_its_reviewers(): void
    {
        foreach ([['Dr Halima Said, district hospital; Mr Ally Juma, NIMR Tanga', false], ['Ally Juma, Sara Kimaro', true]] as [$team, $told]) {
            $this->application->forceFill(['status' => S::SCREENED])->save();
            SeedReviewerAssignment::query()->delete();
            $this->application->rounds()->delete();
            $this->gmu->notifications()->delete();

            $this->send(['A' => $this->a->id, 'B' => $this->b->id])->assertSessionHasNoErrors();
            $this->review('A');
            $this->review('B');
            $this->sentBackEarlier();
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

    public function test_reviewers_mark_and_comment_and_gmu_always_decides(): void
    {
        $this->send(['A' => $this->a->id, 'B' => $this->b->id]);
        // Nobody is asked to recommend, and one sent anyway is not kept.
        $this->actingAs($this->a)->get(route('seed.reviews.show', $this->slot('A')))->assertOk()->assertDontSee('ecommend');
        $this->put(route('seed.reviews.save', $this->slot('A')), ['action' => 'submit', 'recommendation' => 'revise', 'comments' => 'Comments from A.', 'marks' => self::MARKS])->assertSessionHasNoErrors();
        $this->assertNull($this->slot('A')->reviews()->first()->recommendation);
        $this->review('B', array_map(fn ($m) => 0, self::MARKS));

        // However low the marks, nothing goes back or closes on its own.
        $this->assertSame(S::CONCEPT_REVIEW, $this->application->fresh()->status);
        $this->assertSame(0, $this->told($this->pi, 'seed_decision'));
        $this->assertStringStartsWith('Both reviewers have marked it. Its mean score is 33 out of 90.', $this->gmu->notifications()->where('type', 'seed_reviews_in')->firstOrFail()->message);
        $this->actingAs($this->gmu)->get(route('seed.submissions.show', $this->application))->assertOk()
            ->assertSee('Your decision')->assertSee('Shortlist')->assertDontSee('Send for revision')->assertSee('Do not shortlist')
            ->assertSee('Reviewer A gave it 66 and Reviewer B gave it 0.');

        // GMU decides: shortlisted or not, never sent back for revision (the owner, 22 Dec 2026).
        $this->actingAs($this->gmu)->post(route('seed.submissions.decide', $this->application), ['decision' => 'revise'])->assertSessionHasErrors('decision');
        $this->assertSame(S::CONCEPT_REVIEW, $this->application->fresh()->status);
        $this->post(route('seed.submissions.decide', $this->application), ['decision' => 'advance'])->assertSessionHasNoErrors();
        // Held until the results go out (ShortlistTest).
        $this->assertSame([S::CONCEPT_REVIEW, 'advance'], [$this->application->fresh()->status, $this->application->fresh()->heldResult()]);
        app(Workflow::class)->releaseResult($this->application->fresh());
        $this->assertSame(S::SHORTLISTED, $this->application->fresh()->status);
    }

    /** A note GMU sent back before concept notes were only shortlisted or not (22 Dec 2026): such notes still exist. */
    private function sentBackEarlier(): void
    {
        $this->application->latestRound('concept')->update(['decision' => 'revise', 'decided_by' => $this->gmu->id, 'decided_at' => now()]);
        $this->application->forceFill(['status' => S::CONCEPT_REVISION])->save();
    }

    // ── The reviewer declaration (owner, 21 Dec 2026) ───────────────────────

    public function test_nothing_opens_to_a_reviewer_until_they_agree_the_declaration_once(): void
    {
        $this->a->forceFill(['reviewer_agreed_at' => null])->save();
        $this->send(['A' => $this->a->id, 'B' => $this->b->id]);
        $slot = $this->slot('A');
        $this->actingAs($this->gmu)->get(route('seed.submissions.show', $this->application))->assertOk()->assertSee('Has not agreed the reviewer declaration yet');

        $this->actingAs($this->a);
        $this->get(route('seed.reviews.index'))->assertRedirect(route('seed.reviews.agreement'));
        $this->get(route('seed.reviews.show', $slot))->assertRedirect(route('seed.reviews.agreement'));
        $this->assertNull($slot->fresh()->opened_at);
        $this->get(route('seed.reviews.agreement'))->assertOk()->assertSee('I will be fair and credible')->assertSee('I will keep it confidential')
            ->assertDontSee('conflict')->assertDontSee($this->application->title);
        $this->get(route('dashboard'))->assertOk();   // "Not now": their own role still works

        // A review cannot be sent around it, and not ticking the box is not agreeing.
        $this->put(route('seed.reviews.save', $slot), ['action' => 'draft', 'comments' => 'Typed before agreeing.'])->assertRedirect(route('seed.reviews.agreement'));
        $this->assertSame(0, $slot->reviews()->count());
        $this->post(route('seed.reviews.agree'))->assertSessionHasErrors('agree');
        $this->assertNull($this->a->fresh()->reviewer_agreed_at);

        // Agreeing is recorded, takes them where they were going, and is asked once.
        $this->get(route('seed.reviews.show', $slot));
        $this->post(route('seed.reviews.agree'), ['agree' => '1'])->assertRedirect(route('seed.reviews.show', $slot));
        $this->assertTrue($this->a->fresh()->reviewer_agreed_at->eq(now()));
        $this->assertTrue(\App\Models\ActivityLog::where('model_id', $this->a->id)->latest('id')->get()->contains(fn ($l) => isset($l->new_values['reviewer_agreed_at'])));
        $this->actingAs($this->a->fresh())->get(route('seed.reviews.show', $slot))->assertOk();
        // It can be read again, with the date, and is not asked again.
        $this->get(route('seed.reviews.agreement'))->assertOk()->assertDontSee('conflict')->assertSee('I will be fair and credible')->assertSee('Agreed by ' . $this->a->name)->assertDontSee('Agree and continue');
        $this->get(route('seed.reviews.index'))->assertOk()->assertSee('Reviewer declaration agreed');
    }

    public function test_someone_who_only_reviews_meets_the_declaration_on_signing_in(): void
    {
        $this->a->forceFill(['reviewer_agreed_at' => null])->save();
        $this->send(['A' => $this->a->id, 'B' => $this->b->id]);

        foreach ([false, true] as $donorFunding) {
            config(['gmu.external_grants' => $donorFunding]);
            $this->flushSession();
            $this->actingAs($this->a->fresh())->followingRedirects()->get(route('dashboard'))->assertOk()->assertSee('Reviewer declaration');
            $this->followingRedirects()->get(route('dashboard'))->assertOk()->assertDontSee('I will be fair and credible');   // "Not now": their own pages
        }
    }

    public function test_what_was_typed_in_an_open_review_survives_the_declaration(): void
    {
        $this->a->forceFill(['reviewer_agreed_at' => null])->save();
        $this->send(['A' => $this->a->id, 'B' => $this->b->id]);
        $show = route('seed.reviews.show', $slot = $this->slot('A'));

        $this->actingAs($this->a)->from($show)->put(route('seed.reviews.save', $slot), ['action' => 'draft', 'comments' => 'Typed before agreeing.']);
        $this->get(route('seed.reviews.agreement'))->assertOk();
        $this->post(route('seed.reviews.agree'), ['agree' => '1'])->assertRedirect($show);
        $this->get($show)->assertOk()->assertSee('Typed before agreeing.');
    }

    // ── Scores and the ranking (owner, 21 Dec 2026) ─────────────────────────

    public function test_each_answer_is_marked_and_the_marks_add_up_by_criterion(): void
    {
        $form = $this->application->call->form();
        $this->assertSame(['relevance' => 20.0, 'science' => 25.0, 'feasibility' => 20.0, 'impact' => 15.0, 'innovation' => 10.0], array_map(fn ($c) => $c[2], $form->criteria('concept')));
        $this->assertSame(90.0, $form->maxTotal('concept'));
        $this->assertSame(100.0, $form->maxTotal());
        $this->assertCount(14, $form->conceptQuestions());

        $this->send(['A' => $this->a->id, 'B' => $this->b->id]);
        $slot = $this->slot('A');
        // The reviewer is asked whether the answer does its job, beside it, in the note's order.
        $this->actingAs($this->a)->get(route('seed.reviews.show', $slot))->assertOk()
            ->assertSeeInOrder(['Research problem and justification', 'Does the applicant show a clear local problem', 'Proposed implementation approach', 'Does the proposed approach fit the problem?',
                'Is the approach described clearly?', 'Estimated budget', 'Do the costs fit the planned activities', 'Finish your review', 'What the applicant will read'])
            ->assertSeeInOrder(['I can’t review this', 'How to mark', 'Research problem and justification'])
            ->assertSee('Relevance and significance')->assertDontSee('Applicant development and mentorship')->assertDontSee('Pass mark');

        // Every answer must be marked to submit; a draft may wait. Only the call's questions are kept, and never over the maximum.
        $save = fn (string $action, array $marks) => $this->actingAs($this->a)->put(route('seed.reviews.save', $slot),
            ['action' => $action, 'comments' => 'Clear.', 'marks' => $marks]);
        $save('submit', ['problem' => 12])->assertSessionHasErrors('scores');
        $save('submit', ['problem' => 17] + self::MARKS)->assertSessionHasErrors('marks.problem');
        $save('draft', ['problem' => 12, 'fit' => 3, 'methods' => 9.5])->assertSessionHasNoErrors();
        $draft = $slot->reviews()->first();
        $this->assertNull($draft->total);
        $this->assertSame(15.0, $draft->score('relevance'));   // all its answers are marked
        $this->assertNull($draft->score('science'));
        $this->assertSame(9.5, $draft->mark('methods'));
        $save('submit', self::MARKS + ['mentorship' => 10])->assertSessionHasNoErrors();
        $review = $slot->reviews()->first();
        $this->assertSame(66.0, $review->total);
        $this->assertSame([15.0, 20.0, 14.0, 11.0, 6.0], array_map(fn ($c) => $review->score($c), array_keys($form->criteria('concept'))));
        $this->assertArrayNotHasKey('mentorship', $review->question_scores);

        // GMU reads what each answer earned; the reviewer reads their own marks back.
        $this->actingAs($this->gmu)->get(route('seed.submissions.show', $this->application))->assertOk()->assertSee('Marks for each answer')->assertSee('66');
        $this->actingAs($this->a)->get(route('seed.reviews.show', $slot))->assertOk()->assertSee('Review submitted')->assertDontSee('Submit review');
    }

    public function test_every_answer_is_marked_whatever_the_applicant_chose(): void
    {
        $this->send(['A' => $this->a->id, 'B' => $this->b->id]);
        $asked = $this->application->call->form()->conceptQuestions();
        $this->assertCount(14, $asked);

        foreach (['yes', 'no', null] as $answer) {
            $this->application->forceFill(['concept' => ['innovation_answer' => $answer, 'ip_answer' => $answer] + $this->application->concept])->save();
            $page = $this->actingAs($this->a)->get(route('seed.reviews.show', $this->slot('A')))->assertOk()->assertSee('Save draft');
            foreach ($asked as $key => $q) {
                $page->assertSee('id="mark-' . $key . '"', false)->assertSee($q['question']);
            }
            foreach ($this->application->call->form()->criteria('concept') as [$name]) {
                $page->assertSee($name);
            }
            $answer === 'no' ? $page->assertSee('It still needs your mark.') : $page->assertDontSee('It still needs your mark.');
        }
        // A mark of nothing is a mark: the review can be sent, and the total is out of the same 90.
        $this->review('A', ['innovation' => 0, 'pathway' => 0] + self::MARKS);
        $this->assertSame(60.0, (float) SeedReview::first()->total);
    }

    public function test_the_review_saves_itself_and_only_the_submission_is_audited(): void
    {
        $this->send(['A' => $this->a->id, 'B' => $this->b->id]);
        $slot = $this->slot('A');
        $logs = fn () => \App\Models\ActivityLog::where('model_type', \App\Models\Seed\SeedReview::class)->get();

        $this->actingAs($this->a)->putJson(route('seed.reviews.save', $slot), ['action' => 'draft', 'marks' => ['problem' => 12.5], 'comments' => 'B1 Research problem and justification: Clear.'])
            ->assertOk()->assertJson(['saved_at' => now()->format('H:i')]);
        $this->assertSame(12.5, $slot->reviews()->first()->mark('problem'));
        $this->putJson(route('seed.reviews.save', $slot), ['action' => 'draft', 'marks' => self::MARKS])->assertOk();
        $this->putJson(route('seed.reviews.save', $slot), ['action' => 'draft', 'marks' => ['problem' => 99]])->assertUnprocessable();
        $this->assertCount(0, $logs());
        $this->get(route('seed.reviews.index'))->assertOk()->assertSee('Finish this one next')->assertSee('14 of 14 marked');

        $this->review('A');
        $this->assertCount(1, $logs());
        $this->assertEquals(66, $logs()[0]->new_values['total']);
        // A save that arrives late can't change what was submitted.
        $this->putJson(route('seed.reviews.save', $slot), ['action' => 'draft', 'marks' => ['problem' => 1]])->assertUnprocessable();
        $this->assertSame(66.0, $slot->reviews()->first()->total);
    }

    public function test_marks_follow_a_calls_own_maximums_and_questions(): void
    {
        $config = CallForm::defaults();
        $config['criteria']['relevance']['max'] = 15;
        $config['criteria']['innovation']['on'] = false;
        $config['questions']['concept']['workplan']['on'] = false;
        $this->application->call->update(['config' => $config]);

        $form = $this->application->call->fresh()->form();
        $max = array_map(fn ($q) => $q['max'], $form->conceptQuestions());
        $this->assertSame([12.0, 3.0], [$max['problem'], $max['fit']]);
        $this->assertArrayNotHasKey('innovation', $max);
        $this->assertArrayNotHasKey('workplan', $max);
        $this->assertSame(20.0, $max['risks'] + $max['budget']);   // the criterion keeps its weight
        $this->assertSame(75.0, $form->maxTotal('concept'));
        $this->assertSame(75.0, array_sum($max));
    }

    public function test_concept_notes_are_ranked_by_mean_score_with_ties_on_science(): void
    {
        $this->send(['A' => $this->a->id, 'B' => $this->b->id]);
        $this->review('A');                              // 66
        $this->review('B', ['methods' => 8] + self::MARKS);    // 62: mean 64, science 18
        $first = $this->application;
        $this->assertStringContainsString('Its mean score is 64 out of 90.', $this->gmu->notifications()->where('type', 'seed_reviews_in')->firstOrFail()->message);

        // GMU decides with the standing in view.
        $this->markMentorship($first, 7)->assertSessionHasNoErrors();
        $this->actingAs($this->gmu)->get(route('seed.submissions.show', $first))->assertOk()
            ->assertSee('Rank so far')->assertSee('1 of 1')->assertSee('64 / 90');

        $this->freshNote();                                        // the same total, stronger on science
        $this->application->update(['title' => 'Stronger on science']);
        $this->send(['A' => $this->a->id, 'B' => $this->b->id]);
        $this->review('A', ['problem' => 10] + self::MARKS);
        $this->review('B', ['problem' => 10] + self::MARKS);
        $second = $this->application;
        $this->markMentorship($second, 7)->assertSessionHasNoErrors();

        $this->freshNote();                                        // one review in: not ranked
        $this->application->update(['title' => 'Half reviewed']);
        $this->send(['A' => $this->a->id, 'B' => $this->b->id]);
        $this->review('A', array_map(fn ($q) => $q['max'], $this->application->call->form()->conceptQuestions()));
        $third = $this->application;

        $rows = RankingController::rankConcept($first->call);
        $this->assertSame([$second->id, $first->id, $third->id], $rows->pluck('application.id')->all());
        $this->assertNull($rows[2]['means']);

        // Both orders on GMU's page, which opens on the concept notes while none is at the proposal review.
        $this->actingAs($this->gmu)->get(route('seed.ranking'))->assertOk()->assertSee('2 concept notes need a reviewer')
            ->assertSeeInOrder(['Stronger on science', 'Nurse-led follow-up calls', 'Not ranked yet', 'Half reviewed', '1 of 2 reviews in']);
        $this->actingAs($this->gmu)->get(route('seed.ranking', ['stage' => 'proposal']))->assertOk()->assertSee('No full proposals yet');
        $this->actingAs($this->gmu)->get(route('seed.submissions.show', $first))->assertOk()->assertSee('Ranked 2 of 2 concept notes');
    }

    private function markMentorship(SeedApplication $application, mixed $mark, ?User $by = null, ?string $note = null): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($by ?? $this->gmu)->post(route('seed.submissions.mark-development', $application), ['development_mark' => $mark, 'development_note' => $note]);
    }

    public function test_gmu_marks_mentorship_without_waiting_for_the_reviewers(): void
    {
        // Before anyone is picked.
        $this->actingAs($this->gmu)->get(route('seed.submissions.show', $this->application))->assertOk()->assertSee('Marked by GMU, out of 10');
        $this->markMentorship($this->application, 7.5, null, 'The mentor has led two such studies.')->assertSessionHasNoErrors();
        $now = $this->application->fresh();
        $this->assertSame([7.5, $this->gmu->id], [$now->development_mark, $now->development_marked_by]);
        $this->assertNotNull($now->development_marked_at);
        $this->assertSame(S::SCREENED, $now->status);
        $this->assertDatabaseHas('activity_logs', ['model_type' => SeedApplication::class, 'model_id' => $now->id, 'action' => 'updated', 'user_id' => $this->gmu->id]);

        // While they are reading it, GMU can change it.
        $this->send(['A' => $this->a->id, 'B' => $this->b->id]);
        $this->markMentorship($now, 8)->assertSessionHasNoErrors();
        $this->review('A');
        $this->assertNull($now->fresh()->conceptScore()['total']);
        $this->review('B');

        // 66 of 90 from the reviewers and 8 of 10 from GMU.
        $this->assertSame(['reviewers' => 66.0, 'development' => 8.0, 'total' => 74.0], array_intersect_key($now->fresh()->conceptScore(), array_flip(['reviewers', 'development', 'total'])));
        $this->assertSame(100.0, $now->call->form()->conceptMax());
        $this->actingAs($this->gmu)->get(route('seed.submissions.show', $now))->assertOk()->assertSee('74 / 100')->assertSee('66 / 90')->assertSee('Ranked 1 of 1 concept notes');
        $this->actingAs($this->gmu)->get(route('seed.submissions.show', [$now, 'step' => 'history']))->assertOk()->assertSee('Mentorship marked 8 out of 10');

        // Released: the mark stands, and nobody but GMU ever saw it.
        $this->actingAs($this->gmu)->post(route('seed.submissions.decide', $now), ['decision' => 'advance'])->assertSessionHasNoErrors();
        app(Workflow::class)->releaseResult($now->fresh());
        $this->markMentorship($now, 2)->assertSessionHasErrors('development_mark');
        $this->assertSame(8.0, $now->fresh()->development_mark);
        $this->actingAs($this->pi)->get(route('seed.applications.show', $now))->assertOk()->assertDontSee('Mentorship marked')->assertDontSee('74 / 100');
        $this->actingAs($this->a)->get(route('seed.reviews.done'))->assertOk()->assertDontSee('74 / 100');
    }

    public function test_reviews_and_the_decision_do_not_wait_for_the_mentorship_mark(): void
    {
        $this->send(['A' => $this->a->id, 'B' => $this->b->id]);
        $next = fn () => \App\Support\GmuNext::step($this->application->fresh(), app(Workflow::class))[0] ?? null;
        $this->assertSame('Mark mentorship', $next());
        $this->review('A');
        $this->review('B');
        $this->assertSame('Decide', $next());
        $this->assertStringContainsString('Mark mentorship too', $this->gmu->notifications()->where('type', 'seed_reviews_in')->latest('id')->value('message'));

        // Not ranked low for a missing mark: not ranked yet.
        $this->assertNull(RankingController::rankConcept($this->application->call)->first()['means']);
        $this->actingAs($this->gmu)->get(route('seed.ranking', ['stage' => 'concept']))->assertOk()->assertSee('Needs your mark')->assertSee('1 needs your mentorship mark');
        $this->actingAs($this->gmu)->get(route('seed.submissions.show', $this->application))->assertOk()->assertSee('You can still decide without it');
        $this->actingAs($this->gmu)->post(route('seed.submissions.decide', $this->application), ['decision' => 'advance'])->assertSessionHasNoErrors();

        app(Workflow::class)->releaseResult($this->application->fresh());

        // It can still be added afterwards, once.
        $this->markMentorship($this->application, 6)->assertSessionHasNoErrors();
        $this->markMentorship($this->application, 9)->assertSessionHasErrors('development_mark');
        $this->assertSame(72.0, RankingController::rankConcept($this->application->call)->first()['means']['total']);
    }

    public function test_only_gmu_marks_mentorship_in_halves_up_to_the_calls_maximum_and_only_where_the_call_asks(): void
    {
        foreach ([$this->pi, $this->a, $this->user('drcp'), $this->user('dg')] as $other) {
            $this->markMentorship($this->application, 5, $other)->assertForbidden();
        }
        foreach ([null, -1, 10.5, 7.3, 'high'] as $bad) {
            $this->markMentorship($this->application, $bad)->assertSessionHasErrors('development_mark');
        }
        $this->assertNull($this->application->fresh()->development_mark);
        foreach ([S::SUBMITTED, S::INELIGIBLE] as $status) {
            $this->application->forceFill(['status' => $status])->save();
            $this->markMentorship($this->application, 5)->assertSessionHasErrors('development_mark');
        }

        $this->application->forceFill(['status' => S::SCREENED])->save();
        $config = CallForm::defaults();
        $config['criteria']['development']['on'] = false;
        $this->application->call->forceFill(['config' => $config])->save();
        $this->assertSame(90.0, $this->application->call->fresh()->form()->conceptMax());
        $this->markMentorship($this->application->fresh(), 5)->assertSessionHasErrors('development_mark');
        $this->actingAs($this->gmu)->get(route('seed.submissions.show', $this->application))->assertOk()->assertDontSee('Marked by GMU, out of');
        $this->send(['A' => $this->a->id, 'B' => $this->b->id]);
        $this->review('A');
        $this->review('B');
        $this->assertSame(66.0, RankingController::rankConcept($this->application->call->fresh())->first()['means']['total']);
    }

    public function test_a_note_being_revised_leaves_the_ranking_until_it_is_scored_again(): void
    {
        $this->send(['A' => $this->a->id, 'B' => $this->b->id]);
        $this->review('A');
        $this->review('B');
        $this->sentBackEarlier();

        $this->assertSame(66.0, $this->application->fresh()->meanScores('concept')['total']);
        $this->assertNull(RankingController::rankConcept($this->application->call)->first()['means']);
        $this->actingAs($this->gmu)->get(route('seed.ranking', ['stage' => 'concept']))->assertOk()->assertSee('Being revised');
        // The applicant reads the comments, never the scores.
        $this->actingAs($this->pi)->get(route('seed.applications.show', $this->application))->assertOk()
            ->assertSee('Comments from A.')->assertDontSee('66 / 90')->assertDontSee('Mean score');
    }

    public function test_only_gmu_sees_the_concept_ranking(): void
    {
        $this->send(['A' => $this->a->id, 'B' => $this->b->id]);
        $this->review('A');
        $this->review('B');

        foreach (['drcp', 'dg'] as $role) {
            $this->actingAs($this->user($role))->get(route('seed.ranking', ['stage' => 'concept']))->assertOk()
                ->assertSee('Read only')->assertDontSee('GMU’s mark for mentorship')->assertDontSee('Nurse-led follow-up calls');
        }
        $this->actingAs($this->a)->get(route('seed.ranking', ['stage' => 'concept']))->assertForbidden();
        $this->actingAs($this->pi)->get(route('seed.ranking', ['stage' => 'concept']))->assertForbidden();
    }

    public function test_a_review_sent_before_concept_notes_were_scored_is_shown_unranked_and_can_still_be_decided(): void
    {
        $this->send(['A' => $this->a->id, 'B' => $this->b->id]);
        $this->review('A');
        $this->review('B');
        \App\Models\Seed\SeedReview::query()->update(['scores' => null, 'question_scores' => null, 'total' => null]);

        $this->actingAs($this->gmu)->get(route('seed.ranking', ['stage' => 'concept']))->assertOk()->assertSee('No scores given');
        $this->actingAs($this->gmu)->get(route('seed.submissions.show', $this->application))->assertOk()->assertDontSee('Rank so far');
        $this->actingAs($this->gmu)->post(route('seed.submissions.decide', $this->application), ['decision' => 'advance'])->assertSessionHasNoErrors();
    }

    public function test_a_call_may_leave_its_concept_notes_unscored(): void
    {
        $config = CallForm::defaults();
        foreach (array_keys($config['criteria']) as $key) {
            $config['criteria'][$key]['concept'] = false;
        }
        $this->application->call->update(['config' => $config]);

        $this->send(['A' => $this->a->id, 'B' => $this->b->id]);
        $this->actingAs($this->a)->get(route('seed.reviews.show', $this->slot('A')))->assertOk()->assertDontSee('role="slider"', false)->assertSee('Finish your review');
        $this->review('A', []);
        $this->review('B', []);
        $this->assertStringNotContainsString('mean score', $this->gmu->notifications()->where('type', 'seed_reviews_in')->firstOrFail()->message);
        $this->actingAs($this->gmu)->get(route('seed.ranking', ['stage' => 'concept']))->assertOk()->assertSee('does not score its concept notes')->assertDontSee('Mean score');
        $this->actingAs($this->gmu)->get(route('seed.submissions.show', $this->application))->assertOk()->assertDontSee('Rank so far');
        $this->actingAs($this->pi)->get(route('seed.calls.show', $this->application->call))->assertOk()->assertSee('How full proposals are scored');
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
        $this->review('A');

        $this->actingAs($this->gmu)->post(route('seed.submissions.decide', $this->application), ['decision' => 'advance'])->assertSessionHasErrors('decision');
        $this->actingAs($this->gmu)->get(route('seed.submissions.show', $this->application))->assertOk()
            ->assertSee('Waiting for Reviewer B')->assertDontSee('Do not shortlist');
    }

    public function test_gmu_withdraws_only_a_reviewer_who_has_not_submitted_and_refills_the_slot(): void
    {
        $this->send(['A' => $this->a->id, 'B' => $this->b->id]);
        $this->review('A');

        $this->actingAs($this->gmu)->delete(route('seed.submissions.unassign', [$this->application, $this->slot('A')]))->assertSessionHasErrors('reviewers');
        $this->actingAs($this->gmu)->delete(route('seed.submissions.unassign', [$this->application, $this->slot('B')]))->assertSessionHasNoErrors();
        $this->assertSame(1, $this->told($this->b, 'seed_review_withdrawn'));

        // Withdrawing B leaves one review in: still GMU's to wait for, not to decide.
        $this->actingAs($this->gmu)->post(route('seed.submissions.decide', $this->application), ['decision' => 'advance'])->assertSessionHasErrors('decision');

        $c = $this->user('research_scientist', ['is_reviewer' => true]);
        $this->send(['B' => $c->id])->assertSessionHasNoErrors();
        $this->assertSame($c->id, $this->slot('B')->reviewer_id);
        $this->assertSame($this->a->id, $this->slot('A')->reviewer_id);
        $this->assertTrue($this->slot('B')->sent_at->eq(now()) && $this->slot('B')->due_at->eq(now()->addHours(48)));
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

    public function test_before_time_runs_out_gmu_hears_of_an_unopened_note_and_the_reviewer_has_one_reminder(): void
    {
        $this->send(['A' => $this->a->id, 'B' => $this->b->id]);
        $this->actingAs($this->a)->get(route('seed.reviews.show', $this->slot('A')))->assertOk();   // A opens it; B never does
        $reminders = app(Reminders::class);

        $this->travel(23)->hours();
        $this->assertSame(0, array_sum($reminders->clocks()));

        $this->travel(2)->hours();   // 25 hours: 23 left for both, and B has not opened it
        $this->assertSame(['review-over' => 0, 'review-left' => 2, 'review-unopened' => 1], $reminders->clocks());
        $this->assertStringContainsString('Reviewer B', $this->gmu->notifications()->latest('id')->first()->message);
        $this->assertStringContainsString('by 16 Dec 2026 09:00 EAT', $this->a->notifications()->latest('id')->first()->message);
        $this->assertSame(0, array_sum($reminders->clocks()));   // each once
    }

    public function test_when_the_48_hours_end_the_reviewer_keeps_the_note_and_can_still_submit(): void
    {
        $this->send(['A' => $this->a->id, 'B' => $this->b->id]);
        $this->review('A');                                                       // A is in time
        $b = $this->slot('B');
        $save = fn (array $data) => $this->actingAs($this->b)->putJson(route('seed.reviews.save', $b), $data);
        $save(['action' => 'draft', 'marks' => self::MARKS])->assertOk();

        $this->travel(50)->hours();
        $reminders = app(Reminders::class);
        $this->assertSame(['review-over' => 2, 'review-left' => 0, 'review-unopened' => 0], $reminders->clocks());   // B and GMU
        $this->assertSame(0, array_sum($reminders->clocks()));                    // once
        $this->assertTrue($b->fresh()->isActive());
        $this->assertSame(0, $this->told($this->b, 'seed_review_withdrawn'));
        $this->assertStringContainsString('you can still submit your review', $this->b->notifications()->latest('id')->first()->message);
        $this->assertStringContainsString('can still submit', $this->gmu->notifications()->where('type', 'seed_reviews_late')->sole()->message);

        // The clock stays at zero, on both sides, and the note is still theirs.
        $this->actingAs($this->b)->get(route('seed.reviews.index'))->assertOk()->assertSee('00:00:00')->assertSee('You can still submit')->assertDontSee('Nothing to review right now');
        $this->get(route('seed.reviews.show', $b))->assertOk()->assertSee('00:00:00')->assertSee('Time is up');
        $this->actingAs($this->gmu)->get(route('seed.submissions.show', $this->application))->assertOk()
            ->assertSee('00:00:00')->assertSee('time ended at 16 Dec 2026 09:00 EAT')->assertSee('They can still submit')->assertDontSee('Pick a new Reviewer');
        $this->assertNotSame('Pick a reviewer', \App\Support\GmuNext::step($this->application->fresh(), app(Workflow::class))[0] ?? null);

        $save(['action' => 'draft', 'marks' => self::MARKS])->assertOk();
        $this->review('B');
        $this->actingAs($this->gmu)->get(route('seed.submissions.show', $this->application))->assertOk()->assertSee('Both reviews are in');
    }

    public function test_gmu_can_still_replace_a_reviewer_whose_time_is_up(): void
    {
        $this->send(['A' => $this->a->id, 'B' => $this->b->id]);
        $this->travel(50)->hours();
        $this->actingAs($this->gmu)->delete(route('seed.submissions.unassign', [$this->application, $this->slot('B')]))->assertSessionHasNoErrors();
        $c = $this->user('research_scientist', ['is_reviewer' => true]);
        $this->send(['B' => $c->id])->assertSessionHasNoErrors();
        $this->assertSame($c->id, $this->slot('B')->reviewer_id);
    }

    public function test_notes_taken_back_before_go_to_the_same_reviewer_unless_replaced(): void
    {
        $this->send(['A' => $this->a->id, 'B' => $this->b->id]);
        [$a, $b] = [$this->slot('A'), $this->slot('B')];
        $this->travel(50)->hours();
        SeedReviewerAssignment::query()->update(['removed_at' => now(), 'released_at' => now()]);   // as the portal used to
        $c = $this->user('research_scientist', ['is_reviewer' => true]);
        $this->application->assignments()->create(['stage' => 'concept', 'reviewer_id' => $c->id, 'label' => 'A', 'coi_status' => 'none', 'assigned_by' => $this->gmu->id, 'sent_at' => now(), 'due_at' => now()->addHours(48)]);

        (require database_path('migrations/2026_12_24_100000_return_concept_notes_taken_back.php'))->up();

        $this->assertFalse($a->fresh()->isActive());                              // GMU has given A's place to someone else
        $this->assertTrue($b->fresh()->isActive());
        $this->assertTrue($b->fresh()->due_at->eq($b->due_at));                   // still at 00:00:00
        $this->actingAs($this->b)->get(route('seed.reviews.show', $b))->assertOk()->assertSee('Time is up');
        $this->actingAs($this->a)->get(route('seed.reviews.show', $a))->assertRedirect(route('seed.reviews.index'));

        $reminders = app(Reminders::class);
        $this->assertSame(2, $reminders->clocks()['review-over']);
        $this->assertStringContainsString('It is with you again', $this->b->notifications()->latest('id')->first()->message);
        $this->assertStringContainsString('do not need to pick someone else', $this->gmu->notifications()->where('type', 'seed_reviews_late')->sole()->message);
        $this->assertNull($b->fresh()->released_at);
        $this->assertSame(0, array_sum($reminders->clocks()));
    }

    public function test_a_reviewer_who_said_no_or_was_withdrawn_is_never_given_the_note_back(): void
    {
        $this->send(['A' => $this->a->id, 'B' => $this->b->id]);
        [$a, $b] = [$this->slot('A'), $this->slot('B')];
        $this->actingAs($this->a)->post(route('seed.reviews.decline', $a), ['decline_note' => 'I know who wrote it.'])->assertSessionHasNoErrors();
        $this->actingAs($this->gmu)->delete(route('seed.submissions.unassign', [$this->application, $b]))->assertSessionHasNoErrors();

        (require database_path('migrations/2026_12_24_100000_return_concept_notes_taken_back.php'))->up();

        $this->assertFalse($a->fresh()->isActive());
        $this->assertFalse($b->fresh()->isActive());
        $this->assertNotNull($a->fresh()->declined_at);
        $this->assertSame(['A', 'B'], $this->application->fresh()->leftPlaces()->keys()->all());   // still GMU's to replace
        $this->travel(50)->hours();
        $this->assertSame(0, array_sum(app(Reminders::class)->clocks()));
    }

    public function test_reviewers_sort_what_is_left_and_the_urgent_one_stays_first_above(): void
    {
        $first = $this->application->reference;
        $this->send(['A' => $this->a->id, 'B' => $this->b->id]);
        $old = $this->slot('A');
        $this->travel(5)->hours();
        $this->freshNote();
        $this->send(['A' => $this->a->id, 'B' => $this->b->id])->assertSessionHasNoErrors();
        $second = $this->application->reference;
        $old->fresh()->update(['removed_at' => null]);   // freshNote() took them off the first
        $this->actingAs($this->a)->putJson(route('seed.reviews.save', $this->slot('A')->is($old) ? SeedReviewerAssignment::latest('id')->where('label', 'A')->first() : $this->slot('A')), ['action' => 'draft', 'marks' => self::MARKS])->assertOk();

        $list = function (string $sort) {
            $html = $this->actingAs($this->a)->get(route('seed.reviews.index', $sort ? ['sort' => $sort] : []))->assertOk()->getContent();
            preg_match_all('/SG-[A-Z0-9]+-\d+/', strip_tags($html), $m);

            return array_values($m[0]);   // the card above the list, then the list
        };
        $this->assertSame([$first, $first, $second], $list(''));
        $this->assertSame([$first, $second, $first], $list('finished'));
        $this->assertSame([$first, $second, $first], $list('newest'));
        $this->assertSame([$first, $first, $second], $list('nonsense'));

        // How far each has come, as tabs with counts; a tab nobody needs is left out.
        $page = $this->get(route('seed.reviews.index', ['show' => 'marked']))->assertOk()->assertSee("reviewList('time', 'marked')", false)
            ->assertSee('Marked, not submitted')->assertSee('Not started')->assertSee('Quickest to read');
        $page->assertSee("only('new')", false)->assertDontSee("only('started')", false)->assertDontSee('Notes of the same call together');
    }

    public function test_reviewers_see_their_48_hours_counting_down(): void
    {
        $this->send(['A' => $this->a->id, 'B' => $this->b->id]);

        $this->actingAs($this->a)->get(route('seed.reviews.index'))->assertOk()
            ->assertSee('Up next')->assertSee('0 of 1 reviewed')->assertSee('48:00:00')->assertSee('You are Reviewer A')->assertSee('Not opened yet')
            ->assertSee('Until 16 Dec 2026 09:00 EAT')->assertDontSee('With you')
            ->assertSee('Total marks')->assertDontSee('Full proposal')->assertDontSee('Fundable at');   // the scoring guide is for what they have to do

        $this->travel(38)->hours();
        foreach ([route('seed.reviews.index'), route('seed.reviews.show', $this->slot('A'))] as $page) {
            $this->actingAs($this->a)->get($page)->assertOk()->assertSee('10:00:00');
        }
        $this->actingAs($this->gmu)->get(route('seed.submissions.show', $this->application))->assertOk()
            ->assertSee('Both reviewers’ time ends at 16 Dec 2026 09:00 EAT')->assertSee('10:00:00');

        // Green with time to spare, amber in the last 12 hours, red in the last 3.
        $tone = fn (int $hours) => tap(\Illuminate\Support\Facades\Blade::render('<x-countdown :to="$to" hours :tones="[\'calm\', \'soon\', \'last\']" />', ['to' => now()->addHours($hours)]));
        foreach ([13 => 'calm', 12 => 'soon', 4 => 'soon', 3 => 'last', 0 => 'last'] as $hours => $class) {
            $this->assertStringContainsString('tabular-nums ' . $class . '"', (string) $tone($hours)->target, "$hours hours left");
        }
    }

    public function test_done_reviews_show_what_became_of_the_note(): void
    {
        $this->send(['A' => $this->a->id, 'B' => $this->b->id]);
        $this->review('A');
        $this->review('B');
        $this->actingAs($this->gmu)->post(route('seed.submissions.decide', $this->application), ['decision' => 'advance'])->assertSessionHasNoErrors();

        // Held: the reviewer sees no result yet. (GMU's own confirmation is shown to GMU first.)
        $this->get(route('seed.submissions.show', $this->application))->assertOk();
        $this->actingAs($this->a)->get(route('seed.reviews.done'))->assertOk()->assertDontSee(S::STATUS_LABELS[S::SHORTLISTED]);
        app(Workflow::class)->releaseResult($this->application->fresh());

        $this->actingAs($this->a)->get(route('seed.reviews.index'))->assertOk()->assertSee('See what you reviewed');
        $this->actingAs($this->a)->get(route('seed.reviews.done'))->assertOk()
            ->assertSee('/ 90')->assertDontSee('You said')->assertSee(S::STATUS_LABELS[S::SHORTLISTED]);
    }

    public function test_a_revised_note_shows_its_reviewer_what_changed(): void
    {
        $workflow = app(Workflow::class);
        $this->send(['A' => $this->a->id, 'B' => $this->b->id]);
        $this->review('A');
        $this->review('B');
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
            ->assertSee('1. Research problem and justification')->assertSee('Changed')->assertSee('you gave 12 last round')
            ->assertSee('href="#concept-problem"', false)->assertSee('id="concept-problem"', false);
    }

    public function test_a_reviewer_never_sees_the_applicants_declaration(): void
    {
        $this->send(['A' => $this->a->id, 'B' => $this->b->id]);
        $statement = collect($this->application->call->form()->declarations())->first();
        $this->assertNotEmpty($statement);

        $this->actingAs($this->a)->get(route('seed.reviews.show', $this->slot('A')))->assertOk()
            ->assertSee('The concept note')->assertSee('Comment on B1 Research problem and justification')->assertSee('Comment on D Estimated budget')
            ->assertDontSee('Applicant declaration')->assertDontSee($statement);
    }

    public function test_someone_with_two_roles_works_in_one_at_a_time(): void
    {
        $this->send(['A' => $this->a->id, 'B' => $this->b->id]);
        $calls = 'href="' . route('seed.calls.index') . '"';
        $panel = fn ($page) => \Illuminate\Support\Str::betweenFirst($page->assertOk()->getContent(), '<aside id="sidebar"', '</aside>');
        $this->actingAs($this->a);

        // A person who only reviews starts in My reviews, and sees nothing but reviewer work.
        $this->get(route('dashboard'))->assertRedirect(route('seed.reviews.index'));
        $asReviewer = $panel($this->get(route('seed.reviews.index')));
        $this->assertStringContainsString('Working as Reviewer', $asReviewer);
        // Their panel says how far they have come; the reviews themselves are listed on My reviews.
        $this->assertStringContainsString('My reviews', $asReviewer);
        $this->assertStringContainsString('of 1 reviewed', $asReviewer);
        $this->assertStringContainsString('Reviewer declaration', $asReviewer);
        $this->assertStringNotContainsString(e($this->application->title), $asReviewer);
        $this->assertStringNotContainsString($this->pi->name, $asReviewer);
        $this->assertStringNotContainsString(route('dashboard') . '" class="group', $asReviewer);
        $this->assertStringNotContainsString($calls, $asReviewer);
        $this->assertStringContainsString('Working as Reviewer', $panel($this->get(route('notifications.index'))));

        // Switching to their own role: their pages, no reviews, and the count of what waits.
        $own = $panel($this->get(route('dashboard')));
        $this->assertStringContainsString($calls, $own);
        $this->assertStringNotContainsString('My reviews', $own);
        $this->assertStringContainsString('Switch role, 1 review waiting', $own);
        $this->assertStringNotContainsString('Working as Reviewer', $panel($this->get(route('notifications.index'))));

        // A link straight to a review opens as Reviewer.
        $this->assertStringContainsString('Working as Reviewer', $panel($this->get(route('seed.reviews.show', $this->slot('A')))));

        // Before the reviewer declaration is agreed, the panel names no concept note.
        $this->a->forceFill(['reviewer_agreed_at' => null])->save();
        $before = $panel($this->actingAs($this->a->fresh())->get(route('seed.reviews.agreement')));
        $this->assertStringContainsString('once you agree the reviewer declaration', $before);
        $this->assertStringNotContainsString(e($this->application->title), $before);
        $this->a->forceFill(['reviewer_agreed_at' => now()])->save();

        // Once submitted it counts as reviewed.
        $this->review('A');
        $after = $panel($this->actingAs($this->a->fresh())->get(route('seed.reviews.index')));
        $this->assertStringContainsString('of 1 reviewed', $after);
        $this->assertStringContainsString(route('seed.reviews.done'), $after);

        // One role, no switcher. GMU's own pages stay GMU's.
        $this->assertStringNotContainsString('Working as', $panel($this->actingAs($this->pi)->get(route('dashboard'))));
        $this->assertStringNotContainsString('Working as', $panel($this->actingAs($this->gmu)->get(route('dashboard'))));
        $this->gmu->update(['is_reviewer' => true]);
        $gmu = $panel($this->actingAs($this->gmu->fresh())->get(route('seed.submissions.index')));
        $this->assertStringContainsString('Working as ', $gmu);
        $this->assertStringNotContainsString('Working as Reviewer', $gmu);
        $this->assertStringContainsString('Submissions', $gmu);
    }

    public function test_the_reviewers_panel_shows_what_is_left_and_their_own_marks(): void
    {
        $max = array_map(fn ($q) => $q['max'], $this->application->call->form()->conceptQuestions());
        $figures = fn () => \App\Support\SeedNav::reviews($this->a->fresh());

        // Every answer marked, but not submitted: said as such, so it isn't forgotten.
        $this->send(['A' => $this->a->id, 'B' => $this->b->id]);
        $this->assertSame(['new' => 1], $figures()['left']);
        $this->actingAs($this->a)->putJson(route('seed.reviews.save', $this->slot('A')), ['action' => 'draft', 'marks' => ['problem' => 10]])->assertOk();
        $this->assertSame(['started' => 1], $figures()['left']);
        $this->putJson(route('seed.reviews.save', $this->slot('A')), ['action' => 'draft', 'marks' => self::MARKS])->assertOk();
        $this->assertSame(['marked' => 1], $figures()['left']);
        $this->get(route('seed.reviews.index'))->assertOk()->assertSee('Marked, not submitted')->assertDontSee('Your average mark');

        // One review is no average; two are.
        $this->review('A');                                       // 66
        $this->assertNull($figures()['marks']);
        $this->freshNote();
        $this->send(['A' => $this->a->id, 'B' => $this->b->id])->assertSessionHasNoErrors();
        $this->review('B');                                       // someone else's marks never count
        $this->review('A', $max);                                 // 90
        SeedReviewerAssignment::query()->update(['removed_at' => null]);   // freshNote() took them off the first
        $marks = $figures()['marks'];
        $this->assertSame([2, 78.0, 66.0, 90.0, 90.0], [$marks['count'], $marks['mean'], $marks['low'], $marks['high'], $marks['max']]);
        $this->assertSame(78.0, array_sum(array_column($marks['criteria'], 2)));
        $this->actingAs($this->a)->get(route('seed.reviews.index'))->assertOk()->assertSee('Your average mark')->assertSee('2 concept notes, from 66 to 90');

        // A note sent back earlier and revised is to do again, and its old mark leaves the average.
        $this->sentBackEarlier();
        $this->application->rounds()->create(['stage' => 'concept', 'number' => 2]);
        $this->application->fresh()->forceFill(['status' => S::CONCEPT_REVIEW])->save();
        $this->assertSame(['new' => 1], $figures()['left']);
        $this->assertNull($figures()['marks']);
    }
}
