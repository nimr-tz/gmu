<?php

namespace Tests\Feature\SeedGrant;

use App\Models\Seed\SeedApplication;
use App\Models\Seed\SeedCall;
use App\Models\Seed\SeedReviewerAssignment;
use App\Models\Seed\SeedReviewRound;
use App\Models\User;
use Carbon\Carbon;
use App\Support\SeedGrant as S;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\BuildsGrantFixtures;
use Tests\TestCase;

/**
 * The seed grant from concept note to signed agreement, driven through the
 * same routes people use, with the call document's rules checked on the way.
 */
class SeedGrantWorkflowTest extends TestCase
{
    use RefreshDatabase, BuildsGrantFixtures;

    private SeedCall $call;
    private User $pi;
    private User $gmu;
    private User $reviewerA;
    private User $reviewerB;

    /** GMU's screening judgements, all yes. */
    private const YES = ['mentor' => '1', 'pages' => '1', 'scope' => '1'];

    protected function setUp(): void
    {
        parent::setUp();
        config(['gmu.external_grants' => false]);
        Storage::fake('local');

        $this->call = SeedCall::create([
            'title' => 'Early-Career Researchers’ Implementation Science Seed Grant', 'code' => '2627', 'fiscal_year' => '2026/27',
            'min_amount' => 2_000_000, 'max_amount' => 10_000_000, 'envelope' => 50_000_000, 'duration_months' => 12,
            'equipment_cap_percent' => 20, 'status' => 'open',
        ]);

        $this->pi = $this->user('pi', ['name' => 'Neema Mushi', 'research_center' => 'Mwanza Centre',
            'employment_type' => 'permanent', 'first_appointment_date' => now()->subYears(3)]);
        $this->gmu = $this->user('coordinator');
        $this->reviewerA = $this->user('research_scientist', ['name' => 'Peter Mboya', 'is_reviewer' => true]);
        $this->reviewerB = $this->user('research_scientist', ['name' => 'Sara Kimaro', 'is_reviewer' => true]);
        $this->user('drcp');
        $this->user('dg');
    }

    private function words(int $n): string
    {
        return trim(str_repeat('implementation ', $n));
    }

    private function conceptForm(array $overrides = []): array
    {
        $sections = [];
        foreach (array_keys(S::CONCEPT_SECTIONS) as $key) {
            $sections[$key] = $this->words(60);
        }

        return array_replace_recursive([
            'title' => 'Nurse-led follow-up calls to improve retention in HIV care',
            'mentor_name' => 'Dr. Joseph Kweka', 'mentor_designation' => 'Chief Research Scientist',
            'mentor_centre' => 'Mwanza Centre', 'mentor_suitability' => 'Led three HIV retention studies.',
            'prior_grant' => 'no',
            'co_investigators' => 'Dr Halima Said, district hospital.',
            'choices' => ['innovation' => 'yes', 'ip' => 'no'],
            'declarations' => array_keys(S::DECLARATIONS),
            'sections' => $sections,
            'budget' => [['item' => 'Research assistants', 'amount' => '3,600,000'], ['item' => 'Airtime', 'amount' => '1,200,000']],
        ], $overrides);
    }

    private function proposalForm(array $budget = null): array
    {
        $sections = [];
        foreach (array_keys(S::PROPOSAL_SECTIONS) as $key) {
            $sections[$key] = $this->words(80);
        }

        return ['sections' => $sections, 'budget' => $budget ?? [
            ['category' => 'personnel', 'item' => 'Research assistants', 'q1' => '900000', 'q2' => '900000', 'q3' => '900000', 'q4' => '900000'],
            ['category' => 'equipment', 'item' => 'Phones', 'q1' => '950000', 'q2' => '0', 'q3' => '0', 'q4' => '0'],
            ['category' => 'research', 'item' => 'Travel', 'q1' => '1000000', 'q2' => '800000', 'q3' => '800000', 'q4' => '530000'],
            ['category' => 'indirect', 'item' => 'Overheads', 'q1' => '200000', 'q2' => '200000', 'q3' => '200000', 'q4' => '170000'],
        ]];
    }

    private function applyAndSubmitConcept(?User $pi = null): SeedApplication
    {
        $pi ??= $this->pi;
        $this->actingAs($pi)->post(route('seed.apply'))->assertRedirect();
        $application = SeedApplication::where('pi_id', $pi->id)->firstOrFail();
        $this->actingAs($pi)->post(route('seed.applications.submit', $application), $this->conceptForm())
            ->assertRedirect(route('seed.applications.submitted', $application));

        return $application->fresh();
    }

    /**
     * Concept notes: GMU sends to Reviewer A and B together. Full proposals: GMU adds
     * two reviewers, both declare no conflict, and the round opens.
     */
    private function sendToReviewers(SeedApplication $application): void
    {
        if ($application->fresh()->stage() === 'concept') {
            $this->actingAs($this->gmu)->post(route('seed.submissions.send-to-reviewers', $application),
                ['reviewers' => ['A' => $this->reviewerA->id, 'B' => $this->reviewerB->id]])->assertSessionHasNoErrors();

            return;
        }
        foreach ([$this->reviewerA, $this->reviewerB] as $reviewer) {
            $this->actingAs($this->gmu)->post(route('seed.submissions.assign', $application), ['reviewer_id' => $reviewer->id])->assertSessionHasNoErrors();
        }
        foreach (SeedReviewerAssignment::where('stage', $application->fresh()->stage())->get() as $a) {
            $this->actingAs($a->reviewer)->post(route('seed.reviews.declare', $a), ['conflict' => '0'])->assertSessionHasNoErrors();
        }
        $this->actingAs($this->gmu)->post(route('seed.submissions.start-review', $application), [])->assertSessionHasNoErrors();
    }

    private function review(User $reviewer, SeedApplication $application, string $recommendation, ?array $scores = null): void
    {
        $assignment = SeedReviewerAssignment::where('reviewer_id', $reviewer->id)->where('stage', $application->fresh()->stage())->firstOrFail();
        $this->actingAs($reviewer)->put(route('seed.reviews.save', $assignment), [
            'action' => 'submit', 'recommendation' => $recommendation,
            'comments' => 'The implementation question is clear.', 'confidential_note' => 'Only for GMU.',
            'scores' => $scores ?? [],
            'marks' => array_map(fn ($q) => $q['max'] - 0.5, $assignment->application->call->form()->conceptQuestions()),
        ])->assertSessionHasNoErrors();
    }

    private function goodScores(): array
    {
        return ['relevance' => 17, 'science' => 21.5, 'feasibility' => 17, 'impact' => 13, 'development' => 9, 'innovation' => 7];
    }

    // ────────────────────────────────────────────────────────────────────────

