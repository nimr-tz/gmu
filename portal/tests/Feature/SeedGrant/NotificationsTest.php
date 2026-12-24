<?php

namespace Tests\Feature\SeedGrant;

use App\Mail\SeedGrantNotice;
use App\Models\GmuNotification;
use App\Models\Seed\SeedApplication;
use App\Models\Seed\SeedCall;
use App\Models\Seed\SeedReviewRound;
use App\Models\User;
use App\Services\SeedGrant\Workflow;
use App\Support\NotificationLook;
use App\Support\SeedGrant as S;
use Carbon\Carbon;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Support\BuildsGrantFixtures;
use Tests\TestCase;

/**
 * Who hears what, and when: the call opening, the daily reminders, and the
 * notifications page itself.
 */
class NotificationsTest extends TestCase
{
    use RefreshDatabase, BuildsGrantFixtures;

    private SeedCall $call;
    private User $gmu;
    private User $reviewerA;
    private User $reviewerB;

    protected function setUp(): void
    {
        parent::setUp();
        config(['gmu.external_grants' => false]);
        Mail::fake();

        $this->travelTo($this->eat('2026-11-25 09:00'));
        $this->call = SeedCall::create([
            'title' => 'Early-Career Researchers’ Implementation Science Seed Grant', 'code' => '2627', 'fiscal_year' => '2026/27',
            'min_amount' => 2_000_000, 'max_amount' => 10_000_000, 'duration_months' => 12, 'equipment_cap_percent' => 20,
            'status' => 'open', 'concept_deadline' => '2026-12-20', 'proposal_deadline' => '2027-02-20',
        ]);
        $this->gmu = $this->user('coordinator');
        $this->reviewerA = $this->user('research_scientist', ['name' => 'Peter Mboya']);
        $this->reviewerB = $this->user('research_scientist', ['name' => 'Sara Kimaro']);
    }

    private function eat(string $at): Carbon
    {
        return Carbon::parse($at, 'Africa/Dar_es_Salaam');
    }

    private function application(string $status, array $attributes = []): SeedApplication
    {
        $pi = $this->user('pi', ['first_appointment_date' => now()->subYears(2), 'employment_type' => 'permanent']);
        $application = new SeedApplication();
        $application->forceFill($attributes + [
            'seed_call_id' => $this->call->id, 'pi_id' => $pi->id,
            'reference' => sprintf('SG-2627-%03d', SeedApplication::count() + 1), 'title' => 'Follow-up calls for HIV care', 'status' => $status,
        ])->save();

        return $application;
    }

    /** A concept note in review with reviewers A and B, round 1 due on $due. A has submitted. */
    private function inReview(string $due): array
    {
        $application = $this->application(S::CONCEPT_REVIEW);
        $a = $application->assignments()->create(['stage' => 'concept', 'reviewer_id' => $this->reviewerA->id, 'label' => 'A', 'coi_status' => 'none']);
        $application->assignments()->create(['stage' => 'concept', 'reviewer_id' => $this->reviewerB->id, 'label' => 'B', 'coi_status' => 'none']);
        $round = $application->rounds()->create(['stage' => 'concept', 'number' => 1, 'due_at' => $due]);
        $round->reviews()->create(['seed_reviewer_assignment_id' => $a->id, 'recommendation' => 'accept', 'comments' => 'Clear.', 'submitted_at' => now()]);

        return [$application, $round];
    }

    private function reminders(User $user)
    {
        return $user->notifications()->where('type', 'seed_reminder')->get();
    }

    private function remind(): void
    {
        $this->artisan('gmu:seed-reminders')->assertSuccessful();
    }

    // ── Reminders ───────────────────────────────────────────────────────────

