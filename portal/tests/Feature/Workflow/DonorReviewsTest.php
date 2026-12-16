<?php

namespace Tests\Feature\Workflow;

use App\Models\GmuNotification;
use App\Models\Proposal;
use App\Models\ProposalReview;
use App\Models\ProposalReviewEntry;
use App\Models\User;
use App\Services\DonorProposals;
use App\Support\DonorNav;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Support\BuildsGrantFixtures;
use Tests\TestCase;

/**
 * Donor proposal reviews (the owner, 16 Dec 2026): two reviews, a scientist on the science
 * and a finance officer on the budget, each named by the GMU coordinator with a due date.
 * Reviewers work on their own pages and see only their own review; they can change it
 * until the coordinator forwards it, or say they can't review it. A late review is flagged
 * once to the reviewer and the coordinator.
 */
class DonorReviewsTest extends TestCase
{
    use RefreshDatabase, BuildsGrantFixtures;

    private User $coordinator;
    private User $scientist;
    private User $finance;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Storage::fake('local');
        $this->coordinator = $this->user('coordinator');
        $this->scientist = $this->user('research_scientist');
        $this->finance = $this->user('finance_officer');
    }

    /** A proposal sent to GMU with a full proposal and a budget, and its reviewers named. */
    private function inReview(array $callAttributes = []): Proposal
    {
        $pi = $this->user('pi');
        $proposal = $this->proposal($pi, $this->fundingCall($this->coordinator, $callAttributes), ['status' => 'under_development']);
        foreach (['full_proposal' => 'Full proposal', 'budget' => 'Budget'] as $type => $title) {
            $this->actingAs($pi)->post(route('proposals.documents.store', $proposal), [
                'title' => $title, 'document_type' => $type, 'file' => UploadedFile::fake()->create($type . '.pdf', 20, 'application/pdf'),
            ]);
        }
        $this->actingAs($pi)->post(route('proposals.ready', $proposal))->assertSessionHas('success');
        $this->actingAs($this->coordinator)->post(route('proposals.send-to-reviewers', $proposal),
            ['reviewers' => ['technical' => $this->scientist->id, 'budget' => $this->finance->id]])->assertSessionHas('success');

        return $proposal->fresh();
    }

    private function told(User $user, string $type): int
    {
        return GmuNotification::where('user_id', $user->id)->where('type', $type)->count();
    }

    public function test_each_named_reviewer_works_on_their_own_page_and_sees_only_their_own_review(): void
    {
        $proposal = $this->inReview();
        $this->assertSame(1, $this->told($this->scientist, 'review_assigned'));
        $this->assertSame(1, $this->told($this->finance, 'review_assigned'));

        $this->actingAs($this->finance)->post(route('proposal-reviews.store', $proposal), [
            'decision' => 'needs_revision', 'comments' => 'Personnel is 41 percent of direct costs; the cap is 30.',
        ])->assertRedirect(route('proposal-reviews.show', $proposal));

        // The proposal page sends a reviewer to their own page, which hides the other review.
        $this->actingAs($this->scientist)->get(route('proposals.show', $proposal))->assertRedirect(route('proposal-reviews.show', $proposal));
        $this->actingAs($this->scientist)->get(route('proposal-reviews.show', $proposal))
            ->assertOk()->assertSee('Your technical review')->assertDontSee('Personnel is 41 percent');

        // The budget reviewer reads the budget first; the coordinator sees both reviews.
        $page = $this->actingAs($this->finance)->get(route('proposal-reviews.show', $proposal))->assertOk()->getContent();
        $this->assertLessThan(strpos($page, 'Full proposal'), strpos($page, '>Budget<'));
        $this->actingAs($this->coordinator)->get(route('proposals.show', $proposal))->assertOk()->assertSee('Personnel is 41 percent');

        // Someone not named can't open it, and the reviewers' list shows only their own.
        $this->actingAs($this->user('research_scientist'))->get(route('proposal-reviews.show', $proposal))->assertForbidden();
        $this->actingAs($this->scientist)->get(route('proposal-reviews.index'))->assertOk()->assertSee($proposal->title)->assertSee('Start review');
        $this->actingAs($this->scientist)->get(route('proposals.index'))->assertOk()->assertDontSee($proposal->title);
    }

    public function test_comments_are_needed_unless_it_supports_it_and_a_review_can_change_until_forwarded(): void
    {
        $proposal = $this->inReview();

        $this->actingAs($this->scientist)->post(route('proposal-reviews.store', $proposal), ['decision' => 'needs_revision'])->assertSessionHasErrors('comments');
        $this->actingAs($this->scientist)->post(route('proposal-reviews.store', $proposal), ['decision' => 'approved'])->assertSessionHas('success');
        $this->assertSame('approved', $proposal->reviews()->where('review_type', 'technical')->value('status'));

        // A second filing replaces the first in the same round.
        $this->actingAs($this->scientist)->post(route('proposal-reviews.store', $proposal), ['decision' => 'needs_revision', 'comments' => 'On reflection, the sample needs a power calculation.'])->assertSessionHas('success');
        $this->actingAs($this->scientist)->post(route('proposal-reviews.store', $proposal), ['decision' => 'approved', 'comments' => 'The power calculation is in annex 2.'])->assertSessionHas('success');
        $entry = ProposalReviewEntry::sole();
        $this->assertSame('approved', $entry->decision);

        // Once the coordinator forwards it, it can no longer change. (Forwarding support
        // alone keeps the proposal in review.)
        $this->actingAs($this->coordinator)->post(route('proposals.forward', $proposal), ['entries' => [$entry->id]])->assertSessionHas('success');
        $this->assertSame('internal_review', $proposal->fresh()->status);
        $this->actingAs($this->scientist)->post(route('proposal-reviews.store', $proposal), ['decision' => 'rejected', 'comments' => 'Changed my mind.'])->assertSessionHas('error');
        $this->assertSame('approved', $entry->fresh()->decision);
        $this->actingAs($this->scientist)->get(route('proposal-reviews.show', $proposal))->assertOk()->assertSee('It can no longer be changed');
    }

    public function test_both_reviews_must_support_it_before_it_goes_to_the_drcp(): void
    {
        $proposal = $this->inReview();
        $this->actingAs($this->scientist)->post(route('proposal-reviews.store', $proposal), ['decision' => 'approved']);
        $this->assertFalse($proposal->fresh()->isReviewComplete());
        $this->actingAs($this->coordinator)->post(route('proposals.send-to-drcp', $proposal))->assertSessionHas('error');

        $this->actingAs($this->finance)->post(route('proposal-reviews.store', $proposal), ['decision' => 'approved']);
        $this->assertTrue($proposal->fresh()->isReviewComplete());
        $this->assertStringContainsString('Both reviews now support it', GmuNotification::where('user_id', $this->coordinator->id)->where('type', 'review_in')->latest('id')->value('message'));
        $this->actingAs($this->coordinator)->post(route('proposals.send-to-drcp', $proposal))->assertSessionHas('success');
    }

    public function test_a_reviewer_can_say_they_cant_and_the_coordinator_names_someone_else(): void
    {
        $proposal = $this->inReview();

        $this->actingAs($this->scientist)->post(route('proposal-reviews.decline', $proposal), [])->assertSessionHasErrors('reason');
        $this->actingAs($this->scientist)->post(route('proposal-reviews.decline', $proposal), ['reason' => 'I advised the PI on the design.'])
            ->assertRedirect(route('proposal-reviews.index'));

        $review = $proposal->reviews()->where('review_type', 'technical')->first();
        $this->assertNull($review->reviewer_id);
        $this->assertStringContainsString('I advised the PI on the design.', $review->declined_reason);
        $this->assertStringContainsString('I advised the PI on the design.', GmuNotification::where('user_id', $this->coordinator->id)->where('type', 'review_declined')->value('message'));
        $this->actingAs($this->scientist)->post(route('proposal-reviews.store', $proposal), ['decision' => 'approved'])->assertForbidden();

        // Only the coordinator names, and only someone of the track's kind.
        $other = $this->user('pi');
        $this->actingAs($this->user('planning_officer'))->post(route('proposals.assign-reviewer', $proposal), ['track' => 'technical', 'reviewer_id' => $other->id])->assertForbidden();
        $this->actingAs($this->coordinator)->post(route('proposals.assign-reviewer', $proposal), ['track' => 'budget', 'reviewer_id' => $other->id])->assertSessionHas('error');
        $this->actingAs($this->coordinator)->post(route('proposals.assign-reviewer', $proposal), ['track' => 'technical', 'reviewer_id' => $other->id])->assertSessionHas('success');

        $this->assertSame($other->id, $review->fresh()->reviewer_id);
        $this->assertSame(1, $this->told($other, 'review_assigned'));
        $this->actingAs($other)->post(route('proposal-reviews.store', $proposal), ['decision' => 'approved'])->assertSessionHas('success');
    }

    public function test_the_due_date_is_most_of_the_time_to_the_calls_review_date(): void
    {
        Carbon::setTestNow('2027-02-01 09:00:00');
        $flow = app(DonorProposals::class);
        $pi = $this->user('pi');

        $proposal = $this->proposal($pi, $this->fundingCall($this->coordinator, ['review_due' => '2027-02-21']));
        $this->assertSame('2027-02-13', $flow->reviewDueDate($proposal)); // 60% of 20 days

        $proposal = $this->proposal($pi, $this->fundingCall($this->coordinator, ['review_due' => '2027-02-03']));
        $this->assertSame('2027-02-04', $flow->reviewDueDate($proposal)); // at least three working days

        $proposal = $this->proposal($pi, $this->fundingCall($this->coordinator, ['review_due' => null]));
        $this->assertSame('2027-02-08', $flow->reviewDueDate($proposal)); // no date: five working days
        Carbon::setTestNow();
    }

    public function test_a_late_review_is_told_once_to_the_reviewer_and_the_coordinator(): void
    {
        $proposal = $this->inReview();
        $this->actingAs($this->scientist)->post(route('proposal-reviews.store', $proposal), ['decision' => 'approved']);
        $proposal->reviews()->update(['due_on' => now()->subDay()->toDateString()]);

        // Not late on the due day itself.
        $proposal->reviews()->where('review_type', 'budget')->update(['due_on' => today()->toDateString()]);
        $this->artisan('gmu:donor-call-notices')->assertSuccessful();
        $this->assertSame(0, $this->told($this->finance, 'review_late'));

        $proposal->reviews()->where('review_type', 'budget')->update(['due_on' => now()->subDay()->toDateString()]);
        $this->artisan('gmu:donor-call-notices')->assertSuccessful();
        $this->artisan('gmu:donor-call-notices')->assertSuccessful();

        $this->assertSame(1, $this->told($this->finance, 'review_late'));
        $this->assertSame(1, $this->told($this->coordinator, 'review_late'));
        $this->assertSame(0, $this->told($this->scientist, 'review_late')); // filed: not late
        $this->actingAs($this->finance)->get(route('proposal-reviews.show', $proposal))->assertSee('This review is past its due date');
    }

    public function test_reviews_for_you_shows_in_the_side_panel_with_a_count(): void
    {
        $this->assertArrayNotHasKey('Reviews for you', collect(DonorNav::groups($this->finance))->flatten(1)->keyBy(0)->all());

        $this->inReview();
        $item = collect(DonorNav::groups($this->finance))->flatten(1)->keyBy(0)->get('Reviews for you');
        $this->assertSame(1, $item[4]);
        $this->assertSame(1, collect(DonorNav::groups($this->scientist))->flatten(1)->keyBy(0)->get('Reviews for you')[4]);
    }
}