    public function test_an_earlier_large_grant_is_disclosed_and_references_sit_outside_the_limits(): void
    {
        $this->actingAs($this->pi)->post(route('seed.apply'))->assertRedirect();
        $application = SeedApplication::firstOrFail();

        $references = "Proctor E, et al. Outcomes for implementation research. 2011.\n" . $this->words(600);
        $this->actingAs($this->pi)->post(route('seed.applications.submit', $application), $this->conceptForm([
            'prior_grant' => 'yes',
            'prior_grant_details' => 'Retention study, Wellcome Trust, USD 40,000.',
            'references' => $references,
        ]))->assertRedirect(route('seed.applications.submitted', $application));

        $application = $application->fresh();
        $this->assertSame(S::SUBMITTED, $application->status);
        $this->assertSame('yes', $application->priorLargeGrant());
        $this->assertSame(trim($references), $application->references('concept'));
        // 600 words of references do not count: only the sections with text do
        // (question 8 is answered "No", so it has none).
        $this->assertSame((count(S::CONCEPT_SECTIONS) - 1) * 60, $application->wordCount('concept'));

        $this->actingAs($this->gmu)->get(route('seed.submissions.show', ['application' => $application, 'step' => 0]))
            ->assertOk()->assertSee('Proctor E, et al.')->assertSee('Retention study, Wellcome Trust');

        // GMU reads the disclosure in section A while screening; it is not an eligibility failure.
        $this->actingAs($this->gmu)->get(route('seed.submissions.show', $application))
            ->assertOk()->assertSee('Earlier grant over USD')->assertSee('Retention study, Wellcome Trust')
            ->assertDontSee('It can’t be marked eligible');
        $this->assertSame([], app(\App\Services\SeedGrant\Workflow::class)->eligibilityProblems($this->pi, $application->call));
    }

    public function test_the_whole_call_from_concept_note_to_awarded_grant(): void
    {
        // Concept note: incomplete first, then complete.
        $this->actingAs($this->pi)->post(route('seed.apply'))->assertRedirect();
        $application = SeedApplication::firstOrFail();
        $this->assertSame('SG-2627-001', $application->reference);

        // An earlier large grant is disclosed, not disqualifying: it only needs its details.
        $this->actingAs($this->pi)->post(route('seed.applications.submit', $application), $this->conceptForm(['prior_grant' => 'yes']))
            ->assertSessionHasErrors('prior_grant_details')
            ->assertSessionDoesntHaveErrors('prior_grant');
        $this->assertSame(S::DRAFT, $application->fresh()->status);

        $application = $this->applyAndSubmitConcept();
        $this->assertSame(S::SUBMITTED, $application->status);
        $this->assertSame(4_800_000, $application->budgetTotal('concept'));

        // With no date to give, staff are told who acts next.
        $this->actingAs($this->pi)->get(route('seed.applications.show', $application))->assertOk()
            ->assertSee('With GMU')->assertSee('GMU is screening your concept note');

        // GMU screening, then Reviewer A and B together: one alone cannot be sent.
        $this->actingAs($this->gmu)->post(route('seed.submissions.screen', $application), ['result' => 'eligible', 'checks' => self::YES])
            ->assertSessionHasNoErrors();
        $this->assertSame(S::SCREENED, $application->fresh()->status);
        $this->actingAs($this->gmu)->post(route('seed.submissions.send-to-reviewers', $application), ['reviewers' => ['A' => $this->reviewerA->id]])
            ->assertSessionHasErrors('reviewers.B');
        $this->assertSame(0, SeedReviewerAssignment::count());

        $this->sendToReviewers($application);
        $this->assertSame(S::CONCEPT_REVIEW, $application->fresh()->status);

        // Staff are told the two outcomes of a concept note, never a revision (the owner, 22 Dec 2026),
        // and when the reviewers are due: the end of their 48 hours.
        $due = $application->fresh()->conceptReviewsDue();
        $this->assertNotNull($due);
        $this->actingAs($this->pi)->get(route('seed.applications.show', $application))->assertOk()
            ->assertSee('Reviews due')->assertSee($due->format('j M Y'))
            ->assertSee('What GMU can decide')->assertSee('Not shortlisted')->assertDontSee('You answer the reviewers and send it again.');
        $this->actingAs($this->pi)->get(route('seed.calls.show', $this->call))->assertOk()
            ->assertSee('A concept note is shortlisted or not')->assertSee('Two reviewers mark it')->assertDontSee('Reviewers score it');

        // GMU's decision is locked until both are in. A concept note is then shortlisted or not, never sent back (the owner, 22 Dec 2026).
        $this->review($this->reviewerA, $application, 'accept');
        $this->actingAs($this->gmu)->post(route('seed.submissions.decide', $application), ['decision' => 'advance'])->assertSessionHasErrors('decision');
        $this->review($this->reviewerB, $application, 'revise');
        $this->assertSame(S::CONCEPT_REVIEW, $application->fresh()->status);
        $this->assertNull($application->fresh()->conceptReviewsDue());
        $this->actingAs($this->pi)->get(route('seed.applications.show', $application))->assertOk()->assertSee('Both reviews are in. GMU tells every applicant the result at the same time');
        $this->actingAs($this->gmu)->post(route('seed.submissions.decide', $application), ['decision' => 'revise', 'decision_note' => 'Name a framework.'])
            ->assertSessionHasErrors('decision');
        $this->assertSame(S::CONCEPT_REVIEW, $application->fresh()->status);
        $this->actingAs($this->gmu)->post(route('seed.submissions.decide', $application), ['decision' => 'advance', 'decision_note' => 'Name a framework in the full proposal.'])->assertSessionHasNoErrors();
        app(\App\Services\SeedGrant\Workflow::class)->releaseResult($application->fresh());
        $this->assertSame(S::SHORTLISTED, $application->fresh()->status);

        // The applicant sees the feedback by letter, never the reviewers' names or the note to GMU.
        $this->actingAs($this->pi)->get(route('seed.applications.show', $application))
            ->assertOk()->assertSee('Reviewer A')->assertSee('Name a framework in the full proposal.')
            ->assertDontSee('Peter Mboya')->assertDontSee('Sara Kimaro')->assertDontSee('Only for GMU.');

        // Full proposal: documents are required.
        $this->actingAs($this->pi)->post(route('seed.applications.submit', $application), $this->proposalForm())
            ->assertSessionHasErrors(['document_mentor_letter', 'document_cv']);
        foreach (['mentor_letter', 'cv'] as $kind) {
            $this->actingAs($this->pi)->post(route('seed.applications.documents.store', $application), [
                'kind' => $kind, 'file' => UploadedFile::fake()->create("{$kind}.pdf", 100, 'application/pdf'),
            ])->assertSessionHasNoErrors();
        }
        $this->actingAs($this->pi)->post(route('seed.applications.submit', $application), $this->proposalForm())->assertSessionHasNoErrors();
        $application->refresh();
        $this->assertSame(S::PROPOSAL_SUBMITTED, $application->status);
        $this->assertSame(8_450_000, $application->budgetTotal('proposal'));

        // Scored review. Below the science floor it cannot be recommended.
        $this->sendToReviewers($application);
        $this->review($this->reviewerA, $application, 'accept', ['science' => 12] + $this->goodScores());
        $this->review($this->reviewerB, $application, 'accept', ['science' => 12] + $this->goodScores());
        $this->actingAs($this->gmu)->post(route('seed.submissions.decide', $application), ['decision' => 'advance'])->assertSessionHasErrors('decision');
        $this->actingAs($this->gmu)->post(route('seed.submissions.decide', $application), ['decision' => 'revise', 'decision_note' => 'Strengthen methods.'])->assertSessionHasNoErrors();
        $this->actingAs($this->pi)->post(route('seed.applications.submit', $application), $this->proposalForm() + ['response' => 'Methods expanded.'])->assertSessionHasNoErrors();
        $this->review($this->reviewerA, $application, 'accept', $this->goodScores());
        $this->review($this->reviewerB, $application, 'accept', ['science' => 20] + $this->goodScores());
        $means = $application->fresh()->load('rounds.reviews')->meanScores();
        $this->assertEqualsWithDelta(83.8, $means['total'], 0.001);   // (84.5 + 83) / 2
        $this->assertEqualsWithDelta(20.8, $means['science'], 0.001);
        $this->actingAs($this->gmu)->post(route('seed.submissions.decide', $application), ['decision' => 'advance'])->assertSessionHasNoErrors();
        $this->assertSame(S::RECOMMENDED, $application->fresh()->status);

        // Approval: GMU (from the ranking), then the DRCP, then the DG with a condition.
        $this->actingAs($this->gmu)->get(route('seed.ranking'))->assertOk()->assertSee($application->title);
        $this->actingAs($this->gmu)->post(route('seed.ranking.send'), ['ids' => [$application->id]])->assertSessionHasNoErrors();
        $this->assertSame(S::WITH_DRCP, $application->fresh()->status);

        $drcp = User::whereHas('role', fn ($q) => $q->where('name', 'drcp'))->first();
        $dg = User::whereHas('role', fn ($q) => $q->where('name', 'dg'))->first();
        $this->actingAs($dg)->post(route('seed.approvals.decide', $application), ['decision' => 'approved'])->assertSessionHasErrors('status');
        $this->actingAs($drcp)->post(route('seed.approvals.decide', $application), ['decision' => 'approved'])->assertSessionHasNoErrors();
        $this->actingAs($dg)->post(route('seed.approvals.decide', $application), ['decision' => 'conditions'])->assertSessionHasErrors('note');
        $this->actingAs($dg)->post(route('seed.approvals.decide', $application), ['decision' => 'conditions', 'note' => 'Ethics approval before data collection.'])
            ->assertSessionHasNoErrors();
        $application->refresh();
        $this->assertSame(S::APPROVED, $application->status);
        $this->assertSame(8_450_000, $application->approved_amount);

        // Agreement: issued, accepted online with all three confirmations, signed copy uploaded.
        $this->actingAs($this->gmu)->post(route('seed.submissions.issue-agreement', $application))->assertRedirect();
        $this->actingAs($this->pi)->get(route('seed.applications.agreement', $application))
            ->assertOk()->assertSee('TZS 8,450,000')->assertSee('Ethics approval before data collection.')->assertSee('12 months from');

        // The open call's study length can still change; the issued agreement keeps its 12 months.
        $this->actingAs($this->gmu)->get(route('seed.calls.edit', $this->call))->assertOk()
            ->assertSee('Grant agreements already issued keep the length they were issued with.');
        $this->actingAs($this->gmu)->put(route('seed.calls.update', $this->call), [
            'title' => $this->call->title, 'code' => '2627', 'fiscal_year' => '2026/27', 'min_amount' => 1, 'max_amount' => 99_000_000,
            'duration_months' => 18, 'equipment_cap_percent' => 20, 'status' => 'open',
        ])->assertSessionHasNoErrors();
        $this->call->refresh();
        $this->assertSame(18, $this->call->duration_months);
        $this->assertSame(2_000_000, $this->call->min_amount, 'The award range stays locked.');
        $this->actingAs($this->pi)->get(route('seed.calls.show', $this->call))->assertOk()->assertSee('18 months');
        $this->actingAs($this->pi)->get(route('seed.applications.agreement', $application))->assertOk()
            ->assertSee('12 months from')->assertDontSee('18 months from');

        $this->actingAs($this->pi)->post(route('seed.applications.agreement.accept', $application), ['read' => '1'])->assertSessionHasErrors(['ethics', 'reporting']);
        $this->actingAs($this->pi)->post(route('seed.applications.agreement.accept', $application), ['read' => '1', 'ethics' => '1', 'reporting' => '1'])
            ->assertSessionHasNoErrors();
        $this->actingAs($this->gmu)->post(route('seed.submissions.signed-agreement', $application), [
            'file' => UploadedFile::fake()->create('signed.pdf', 200, 'application/pdf'),
        ])->assertSessionHasNoErrors();
        $this->assertSame(S::AWARDED, $application->fresh()->status);

        // Everyone involved was told along the way.
        $this->assertGreaterThan(5, $this->pi->notifications()->count());
    }