    public function test_a_reviewer_who_has_not_submitted_is_reminded_once_before_the_review_is_due(): void
    {
        [$application] = $this->inReview('2026-12-03');

        // Four days out: too early.
        $this->travelTo($this->eat('2026-11-29 07:00'));
        $this->remind();
        $this->assertCount(0, $this->reminders($this->reviewerB));

        // Three days out: reviewer B is reminded; A has already submitted.
        $this->travelTo($this->eat('2026-11-30 07:00'));
        $this->remind();
        $this->remind();
        $this->assertCount(1, $this->reminders($this->reviewerB));
        $this->assertCount(0, $this->reminders($this->reviewerA));
        $this->assertSame('Review due 3 Dec 2026: ' . $application->reference, $this->reminders($this->reviewerB)->first()->title);
        $this->assertStringContainsString('by the end of 3 Dec 2026 (in 3 days)', $this->reminders($this->reviewerB)->first()->message);
        Mail::assertSent(SeedGrantNotice::class, fn ($mail) => $mail->hasTo($this->reviewerB->email) && str_contains($mail->actionUrl, '/seed-grant/reviews'));
        Mail::assertNotSent(SeedGrantNotice::class, fn ($mail) => $mail->hasTo($this->reviewerA->email));

        // A reviewer's reminder is a reviewer's email: emerald, "Reminder", to their review.
        $mail = $this->mailTo($this->reviewerB);
        $this->assertSame(SeedGrantNotice::KINDS['review']['band'], $mail->style['band']);
        $this->assertSame('Reminder', $mail->style['kicker']);
        $this->assertSame('Open my reviews', $mail->button);
        $this->assertSame(route('seed.reviews.show', $this->assignment($application, $this->reviewerB)), $mail->actionUrl);
        $this->assertSame([['Review due', '3 Dec 2026']], $mail->facts);
        $this->assertSame('You are receiving this because GMU assigned you as a reviewer.', $mail->why);
    }

    public function test_a_late_review_is_flagged_to_the_reviewer_and_to_gmu_once_the_due_day_has_ended(): void
    {
        [$application] = $this->inReview('2026-12-03');

        // On the due day itself, nothing is late yet.
        $this->travelTo($this->eat('2026-12-03 23:30'));
        $this->remind();
        $this->assertSame(0, GmuNotification::where('title', 'like', '%overdue%')->count());

        $this->travelTo($this->eat('2026-12-04 07:00'));
        $this->remind();
        $this->remind();
        $this->assertSame(1, $this->reviewerB->notifications()->where('title', 'Review overdue: ' . $application->reference)->count());
        $gmu = $this->gmu->notifications()->where('title', 'Reviews overdue: ' . $application->reference)->get();
        $this->assertCount(1, $gmu);
        $this->assertStringContainsString('1 of 2 reviewers have not submitted: Sara Kimaro.', $gmu->first()->message);
        $this->assertSame(0, $this->reviewerA->notifications()->where('title', 'like', '%overdue%')->count());

        // GMU's notice is GMU's own: ink, and when the reviews were due.
        $this->assertSame('seed_reviews_late', $gmu->first()->type);
        $mail = $this->mailTo($this->gmu);
        $this->assertSame(SeedGrantNotice::KINDS['gmu']['band'], $mail->style['band']);
        $this->assertSame('Open submission', $mail->button);
        $this->assertSame([['Reviews were due', '3 Dec 2026']], $mail->facts);
        $this->assertSame(SeedGrantNotice::KINDS['review']['band'], $this->mailTo($this->reviewerB)->style['band']);
    }

    public function test_a_decided_round_sends_no_reminders(): void
    {
        [, $round] = $this->inReview('2026-12-03');
        $round->update(['decision' => 'advance', 'decided_at' => now()]);

        $this->travelTo($this->eat('2026-12-05 07:00'));
        $this->remind();

        $this->assertSame(0, GmuNotification::whereIn('type', ['seed_reminder', 'seed_reviews_late'])->count());
    }