    public function test_only_staff_under_five_years_service_can_lead_an_application(): void
    {
        $senior = $this->user('pi', ['employment_type' => 'permanent', 'first_appointment_date' => now()->subYears(6)]);

        $this->actingAs($senior)->post(route('seed.apply'))->assertSessionHasErrors('eligibility');
        $this->assertSame(0, SeedApplication::count());
    }

    public function test_one_application_per_lead_applicant(): void
    {
        $this->actingAs($this->pi)->post(route('seed.apply'));
        $this->actingAs($this->pi)->post(route('seed.apply'));

        $this->assertSame(1, SeedApplication::count());
    }

    public function test_the_concept_budget_must_fall_in_the_award_range(): void
    {
        $this->actingAs($this->pi)->post(route('seed.apply'));
        $application = SeedApplication::first();

        $this->actingAs($this->pi)->post(route('seed.applications.submit', $application),
            $this->conceptForm(['budget' => [['item' => 'Everything', 'amount' => '12000000'], ['item' => '', 'amount' => '']]]))
            ->assertSessionHasErrors('budget');
    }

    public function test_equipment_over_the_cap_blocks_the_full_proposal(): void
    {
        $application = $this->applyAndSubmitConcept();
        $application->forceFill(['status' => S::SHORTLISTED])->save();

        $this->actingAs($this->pi)->post(route('seed.applications.submit', $application), $this->proposalForm([
            ['category' => 'equipment', 'item' => 'Analyser', 'q1' => '3000000', 'q2' => '0', 'q3' => '0', 'q4' => '0'],
            ['category' => 'research', 'item' => 'Fieldwork', 'q1' => '2000000', 'q2' => '1000000', 'q3' => '0', 'q4' => '0'],
        ]))->assertSessionHasErrors('budget_equipment');
    }

    public function test_applications_are_private_to_the_applicant_and_gmu(): void
    {
        $application = $this->applyAndSubmitConcept();
        $other = $this->user('pi');

        $this->actingAs($other)->get(route('seed.applications.show', $application))->assertForbidden();
        $this->actingAs($other)->get(route('seed.submissions.index'))->assertForbidden();
        $this->actingAs($this->pi)->get(route('seed.submissions.show', $application))->assertForbidden();
        $this->actingAs($this->pi)->post(route('seed.submissions.screen', $application), ['result' => 'eligible', 'checks' => self::YES])->assertForbidden();
        $this->actingAs($this->gmu)->get(route('seed.submissions.show', $application))->assertOk()->assertSee($application->title);

        // The DRCP and DG only see applications that have reached them.
        $drcp = User::whereHas('role', fn ($q) => $q->where('name', 'drcp'))->first();
        $this->actingAs($drcp)->get(route('seed.applications.show', $application))->assertForbidden();
    }

    public function test_a_concept_reviewer_reads_the_note_blind_with_no_declaration(): void
    {
        $application = $this->applyAndSubmitConcept();
        $this->actingAs($this->gmu)->post(route('seed.submissions.screen', $application), ['result' => 'eligible', 'checks' => self::YES]);
        $this->sendToReviewers($application);
        $assignment = SeedReviewerAssignment::where('reviewer_id', $this->reviewerA->id)->firstOrFail();
        $this->assertSame('none', $assignment->coi_status);
        $this->assertNull($assignment->opened_at);

        // Double-blind: the study, but not the applicant, centre, mentor or team.
        $this->actingAs($this->reviewerA)->get(route('seed.reviews.show', $assignment))
            ->assertOk()->assertDontSee('Declare your interests')->assertSee($this->words(60))
            ->assertDontSee('Neema Mushi')->assertDontSee('Joseph Kweka')->assertDontSee('Halima Said')->assertDontSee('Mwanza Centre')
            ->assertSee('I can’t review this', false);
        $this->assertNotNull($assignment->fresh()->opened_at);

        $stranger = $this->user('research_scientist', ['is_reviewer' => true]);
        $this->actingAs($stranger)->get(route('seed.reviews.show', $assignment))->assertForbidden();
    }

    public function test_concept_notes_never_take_reviewers_one_at_a_time(): void
    {
        $application = $this->applyAndSubmitConcept();
        $workflow = app(\App\Services\SeedGrant\Workflow::class);
        $workflow->screen($application, $this->gmu, [], 'eligible', null);

        $this->actingAs($this->gmu)->post(route('seed.submissions.assign', $application), ['reviewer_id' => $this->reviewerA->id])
            ->assertSessionHasErrors('reviewer_id');
        $this->actingAs($this->gmu)->post(route('seed.submissions.start-review', $application))->assertSessionHasErrors('status');
        $this->assertSame(0, SeedReviewerAssignment::count());
    }

    // ── NIMR's Stage One form ──────────────────────────────────────────────

    public function test_the_concept_note_follows_the_nimr_stage_one_form(): void
    {
        $this->actingAs($this->pi)->post(route('seed.apply'));
        $application = SeedApplication::firstOrFail();

        // The form's ten questions, in order, with its own word limits.
        $this->assertSame(['problem', 'objectives', 'approach', 'methodology', 'outcomes', 'stakeholders', 'innovation', 'ip', 'feasibility', 'outputs', 'workplan'],
            array_keys(S::CONCEPT_SECTIONS));
        $this->assertSame([250, 150, 200, 300, 200, 150, 100, 100, 150, 150],
            array_slice(array_column(S::CONCEPT_SECTIONS, 2), 0, 10));

        $this->actingAs($this->pi)->get(route('seed.applications.edit', $application))->assertOk()
            // The call document's letters and numbers sit in a badge beside each heading.
            ->assertSeeInOrder(['>A<', 'Applicant and project information', '>1<', 'Research problem and justification',
                '>8<', 'Intellectual property and commercialisation potential', '>E<', 'Applicant declaration'], false)
            ->assertSee('Proposed co-investigators or collaborators')->assertSee(S::DECLARATIONS['stage_two']);

        // Every declaration, both tick-boxes, a short title and a description for "yes".
        $form = $this->conceptForm([
            'title' => trim(str_repeat('word ', 30)),
            'choices' => ['innovation' => 'yes', 'ip' => null],
            'sections' => ['innovation' => ''],
        ]);
        $form['declarations'] = ['accurate'];
        $this->actingAs($this->pi)->post(route('seed.applications.submit', $application), $form)
            ->assertSessionHasErrors(['title', 'declarations', 'choices.ip', 'concept.innovation']);
        $this->assertSame(S::DRAFT, $application->fresh()->status);
    }

    public function test_answering_no_to_questions_seven_and_eight_needs_no_description(): void
    {
        $this->actingAs($this->pi)->post(route('seed.apply'));
        $application = SeedApplication::firstOrFail();

        $this->actingAs($this->pi)->post(route('seed.applications.submit', $application), $this->conceptForm([
            'choices' => ['innovation' => 'no', 'ip' => 'not_sure'],
            'sections' => ['innovation' => 'left over from an earlier draft', 'ip' => ''],
        ]))->assertSessionHasNoErrors();

        $application->refresh();
        $this->assertSame(S::SUBMITTED, $application->status);
        $this->assertSame('', $application->sectionText('concept', 'innovation'), 'Text under a "No" is dropped.');
        $this->assertSame('not_sure', $application->choice('ip'));
        $this->assertTrue($application->declared_no_prior_large_grant);

        $this->actingAs($this->gmu)->get(route('seed.submissions.show', ['application' => $application, 'step' => 0]))
            ->assertOk()->assertSee('Not sure')->assertSee('Dr Halima Said')->assertSee('district hospital'); // each co-investigator on their own card
    }

    // ── Email, screening returns and who may review ────────────────────────

    public function test_seed_grant_notices_are_also_emailed_with_a_link(): void
    {
        \Illuminate\Support\Facades\Mail::fake();

        $application = $this->applyAndSubmitConcept();
        \Illuminate\Support\Facades\Mail::assertSent(\App\Mail\SeedGrantNotice::class,
            fn ($mail) => $mail->hasTo($this->gmu->email) && str_contains($mail->actionUrl, '/seed-grant/submissions/' . $application->id));

        $this->actingAs($this->gmu)->post(route('seed.submissions.screen', $application), ['result' => 'eligible', 'checks' => self::YES]);
        \Illuminate\Support\Facades\Mail::assertSent(\App\Mail\SeedGrantNotice::class,
            fn ($mail) => $mail->hasTo($this->pi->email) && $mail->headline === 'Your concept note passed screening'
                && str_contains($mail->actionUrl, '/seed-grant/applications/' . $application->id));
    }

    public function test_a_mail_failure_does_not_stop_the_step(): void
    {
        \Illuminate\Support\Facades\Mail::shouldReceive('to')->andThrow(new \RuntimeException('SMTP down'));

        $application = $this->applyAndSubmitConcept();

        $this->assertSame(S::SUBMITTED, $application->status);
        $this->assertSame(1, $this->gmu->notifications()->where('type', 'seed_submitted')->count());
    }