    public function test_applicants_are_reminded_before_their_revision_concept_note_and_full_proposal_are_due(): void
    {
        $this->call->update(['concept_deadline' => '2026-12-03', 'proposal_deadline' => '2026-12-03']);

        $draft = $this->application(S::DRAFT);
        $returned = $this->application(S::DRAFT, ['screened_at' => now()]);  // GMU returned it: no deadline applies
        $shortlisted = $this->application(S::SHORTLISTED);
        $revising = $this->application(S::CONCEPT_REVISION);
        $revising->rounds()->create(['stage' => 'concept', 'number' => 1, 'due_at' => '2026-11-20',
            'decision' => 'revise', 'decision_note' => 'Name a framework.', 'response_due_at' => '2026-12-02', 'decided_at' => now()]);

        $this->travelTo($this->eat('2026-12-01 07:00'));
        $this->remind();

        $this->assertSame(['Concept note due 3 Dec 2026: ' . $draft->reference], $this->reminders($draft->pi)->pluck('title')->all());
        $this->assertCount(0, $this->reminders($returned->pi));
        $this->assertSame(['Full proposal due 3 Dec 2026: ' . $shortlisted->reference], $this->reminders($shortlisted->pi)->pluck('title')->all());
        $this->assertSame(['Revision due 2 Dec 2026: ' . $revising->reference], $this->reminders($revising->pi)->pluck('title')->all());
        $this->assertStringContainsString('(tomorrow)', $this->reminders($revising->pi)->first()->message);

        // The emails say what to finish and by when, as the owner's Deadline email does.
        $draftMail = $this->mailTo($draft->pi);
        $this->assertSame('Reminder', $draftMail->style['kicker']);
        $this->assertSame('Finish the concept note', $draftMail->button);
        $this->assertSame([['Deadline', '3 Dec 2026, end of day EAT']], $draftMail->facts);
        $this->assertSame('Finish the full proposal', $this->mailTo($shortlisted->pi)->button);
        $this->assertSame([['Deadline', '2 Dec 2026, end of day EAT']], $this->mailTo($revising->pi)->facts);
        $this->assertSame('Continue the application', $this->mailTo($revising->pi)->button);
    }

    public function test_a_dry_run_sends_nothing(): void
    {
        $this->inReview('2026-12-03');
        $this->travelTo($this->eat('2026-12-04 07:00'));

        $this->artisan('gmu:seed-reminders --dry-run')->expectsOutputToContain('[dry run] 2 internal grant reminder(s) due.')->assertSuccessful();

        $this->assertSame(0, GmuNotification::count());
        Mail::assertNothingSent();
    }

    // ── A call opening ──────────────────────────────────────────────────────

    public function test_staff_who_could_apply_are_told_once_when_a_call_opens(): void
    {
        $call = SeedCall::create([
            'title' => 'Second Seed Grant', 'code' => '2728', 'fiscal_year' => '2027/28', 'min_amount' => 2_000_000, 'max_amount' => 10_000_000,
            'duration_months' => 12, 'equipment_cap_percent' => 20, 'status' => 'draft', 'concept_deadline' => '2027-01-31',
        ]);
        $eligible = $this->user('pi', ['first_appointment_date' => now()->subYears(2)]);
        $tooSenior = $this->user('pi', ['first_appointment_date' => now()->subYears(12)]);
        $drcp = $this->user('drcp');
        $settings = fn (string $status) => [
            'title' => $call->title, 'code' => $call->code, 'fiscal_year' => $call->fiscal_year, 'min_amount' => 2_000_000,
            'max_amount' => 10_000_000, 'duration_months' => 12, 'equipment_cap_percent' => 20, 'concept_deadline' => '2027-01-31', 'status' => $status,
        ];

        $this->actingAs($this->gmu)->put(route('seed.calls.update', $call), $settings('open'))
            ->assertSessionHasNoErrors()->assertSessionHas('success', 'The call is open. 3 staff who could apply were notified in the portal and by email.');

        $told = GmuNotification::where('type', 'seed_call')->get();
        $this->assertEqualsCanonicalizing([$eligible->id, $this->reviewerA->id, $this->reviewerB->id], $told->pluck('user_id')->all());
        $notice = $told->firstWhere('user_id', $eligible->id);
        $this->assertSame('New call open: Second Seed Grant', $notice->title);
        $this->assertStringContainsString('Concept notes are due by the end of 31 Jan 2027.', $notice->message);
        $this->assertSame(route('seed.calls.show', $call), $notice->actionUrl());
        Mail::assertSent(SeedGrantNotice::class, fn ($mail) => $mail->hasTo($eligible->email) && $mail->actionUrl === route('seed.calls.show', $call));
        Mail::assertNotSent(SeedGrantNotice::class, fn ($mail) => $mail->hasTo($tooSenior->email) || $mail->hasTo($drcp->email) || $mail->hasTo($this->gmu->email));

        // Closing and reopening does not announce it again.
        $this->actingAs($this->gmu)->put(route('seed.calls.update', $call), $settings('closed'))->assertSessionHasNoErrors();
        $this->actingAs($this->gmu)->put(route('seed.calls.update', $call), $settings('open'))
            ->assertSessionHasNoErrors()->assertSessionHas('success', 'Call settings saved.');
        $this->assertSame(3, GmuNotification::where('type', 'seed_call')->count());
    }