    public function test_gmu_can_return_a_concept_note_for_correction(): void
    {
        $application = $this->applyAndSubmitConcept();

        $this->actingAs($this->gmu)->post(route('seed.submissions.screen', $application), ['result' => 'return', 'checks' => self::YES, 'sections' => ['A']])
            ->assertSessionHasErrors('screening_note');
        $this->actingAs($this->gmu)->post(route('seed.submissions.screen', $application), ['result' => 'return', 'checks' => self::YES, 'sections' => ['A'], 'note' => 'Your mentor must be NIMR staff.'])
            ->assertSessionHasNoErrors();

        $application->refresh();
        $this->assertSame(S::DRAFT, $application->status);
        $this->actingAs($this->pi)->get(route('seed.applications.edit', $application))->assertOk()
            ->assertSee('GMU returned your concept note for correction')->assertSee('Your mentor must be NIMR staff.')
            ->assertSee(S::RETURNED_LABEL)->assertDontSee(S::STATUS_LABELS[S::DRAFT])->assertDontSee('Not submitted yet');
        // Its own page says the same, with no date once that has passed.
        $this->actingAs($this->pi)->get(route('seed.applications.show', $application))->assertOk()
            ->assertSee('GMU returned your concept note for correction')->assertSee('Your mentor must be NIMR staff.')
            ->assertSee('Make the change and submit it again.')->assertDontSee('Not submitted yet');
        $this->assertSame('warn', $application->statusTone());

        // A returned note may come back even after the deadline has passed.
        $this->call->update(['concept_deadline' => now()->subDay()]);
        $this->assertFalse($application->fresh()->submissionClosed());
        $this->actingAs($this->pi)->get(route('seed.applications.edit', $application))->assertOk();
        $this->actingAs($this->pi)->post(route('seed.applications.submit', $application), $this->conceptForm())->assertSessionHasNoErrors();
        $this->assertSame(S::SUBMITTED, $application->fresh()->status);
        $this->assertSame(1, $this->gmu->notifications()->where('title', 'like', 'Corrected concept note%')->count());
    }

    public function test_every_screening_and_the_first_submission_date_are_kept(): void
    {
        $application = $this->applyAndSubmitConcept();
        $firstSent = $application->concept_submitted_at->format('Y-m-d H:i:s');

        // Returned twice, corrected twice, then found eligible.
        foreach (['Name your mentor’s NIMR centre.', 'The budget summary is missing.'] as $note) {
            $this->travel(1)->days();
            $this->actingAs($this->gmu)->post(route('seed.submissions.screen', $application), ['result' => 'return', 'note' => $note, 'checks' => ['mentor' => '0'] + self::YES, 'reasons' => ['mentor' => 'Not shown.'], 'sections' => ['A']])
                ->assertSessionHasNoErrors();
            $this->travel(1)->days();
            $this->actingAs($this->pi)->post(route('seed.applications.submit', $application), $this->conceptForm())->assertSessionHasNoErrors();
        }
        $this->actingAs($this->gmu)->post(route('seed.submissions.screen', $application), ['result' => 'eligible', 'checks' => self::YES])->assertSessionHasNoErrors();

        $application->refresh();
        $this->assertSame(S::SCREENED, $application->status);
        $this->assertSame(['return', 'return', 'eligible'], $application->screenings->pluck('result')->all());
        $this->assertSame($firstSent, $application->screenings->first()->submitted_at->format('Y-m-d H:i:s'));
        $this->assertSame($firstSent, $application->firstConceptSubmittedAt()->format('Y-m-d H:i:s'));
        $this->assertSame(['mentor'], $application->screenings->first()->unticked());

        $this->actingAs($this->gmu)->get(route('seed.submissions.show', [$application, 'step' => 'history']))->assertOk()
            ->assertSee('Name your mentor’s NIMR centre.')->assertSee('The budget summary is missing.')
            ->assertSee('Corrected concept note resubmitted')->assertSee('not ticked: mentor')
            // History keeps the first submission as its own dated event.
            ->assertSee('Concept note submitted')->assertSee($application->screenings->first()->submitted_at->format('j M Y H:i'));
    }

    public function test_screening_checks_eligibility_against_the_applications_own_call(): void
    {
        // The applicant has served 3 years: fine under this call's 5-year limit (the default).
        $application = $this->applyAndSubmitConcept();

        // A newer call with a 2-year limit opens; it must not change this screening.
        SeedCall::create([
            'title' => 'A later call', 'code' => '2728', 'fiscal_year' => '2027/28',
            'min_amount' => 2_000_000, 'max_amount' => 10_000_000, 'envelope' => 50_000_000, 'duration_months' => 12,
            'status' => 'open', 'config' => ['service_limit' => ['on' => true, 'years' => 2]],
        ]);

        $this->actingAs($this->gmu)->get(route('seed.submissions.show', $application))->assertOk()
            ->assertViewHas('facts', fn (array $facts) => $facts['service']['ok'] === true);
        $this->actingAs($this->gmu)->post(route('seed.submissions.screen', $application), ['result' => 'eligible', 'checks' => self::YES])
            ->assertSessionHasNoErrors();
        $this->assertSame(S::SCREENED, $application->fresh()->status);
    }

    public function test_the_closing_date_counts_down_to_the_end_of_that_day(): void
    {
        $this->call->update(['concept_deadline' => '2026-11-30']);
        $this->travelTo(Carbon::parse('2026-11-28 21:00', 'Africa/Dar_es_Salaam'));

        // Two days, three hours to the end of 30 Nov in Dar es Salaam (less the last second), as a timer.
        foreach ([route('seed.calls.show', $this->call), route('seed.calls.index')] as $page) {
            $this->actingAs($this->pi)->get($page)->assertOk()->assertSee('02:02:59:59');
            $this->actingAs($this->gmu)->get($page)->assertOk()->assertSee('02:02:59:59');
        }
        $this->actingAs($this->pi)->get(route('my-grants'))->assertOk()->assertSee('02:02:59:59');

        // With a draft, "Needs you" counts down too; inside the last day the days drop off.
        $this->actingAs($this->pi)->post(route('seed.apply'))->assertRedirect();
        $this->travelTo(Carbon::parse('2026-11-30 13:00', 'Africa/Dar_es_Salaam'));
        $this->actingAs($this->pi)->get(route('my-grants'))->assertOk()->assertSee('Needs you')->assertSee('10:59:59');

        // Once it has closed, no countdown is shown.
        $this->travelTo(Carbon::parse('2026-12-01 08:00', 'Africa/Dar_es_Salaam'));
        $this->actingAs($this->gmu)->get(route('seed.calls.index'))->assertOk()->assertDontSee('x-data="countdown', false);
    }

    public function test_gmu_can_reopen_concept_notes_for_latecomers_for_a_few_minutes(): void
    {
        $this->call->update(['concept_deadline' => '2026-11-30']);
        $this->travelTo(Carbon::parse('2026-11-30 22:00', 'Africa/Dar_es_Salaam'));
        $this->actingAs($this->pi)->post(route('seed.apply'))->assertRedirect();
        $application = SeedApplication::firstOrFail();

        // Before the deadline there is nothing to reopen, and the call's card offers no switch.
        $this->actingAs($this->gmu)->post(route('seed.calls.reopen', $this->call), ['minutes' => 30])->assertSessionHasErrors('minutes');
        $this->actingAs($this->gmu)->get(route('seed.calls.index'))->assertOk()->assertDontSee('Reopen concept notes');

        // The next morning the draft is locked; GMU sees the switch.
        $this->travelTo(Carbon::parse('2026-12-01 09:00', 'Africa/Dar_es_Salaam'));
        $this->assertTrue($application->fresh()->submissionClosed());
        $this->actingAs($this->gmu)->get(route('seed.calls.index'))->assertOk()->assertSee('Reopen concept notes')->assertSee('For 30 minutes');

        // Staff cannot press it, and GMU can choose only the offered lengths.
        $this->actingAs($this->pi)->post(route('seed.calls.reopen', $this->call), ['minutes' => 30])->assertForbidden();
        $this->actingAs($this->gmu)->post(route('seed.calls.reopen', $this->call), ['minutes' => 600])->assertSessionHasErrors('minutes');

        $this->actingAs($this->gmu)->post(route('seed.calls.reopen', $this->call), ['minutes' => 30])
            ->assertSessionHas('success', fn ($m) => str_contains($m, 'until 09:30') && str_contains($m, '1 person'));
        $this->assertTrue($this->call->fresh()->acceptingConceptNotes());
        $this->assertFalse($application->fresh()->submissionClosed());
        $this->assertDatabaseHas('gmu_notifications', ['user_id' => $this->pi->id, 'type' => 'seed_reopened', 'title' => 'Concept notes reopened until 09:30 today']);
        $this->actingAs($this->gmu)->get(route('seed.calls.index'))->assertSee('Open · reopened until 09:30')->assertSee('Close concept notes now');
        $this->actingAs($this->gmu)->get(route('seed.calls.show', $this->call))->assertSee('Reopened until 09:30')->assertDontSee('Close concept notes now');
        $this->actingAs($this->pi)->get(route('seed.applications.edit', $application))->assertOk()
            ->assertSee('GMU has reopened concept notes until 09:30 today');

        // The latecomer submits within the window.
        $this->travelTo(Carbon::parse('2026-12-01 09:20', 'Africa/Dar_es_Salaam'));
        $this->actingAs($this->pi)->post(route('seed.applications.submit', $application), $this->conceptForm())->assertSessionHasNoErrors();
        $this->assertSame(S::SUBMITTED, $application->fresh()->status);

        // At 09:30 it closes by itself: no new concept note can start.
        $this->travelTo(Carbon::parse('2026-12-01 09:31', 'Africa/Dar_es_Salaam'));
        $this->assertFalse($this->call->fresh()->acceptingConceptNotes());
        $this->actingAs($this->gmu)->get(route('seed.calls.index'))->assertSee('Reopen concept notes')->assertDontSee('Close concept notes now');

        // GMU can also close a window before its time is up; the change is in the audit trail.
        $this->actingAs($this->gmu)->post(route('seed.calls.reopen', $this->call), ['minutes' => 15])->assertSessionHasNoErrors();
        $this->actingAs($this->gmu)->delete(route('seed.calls.close-late', $this->call))->assertSessionHas('success');
        $this->assertFalse($this->call->fresh()->acceptingConceptNotes());
        $this->assertDatabaseHas('activity_logs', ['model_type' => SeedCall::class, 'model_id' => $this->call->id, 'action' => 'updated']);
    }

    public function test_deadlines_close_at_the_end_of_the_day_in_dar_es_salaam(): void
    {
        $this->assertSame('Africa/Dar_es_Salaam', config('app.timezone'));
        $this->call->update(['concept_deadline' => '2026-11-30']);
        $eat = fn (string $at) => Carbon::parse($at, 'Africa/Dar_es_Salaam');

        // 23:30 in Dar es Salaam on the deadline day: still open.
        $this->travelTo($eat('2026-11-30 23:30'));
        $this->assertTrue($this->call->fresh()->acceptingConceptNotes());

        // 00:30 the next morning in Dar es Salaam (still 30 Nov in UTC): closed.
        $this->travelTo($eat('2026-12-01 00:30'));
        $this->assertFalse($this->call->fresh()->acceptingConceptNotes());
    }