    // ── The notifications page ──────────────────────────────────────────────

    public function test_opening_a_notification_marks_it_read_and_goes_to_the_page(): void
    {
        [$application] = $this->inReview('2026-12-03');
        $this->travelTo($this->eat('2026-12-04 07:00'));
        $this->remind();
        $notice = $this->reviewerB->notifications()->firstOrFail();

        $this->actingAs($this->reviewerA)->get(route('notifications.open', $notice))->assertForbidden();

        $this->actingAs($this->reviewerB)->get(route('notifications.index'))->assertOk()
            ->assertSee('1 unread')->assertSee(route('notifications.open', $notice), false)->assertSee('Mark all read');
        $this->actingAs($this->reviewerB)->get(route('notifications.open', $notice))->assertRedirect(route('seed.reviews.show', $this->assignment($application, $this->reviewerB)));
        $this->assertNotNull($notice->fresh()->read_at);
        $this->actingAs($this->reviewerB)->get(route('notifications.index'))->assertOk()
            ->assertSee('Everything here has been read')->assertDontSee('Mark all read');
    }

    public function test_mark_all_read_clears_every_unread_notification_of_that_person_only(): void
    {
        $this->inReview('2026-12-03');
        $this->travelTo($this->eat('2026-12-04 07:00'));
        $this->remind();
        $this->assertSame(1, $this->gmu->unreadNotificationsCount());
        $this->assertSame(1, $this->reviewerB->unreadNotificationsCount());

        $this->actingAs($this->gmu)->patch(route('notifications.read-all'))->assertSessionHas('success', '1 notification marked as read.');

        $this->assertSame(0, $this->gmu->unreadNotificationsCount());
        $this->assertSame(1, $this->reviewerB->unreadNotificationsCount());
    }

    // ── What each email says ────────────────────────────────────────────────

    public function test_a_revision_request_email_opens_the_reviewers_comments(): void
    {
        $application = $this->application(S::CONCEPT_REVISION);
        $application->rounds()->create(['stage' => 'concept', 'number' => 1, 'due_at' => '2026-11-20',
            'decision' => 'revise', 'decision_note' => 'Name a framework.', 'response_due_at' => '2026-12-09', 'decided_at' => now()]);

        app(Workflow::class)->tell($application->pi, 'seed_decision', 'The reviewers have asked for a revision', 'GMU asks you to revise it.', $application);

        $mail = $this->mailTo($application->pi);
        $this->assertSame('Decision', $mail->style['kicker']);
        $this->assertSame('Read their comments', $mail->button);
        $this->assertSame([['Response due', '9 Dec 2026']], $mail->facts);
        $this->assertSame('Read their comments', NotificationLook::action($application->pi->notifications()->firstOrFail(), $application->pi));
    }