    public function test_a_draft_locks_once_the_concept_note_deadline_has_passed(): void
    {
        $this->call->update(['concept_deadline' => '2026-11-30']);
        $this->travelTo(Carbon::parse('2026-11-30 22:00', 'Africa/Dar_es_Salaam'));
        $this->actingAs($this->pi)->post(route('seed.apply'))->assertRedirect();
        $application = SeedApplication::firstOrFail();
        $this->actingAs($this->pi)->get(route('seed.applications.edit', $application))->assertOk();
        $this->actingAs($this->pi)->put(route('seed.applications.update', $application), ['title' => 'Saved in time'])->assertRedirect(route('seed.applications.edit', $application));

        // The next morning in Dar es Salaam: the form is shut, and every way in says why.
        $this->travelTo(Carbon::parse('2026-12-01 00:30', 'Africa/Dar_es_Salaam'));
        $application->refresh();
        $this->assertTrue($application->submissionClosed());

        $this->actingAs($this->pi)->get(route('seed.applications.edit', $application))
            ->assertRedirect(route('seed.applications.show', $application))
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'The concept note deadline has passed'));
        $this->actingAs($this->pi)->put(route('seed.applications.update', $application), ['title' => 'Too late'])
            ->assertRedirect(route('seed.applications.show', $application));
        $this->actingAs($this->pi)->post(route('seed.applications.submit', $application), $this->conceptForm())
            ->assertRedirect(route('seed.applications.show', $application));

        $application->refresh();
        $this->assertSame('Saved in time', $application->title);
        $this->assertSame(S::DRAFT, $application->status);
        $this->assertFalse($this->pi->can('update', $application));

        // Their page says so, with nothing to press, and the dashboard no longer asks them to write.
        $this->actingAs($this->pi)->get(route('seed.applications.show', $application))->assertOk()
            ->assertSee('The concept note deadline has passed')->assertSee('end of 30 Nov 2026')
            ->assertDontSee('Continue writing');
        // The dashboard says they missed it, not that nothing needs them, and promises no shortlist.
        $this->actingAs($this->pi)->get(route('my-grants'))->assertOk()
            ->assertDontSee('Continue writing')->assertDontSee('Send it now')
            ->assertSee('wasn’t submitted before the deadline, 30 Nov 2026', false)
            ->assertSee('Deadline passed 30 Nov')->assertSee('No open applications')
            ->assertDontSee('Nothing needs you right now')->assertDontSee('if shortlisted');
        // The call is over for them: grey on the calls page and the call page.
        $this->actingAs($this->pi)->get(route('seed.calls.index'))->assertOk()->assertSee('tint-closed');
        $this->actingAs($this->pi)->get(route('seed.calls.show', $this->call))->assertOk()->assertSee('tint-closed');
        $this->actingAs($this->pi)->get(route('seed.mine'))->assertRedirect(route('seed.applications.show', $application));
    }

    public function test_a_shortlisted_application_locks_once_the_full_proposal_deadline_has_passed(): void
    {
        $application = $this->applyAndSubmitConcept();
        $application->forceFill(['status' => S::SHORTLISTED])->save();
        $this->call->update(['proposal_deadline' => now()->subDay()]);
        $application->refresh();

        $this->assertTrue($application->submissionClosed());
        $this->actingAs($this->pi)->get(route('seed.applications.edit', $application))
            ->assertRedirect(route('seed.applications.show', $application))
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'The full proposal deadline has passed'));
        $this->actingAs($this->pi)->post(route('seed.applications.submit', $application), $this->proposalForm())
            ->assertRedirect(route('seed.applications.show', $application));
        $this->assertSame(S::SHORTLISTED, $application->fresh()->status);

        $this->actingAs($this->pi)->get(route('seed.applications.show', $application))->assertOk()
            ->assertSee('The full proposal deadline has passed')->assertDontSee('Write your full proposal');

        // Before the deadline it is open as usual.
        $this->call->update(['proposal_deadline' => now()->addWeek()]);
        $this->assertFalse($application->fresh()->submissionClosed());
        $this->actingAs($this->pi)->get(route('seed.applications.edit', $application))->assertOk();
    }

    public function test_a_review_is_overdue_only_after_its_due_date_has_ended(): void
    {
        $round = new SeedReviewRound(['due_at' => '2026-11-30']);

        $this->travelTo(Carbon::parse('2026-11-30 09:00', 'Africa/Dar_es_Salaam'));
        $this->assertFalse($round->isOverdue(), 'Reviews due today are not late yet.');

        $this->travelTo(Carbon::parse('2026-12-01 08:00', 'Africa/Dar_es_Salaam'));
        $this->assertTrue($round->isOverdue());

        $round->decision = 'advance';
        $this->assertFalse($round->isOverdue(), 'A decided round is never overdue.');
    }

    public function test_the_applicant_sees_a_missed_response_date_as_late_never_as_today(): void
    {
        // Only a full proposal's revision has a response date; a concept note's has none.
        $this->travelTo(Carbon::parse('2026-12-01 09:00', 'Africa/Dar_es_Salaam'));
        $application = $this->applyAndSubmitConcept();
        $application->forceFill(['status' => S::PROPOSAL_REVISION, 'proposal_submitted_at' => now()])->save();
        $application->rounds()->create(['stage' => 'proposal', 'number' => 1, 'due_at' => '2026-11-28',
            'decision' => 'revise', 'decision_note' => 'Name a framework.', 'response_due_at' => '2026-12-10',
            'decided_by' => $this->gmu->id, 'decided_at' => now()]);

        // On the due day itself the response is not late yet.
        $this->travelTo(Carbon::parse('2026-12-10 16:00', 'Africa/Dar_es_Salaam'));
        $this->actingAs($this->pi)->get(route('my-grants'))->assertOk()
            ->assertSee('Revision due')->assertSee('Today')->assertDontSee('This date has passed');

        // The day after, it says so plainly.
        $this->travelTo(Carbon::parse('2026-12-11 08:00', 'Africa/Dar_es_Salaam'));
        $this->actingAs($this->pi)->get(route('my-grants'))->assertOk()
            ->assertSee('Late')->assertSee('This date has passed');
    }

    /** Saving while answering the reviewers used to throw the typed answer away (22 Dec 2026). */
    public function test_an_unsent_response_is_kept_when_saved_and_only_the_applicant_sees_it(): void
    {
        $application = $this->applyAndSubmitConcept();
        $application->forceFill(['status' => S::PROPOSAL_REVISION, 'proposal' => ['x' => ''], 'proposal_submitted_at' => now()])->save();
        $round = $application->rounds()->create(['stage' => 'proposal', 'number' => 1, 'decision' => 'revise', 'decision_note' => 'Name a framework.',
            'response_due_at' => now()->addWeek(), 'decided_by' => $this->gmu->id, 'decided_at' => now()]);

        $this->actingAs($this->pi)->get(route('seed.applications.edit', $application))->assertOk()->assertSee('Write your response to the reviewers.');
        $this->actingAs($this->pi)->put(route('seed.applications.update', $application), ['response' => 'We now name RE-AIM.'])->assertSessionHasNoErrors();
        $this->assertSame('We now name RE-AIM.', $round->fresh()->response);
        $this->assertNull($round->fresh()->responded_at);
        $this->actingAs($this->pi)->get(route('seed.applications.edit', $application))->assertOk()->assertSee('We now name RE-AIM.')->assertDontSee('Write your response to the reviewers.');
        $this->actingAs($this->pi)->get(route('seed.applications.show', $application))->assertOk()->assertDontSee('We now name RE-AIM.');
        $this->actingAs($this->gmu)->get(route('seed.submissions.show', $application))->assertOk()->assertDontSee('We now name RE-AIM.');
        $this->assertSame(S::PROPOSAL_REVISION, $application->fresh()->status);
    }

    public function test_check_and_submit_saves_first_and_the_list_of_sections_agrees_with_the_check(): void
    {
        $application = app(\App\Services\SeedGrant\Workflow::class)->start($this->pi, $this->call);
        // Saved with "Check and submit": what was on screen is kept, and the check opens on the way back.
        $this->actingAs($this->pi)->put(route('seed.applications.update', $application), ['title' => 'A short title', 'check' => '1'])
            ->assertRedirect(route('seed.applications.edit', [$application, 'check' => 1]));
        $page = $this->actingAs($this->pi)->get(route('seed.applications.edit', [$application, 'check' => 1]))->assertOk()
            ->assertSee('check: true', false)->assertSee('Almost there')->assertSee('Add your budget.')->assertSee('href="#budget"', false);
        $this->assertStringContainsString('1 of 15 done', preg_replace('/\s+/', ' ', $page->getContent()));

        // A budget outside the range is a gap in the check, so it is not ticked in the list either.
        $this->actingAs($this->pi)->put(route('seed.applications.update', $application), ['title' => 'A short title', 'budget' => [['item' => 'Travel', 'amount' => '10']]]);
        $this->actingAs($this->pi)->get(route('seed.applications.edit', $application))->assertOk()->assertSee('1 of 15 done');
    }

    public function test_applicants_in_the_call_and_the_approvers_cannot_review(): void
    {
        $application = $this->applyAndSubmitConcept();
        $this->actingAs($this->gmu)->post(route('seed.submissions.screen', $application), ['result' => 'eligible', 'checks' => self::YES]);

        // Even holding the Reviewer role, they are never picked.
        $rival = $this->user('pi', ['name' => 'Rival Applicant', 'employment_type' => 'contract', 'first_appointment_date' => now()->subYear(), 'is_reviewer' => true]);
        $this->actingAs($rival)->post(route('seed.apply'))->assertRedirect();
        $dg = User::whereHas('role', fn ($q) => $q->where('name', 'dg'))->first();
        $dg->update(['name' => 'Prof Director Generalname', 'is_reviewer' => true]);   // a fixed, unmistakable name

        foreach ([$rival, $dg, $this->pi] as $who) {
            $this->actingAs($this->gmu)->post(route('seed.submissions.send-to-reviewers', $application), ['reviewers' => ['A' => $who->id, 'B' => $this->reviewerB->id]])
                ->assertSessionHasErrors('reviewers.A');
        }
        // Only people with the Reviewer role are listed.
        $this->user('research_scientist', ['name' => 'Plain Staffmember']);
        $this->assertSame(0, SeedReviewerAssignment::count());

        // The refusal names them once (the flashed error); after that the picker never lists them.
        $this->actingAs($this->gmu)->get(route('seed.submissions.show', $application))->assertOk();
        $this->actingAs($this->gmu)->get(route('seed.submissions.show', $application))->assertOk()
            ->assertSee($this->reviewerA->name)->assertDontSee('Rival Applicant')->assertDontSee('Prof Director Generalname')->assertDontSee('Plain Staffmember');
    }

    public function test_each_role_lands_on_its_own_dashboard(): void
    {
        $this->call->update(['status' => 'open']);
        $application = $this->applyAndSubmitConcept();

        $this->actingAs($this->gmu)->get(route('dashboard'))->assertOk()->assertSee('1 task waits on GMU')->assertSee($application->reference);
        $this->actingAs($this->pi)->get(route('my-grants'))->assertOk()->assertSee('Your applications')->assertSee('Needs you');

        $drcp = User::whereHas('role', fn ($q) => $q->where('name', 'drcp'))->first();
        $this->actingAs($drcp)->get(route('dashboard'))->assertRedirect(route('seed.approvals.index'));
        $this->actingAs($drcp)->get(route('seed.approvals.index'))->assertOk();
    }

    public function test_the_screening_page_shows_the_note_and_the_decision(): void
    {
        $application = $this->applyAndSubmitConcept();

        // One page per application: while it waits, it opens on the screening step.
        $this->actingAs($this->pi)->get(route('seed.submissions.show', $application))->assertForbidden();
        $this->actingAs($this->gmu)->get(route('seed.submissions.show', $application))->assertOk()
            ->assertSee($application->title)->assertSee('Concept note screening')->assertSee('1 of 1')
            // Only the decision (the owner, 15 Dec 2026): no judgement questions, no list of the portal's checks.
            ->assertDontSee('Checked by the portal')->assertDontSee('GMU’s judgement')->assertDontSee('Mentor suitable')
            ->assertDontSee('It can’t be marked eligible')
            ->assertSee('Mark eligible')->assertSee('Return to applicant')->assertSee('Close as not eligible')
            // The note, one section at a time, with every section's tab.
            ->assertSee('Applicant and mentor')->assertSee('The study')->assertSee('Budget')->assertSee('Declaration');

        // The old screening address still works.
        $this->actingAs($this->gmu)->get(route('seed.submissions.screening', $application))
            ->assertRedirect(route('seed.submissions.show', [$application, 'step' => 1]));
        $this->actingAs($this->gmu)->get(route('seed.submissions.index'))->assertOk()
            ->assertSee(route('seed.submissions.show', $application));
    }

    public function test_eligible_needs_every_fact_met_and_no_judgement_answers(): void
    {
        $application = $this->applyAndSubmitConcept();
        $screen = fn (array $data) => $this->actingAs($this->gmu)->post(route('seed.submissions.screen', $application), $data);

        // A fact the portal finds unmet stops it: here, too long at NIMR when it was sent.
        // GMU is told so in the decision panel.
        $this->pi->update(['first_appointment_date' => now()->subYears(9)]);
        $screen(['result' => 'eligible'])->assertSessionHasErrors('result');
        $this->assertSame(S::SUBMITTED, $application->fresh()->status);
        $this->assertSame(0, $application->screenings()->count());
        $this->actingAs($this->gmu)->get(route('seed.submissions.show', $application))->assertSee('It can’t be marked eligible');

        // Closing it as not eligible needs the reason the applicant will read.
        $screen(['result' => 'ineligible'])->assertSessionHasErrors('screening_note');
        $screen(['result' => 'ineligible', 'note' => 'You have served over five years at NIMR.'])
            ->assertRedirect(route('seed.screening.queue', $this->call));
        $this->assertSame(S::INELIGIBLE, $application->fresh()->status);
        $this->assertSame(1, $this->pi->notifications()->where('title', 'Your concept note is not eligible')->count());

        // With every fact met, the decision alone is enough.
        $next = $this->applyAndSubmitConcept($this->user('pi', ['employment_type' => 'contract', 'first_appointment_date' => now()->subYear()]));
        $this->actingAs($this->gmu)->post(route('seed.submissions.screen', $next), ['result' => 'eligible'])->assertSessionHasNoErrors();
        $this->assertSame(S::SCREENED, $next->fresh()->status);
    }

    public function test_a_return_names_the_sections_to_correct_and_gmu_lands_on_the_queue(): void
    {
        $application = $this->applyAndSubmitConcept();
        $other = $this->applyAndSubmitConcept($this->user('pi', ['name' => 'Asha Mwakyusa',
            'employment_type' => 'contract', 'first_appointment_date' => now()->subYear()]));
        $screen = fn (array $data) => $this->actingAs($this->gmu)->post(route('seed.submissions.screen', $application), $data);

        $screen(['result' => 'return', 'checks' => self::YES, 'note' => 'Name your mentor’s centre.'])->assertSessionHasErrors('sections');
        $screen(['result' => 'return', 'checks' => ['mentor' => '0'] + self::YES, 'reasons' => ['mentor' => 'No centre given.'],
            'sections' => ['A', 'B4', 'Z9'], 'note' => 'Name your mentor’s centre.'])
            ->assertRedirect(route('seed.screening.queue', $this->call));

        $screening = $application->screenings()->firstOrFail();
        $this->assertSame(['A', 'B4'], $screening->sections);
        $this->assertSame(['mentor' => 'No centre given.'], $screening->reasons);
        $this->assertSame(1, $this->pi->notifications()->where('title', 'GMU has asked for changes to sections A and B4')->count());

        // GMU sees what it decided, in amber, and what is still waiting.
        $this->actingAs($this->gmu)->get(route('seed.screening.queue', $this->call))->assertOk()
            ->assertSee($application->reference . ' is returned to ' . $this->pi->name)
            ->assertSee('Screen ' . $other->reference);

        // The applicant is told which sections to correct.
        $this->actingAs($this->pi)->get(route('seed.applications.edit', $application))->assertOk()
            ->assertSee('Correct A · Applicant and mentor; B4 · Research methodology.');

        // Once nothing is waiting, the queue says so.
        $this->actingAs($this->gmu)->post(route('seed.submissions.screen', $other), ['result' => 'eligible', 'checks' => self::YES]);
        $this->actingAs($this->gmu)->get(route('seed.screening.queue', $this->call))->assertOk()
            ->assertSee('Every concept note in call 2627 is screened');
    }

    public function test_a_screened_note_keeps_its_screening_page_as_a_read_only_record(): void
    {
        $application = $this->applyAndSubmitConcept();
        $this->actingAs($this->gmu)->post(route('seed.submissions.screen', $application), ['result' => 'eligible', 'checks' => self::YES]);

        // The page now opens on concept review; the screening step stays as its record.
        $this->actingAs($this->gmu)->get(route('seed.submissions.show', $application))->assertOk()
            ->assertSee('Step 3 of 8 · Concept review')->assertSee('Send to Reviewer A and B')->assertDontSee('Checked by the portal');
        $this->actingAs($this->gmu)->get(route('seed.submissions.show', [$application, 'step' => 1]))->assertOk()
            ->assertSee('Screening record')->assertSee('Next: GMU sends it to Reviewer A and Reviewer B.')
            ->assertSee('You are looking at a step already done')->assertDontSee('Return to applicant');

        // A step not reached yet opens the current one instead, and History lists what happened.
        $this->actingAs($this->gmu)->get(route('seed.submissions.show', [$application, 'step' => 6]))->assertOk()
            ->assertSee('Step 3 of 8 · Concept review');
        $this->actingAs($this->gmu)->get(route('seed.submissions.show', [$application, 'step' => 'history']))->assertOk()
            ->assertSee('Every step, in the order it happened')->assertSee('Screened: eligible');
    }
}