    public function test_a_new_reviewer_is_asked_to_declare_interests_first(): void
    {
        $application = $this->application(S::SCREENED);
        $assignment = $application->assignments()->create(['stage' => 'concept', 'reviewer_id' => $this->reviewerA->id, 'label' => 'A', 'coi_status' => 'pending']);

        app(Workflow::class)->tell($this->reviewerA, 'seed_review', 'Review request: ' . $application->reference, 'GMU has asked you to review.', $application);

        $mail = $this->mailTo($this->reviewerA);
        $this->assertSame('Review assigned', $mail->style['kicker']);
        $this->assertSame('Declare interests', $mail->button);
        $this->assertSame(route('seed.reviews.show', $assignment), $mail->actionUrl);

        $assignment->update(['coi_status' => 'none']);
        $this->assertSame('Open my reviews', NotificationLook::action($this->reviewerA->notifications()->firstOrFail(), $this->reviewerA));
    }

    public function test_a_gmu_officer_assigned_as_a_reviewer_hears_about_it_as_a_reviewer(): void
    {
        $application = $this->application(S::SCREENED);
        $assignment = $application->assignments()->create(['stage' => 'concept', 'reviewer_id' => $this->gmu->id, 'label' => 'A', 'coi_status' => 'none']);

        app(Workflow::class)->tell($this->gmu, 'seed_review', 'Review open: ' . $application->reference, 'Your review is open.', $application);

        $mail = $this->mailTo($this->gmu);
        $this->assertSame(SeedGrantNotice::KINDS['review']['band'], $mail->style['band']);
        $this->assertSame(route('seed.reviews.show', $assignment), $mail->actionUrl);
        $this->assertSame(route('seed.reviews.show', $assignment), $this->gmu->notifications()->firstOrFail()->actionUrl());
    }

    public function test_the_page_and_the_email_open_the_same_page_with_the_same_words(): void
    {
        $this->call->update(['concept_deadline' => '2026-12-03']);
        $draft = $this->application(S::DRAFT);
        $this->inReview('2026-12-03');
        $this->travelTo($this->eat('2026-12-01 07:00'));
        $this->remind();
        $this->travelTo($this->eat('2026-12-04 07:00'));
        $this->remind();

        foreach ([$draft->pi, $this->reviewerB, $this->gmu] as $user) {
            $notice = $user->notifications()->latest('id')->firstOrFail();
            $mail = $this->mailTo($user);
            $this->assertSame($notice->actionUrl(), $mail->actionUrl, $user->name);
            $this->assertSame(NotificationLook::action($notice, $user), $mail->button, $user->name);
        }
    }

    public function test_the_mail_test_sends_the_portal_email(): void
    {
        $this->artisan('gmu:mail-test', ['recipient' => 'someone@nimr.or.tz'])->assertSuccessful();

        Mail::assertSent(SeedGrantNotice::class, fn ($mail) => $mail->hasTo('someone@nimr.or.tz')
            && $mail->headline === 'NIMR Grants can send email' && $mail->style['kicker'] === 'Test');
    }

    private function mailTo(User $user): SeedGrantNotice
    {
        return Mail::sent(SeedGrantNotice::class, fn ($mail) => $mail->hasTo($user->email))->last();
    }

    private function assignment(SeedApplication $application, User $reviewer)
    {
        return $application->assignments()->where('reviewer_id', $reviewer->id)->firstOrFail();
    }

    // ── The scheduler ───────────────────────────────────────────────────────

    public function test_external_grant_jobs_run_only_when_external_grants_are_switched_on(): void
    {
        $due = fn () => collect(app(Schedule::class)->events())
            ->filter(fn ($event) => $event->filtersPass($this->app))
            ->map(fn ($event) => preg_replace('/^.*artisan["\']?\s+/', '', (string) $event->command))
            ->values()->all();

        $this->assertContains('gmu:seed-reminders', $due());
        $this->assertContains('gmu:health', $due());
        $this->assertNotContains('gmu:send-weekly-digest', $due());
        $this->assertNotContains('gmu:send-deadline-reminders', $due());
        $this->assertNotContains('gmu:mark-overdue', $due());

        config(['gmu.external_grants' => true]);
        $this->assertContains('gmu:send-weekly-digest', $due());
    }
}
