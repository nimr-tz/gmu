<?php

namespace Tests\Feature\SeedGrant;

use App\Http\Controllers\SeedGrant\RankingController;
use App\Models\Seed\SeedApplication;
use App\Models\Seed\SeedCall;
use App\Models\User;
use App\Services\SeedGrant\Workflow;
use App\Support\CallMoney;
use App\Support\SeedGrant as S;
use Database\Seeders\DemoDataSeeder;
use Database\Seeders\SeedGrantDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Tests\TestCase;

/** GMU's ranking: one ladder for both stages, with the marks, the money and the decision on it. */
class RankingTest extends TestCase
{
    use RefreshDatabase;

    private User $gmu;

    private SeedCall $call;

    protected function setUp(): void
    {
        parent::setUp();
        \Illuminate\Support\Facades\Mail::fake();
        $this->seed(DemoDataSeeder::class);
        $this->seed(SeedGrantDemoSeeder::class);
        User::query()->update(['must_change_password' => false]);
        $this->gmu = User::whereHas('role', fn ($q) => $q->where('name', 'coordinator'))->firstOrFail();
        $this->call = SeedCall::where('code', '2627')->firstOrFail();
        $this->actingAs($this->gmu);
    }

    /** Seeding the demo takes most of the time, so one journey walks it all. */
    public function test_gmu_works_the_whole_ranking_from_one_page(): void
    {
        $this->nothingIsRankedOnPartOfItsMarks();
        $this->theBestGoUpAsFarAsTheMoneyReaches();
        $this->aReturnedProposalWaitsForGmuToTickIt();
        $this->aProposalIsDecidedOnTheRanking();
        $this->aNoteIsMarkedAndDecidedOnTheRanking();
        $this->onlyGmuOpensAPanel();
        $this->approvalsAreGmusOnTheRankingAndTheApproversOnTheirList();
    }

    private function applications(string $status, ?SeedCall $call = null): Collection
    {
        return ($call ?? $this->call)->applications()->with(['call', 'pi', 'budgetItems', 'rounds.reviews', 'assignments', 'approvals'])->where('status', $status)->orderBy('id')->get();
    }

    private function ladder(string $stage = 'proposal', array $more = []): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($this->gmu)->get(route('seed.ranking', ['call' => $this->call->id, 'stage' => $stage] + $more))->assertOk();
    }

    private function row(SeedApplication $a, string $stage = 'proposal'): array
    {
        return $this->ladder($stage)->viewData('rows')->firstWhere('application.id', $a->id);
    }

    /** Both reviews of a full proposal in, at these marks. */
    private function finishReview(SeedApplication $a, float $share): void
    {
        $round = $a->openRound();
        $scores = array_map(fn ($c) => round($c[2] * $share), $a->call->form()->criteria());
        foreach ($a->activeAssignments('proposal') as $slot) {
            $round->reviews()->firstOrNew(['seed_reviewer_assignment_id' => $slot->id])
                ->fill(['recommendation' => 'accept', 'comments' => 'Comment from ' . $slot->label, 'scores' => $scores, 'total' => array_sum($scores), 'submitted_at' => now()])->save();
        }
    }

    private function nothingIsRankedOnPartOfItsMarks(): void
    {
        $half = $this->applications(S::PROPOSAL_REVIEW)->first(fn ($a) => ($a->meanScores()['count'] ?? 0) === 1);
        $revised = $this->applications(S::PROPOSAL_REVISION)->first();
        foreach ([$half, $revised] as $a) {
            $this->assertNotNull($a->meanScores());
            $this->assertSame([null, false, 'wait'], [$this->row($a)['rank'], $this->row($a)['passes'], $this->row($a)['needs']]);
        }
        $this->ladder()->assertSee('Not ranked yet')->assertSee('1 of 2 reviews in')->assertSee('Being revised');
    }

    private function theBestGoUpAsFarAsTheMoneyReaches(): void
    {
        // Two recommended proposals, and money for the first alone.
        foreach ($this->applications(S::PROPOSAL_REVIEW)->take(2) as $a) {
            $this->finishReview($a, 0.8);
            $this->post(route('seed.submissions.decide', $a), ['decision' => 'advance', 'from' => 'ranking'])->assertSessionHasNoErrors()
                ->assertRedirect(route('seed.ranking', ['call' => $this->call->id, 'stage' => 'proposal', 'show' => 'decide']));
        }
        $sign = $this->ladder()->viewData('sign');
        $this->assertGreaterThan(1, $sign->count());
        $money = CallMoney::of($this->call, $this->call->applications()->with('budgetItems')->get());

        $this->call->update(['envelope' => $money['approved'] + $money['ahead'] + $sign[0]['amount'] + 1]);
        $page = $this->ladder()->assertSee('The money ends here')->assertSee('Sign off and send to the DRCP');
        $this->assertSame([$sign[0]['id']], $page->viewData('on')->all());
        $this->assertSame($sign[0]['amount'] + 1, $page->viewData('money')['left']);

        $this->call->update(['envelope' => null]);
        $this->assertCount($sign->count(), $this->ladder()->assertDontSee('The money ends here')->assertSee('Set this call’s funds')->viewData('on'));

        $this->call->update(['envelope' => 1_000_000_000]);
        $this->from(route('seed.ranking', ['call' => $this->call->id, 'stage' => 'proposal']))
            ->post(route('seed.ranking.send'), ['ids' => [$sign[0]['id']]])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(S::WITH_DRCP, SeedApplication::find($sign[0]['id'])->status);
        $this->ladder('proposal', ['open' => $sign[0]['id']])->assertSee('has it now')->assertSee('sent to the DRCP');
    }

    private function aReturnedProposalWaitsForGmuToTickIt(): void
    {
        $a = $this->applications(S::WITH_DRCP)->first();
        $drcp = User::whereHas('role', fn ($q) => $q->where('name', 'drcp'))->firstOrFail();
        app(Workflow::class)->approve($a, $drcp, 'drcp', 'returned', 'Check the equipment limit.');

        $page = $this->ladder('proposal', ['open' => $a->id])->assertSee('Returned by the DRCP')->assertSee('Check the equipment limit.');
        $this->assertTrue($page->viewData('sign')->contains('id', $a->id));
        $this->assertFalse($page->viewData('on')->contains($a->id));

        // Signed off again, it is an ordinary one on its way.
        app(Workflow::class)->approve($a->fresh(), $this->gmu, 'gmu', 'approved', 'Checked.');
        $this->assertNull(CallMoney::returned($a->fresh()));
        $this->ladder('proposal', ['open' => $a->id])->assertDontSee('Returned by the DRCP')->assertSee('Checked.');
    }

    private function aProposalIsDecidedOnTheRanking(): void
    {
        $a = $this->applications(S::PROPOSAL_REVIEW)->first();
        $this->finishReview($a, 0.5);
        $this->assertSame('decide', $this->row($a)['needs']);
        $this->ladder('proposal', ['open' => $a->id])->assertSee('Comment from A')->assertSee('Not possible: it needs at least')->assertDontSee('value="advance"', false);

        // A revision needs a note; the page comes back with the reason.
        $here = route('seed.ranking', ['call' => $this->call->id, 'stage' => 'proposal', 'open' => $a->id]);
        $this->from($here)->post(route('seed.submissions.decide', $a), ['decision' => 'revise', 'from' => 'ranking', 'item' => $a->id])->assertRedirect($here)->assertSessionHasErrors('decision_note');
        $this->post(route('seed.submissions.decide', $a), ['decision' => 'decline', 'decision_note' => 'The budget is not linked to the work.', 'from' => 'ranking'])->assertSessionHasNoErrors();
        $this->assertSame(S::NOT_RECOMMENDED, $a->fresh()->status);
        $this->ladder('proposal', ['open' => $a->id])->assertSee('Below the pass mark')->assertSee('The budget is not linked to the work.');
    }

    private function aNoteIsMarkedAndDecidedOnTheRanking(): void
    {
        $rows = $this->ladder('concept')->viewData('rows');
        $mark = $rows->firstWhere('needs', 'mark')['application'];
        $page = $this->ladder('concept', ['show' => 'mark'])->assertSee('Your mark for mentorship');
        $this->assertSame([$mark->id, 'mark'], [$page->viewData('open')['application']->id, $page->viewData('show')]);

        $this->post(route('seed.submissions.mark-development', $mark), ['development_mark' => 8, 'from' => 'ranking'])
            ->assertRedirect(route('seed.ranking', ['call' => $this->call->id, 'stage' => 'concept', 'show' => 'mark']));
        $this->assertNotSame($mark->id, $this->ladder('concept', ['show' => 'mark'])->viewData('open')['application']->id);

        $note = $rows->firstWhere('needs', 'decide')['application'];
        $this->ladder('concept', ['open' => $note->id])->assertSee('Your decision')->assertSee('is not told now');
        $this->post(route('seed.submissions.decide', $note), ['decision' => 'advance', 'from' => 'ranking', 'show' => 'all'])->assertSessionHasNoErrors()
            ->assertRedirect(route('seed.ranking', ['call' => $this->call->id, 'stage' => 'concept']));
        $this->assertSame('through', $this->row($note, 'concept')['needs']);
        $this->theMoneyFollowsTheShortlist();

        // It can change until the results go out; not shortlisting is held the same way.
        $other = $this->ladder('concept')->viewData('rows')->firstWhere('needs', 'decide')['application'] ?? null;
        $this->assertNotNull($other, 'The demo data has another note waiting for a decision.');
        if ($other) {
            $this->post(route('seed.submissions.decide', $other), ['decision' => 'decline', 'decision_note' => 'No framework is named.', 'from' => 'ranking'])->assertSessionHasNoErrors();
            $this->assertSame('decline', $other->fresh()->heldResult());
            $this->assertSame('out', $this->row($other, 'concept')['needs']);
            $this->ladder('concept', ['open' => $other->id])->assertSee('Change to shortlisted')->assertSee('No framework is named.')->assertSee('Not fully reviewed');
        }
    }

    private function theMoneyFollowsTheShortlist(): void
    {
        $page = $this->ladder('concept');
        $chosen = $page->viewData('chosen');
        $asked = $chosen->sum('amount');
        $before = $this->call->envelope;

        // Room for all but the last one shortlisted: the line falls just above it, whoever was passed over.
        $this->call->update(['envelope' => $asked - 1]);
        $page = $this->ladder('concept')->assertSee('asked for by the ' . $chosen->count() . ' shortlisted')->assertSee('more than the call’s')->assertSee('ends here');
        $this->assertSame($chosen->last()['application']->id, $page->viewData('endsAt'));

        // Another one not picked yet: its panel says what it would add.
        $next = $page->viewData('rows')->firstWhere('needs', 'decide');
        $this->ladder('concept', ['open' => $next['application']->id])->assertSee('If you shortlist it, the ' . ($chosen->count() + 1) . ' shortlisted notes ask')
            ->assertSee(S::tzs($asked + $next['amount']));

        // Management raises the call's money: the line stays, and says what is left after those shortlisted.
        $rest = $page->viewData('rows')->where('needs', 'decide')->sum('amount');
        $this->call->update(['envelope' => $asked + $rest + 1_000_000]);
        $page = $this->ladder('concept')->assertSee('covers ' . ($chosen->count() === 1 ? 'the one' : 'all ' . $chosen->count()) . ' shortlisted')->assertDontSee('ends here');
        $this->assertNull($page->viewData('endsAt'));

        $this->call->update(['envelope' => null]);
        $this->assertNull($this->ladder('concept')->assertSee('Set this call’s funds')->assertDontSee('ends here')->viewData('endsAt'));
        $this->call->update(['envelope' => $before]);
    }

    private function onlyGmuOpensAPanel(): void
    {
        $a = $this->applications(S::WITH_DRCP)->first();
        $this->actingAs($this->gmu)->get(route('seed.ranking.panel', [$a, 'stage' => 'proposal']))->assertOk()->assertSee($a->title)->assertSee('Where it stands')->assertDontSee('<html', false);
        // A note still being written has no place on either ladder.
        $draft = SeedApplication::where('status', S::DRAFT)->firstOrFail();
        $this->get(route('seed.ranking.panel', [$draft, 'stage' => 'concept']))->assertNotFound();
        foreach ([User::whereHas('role', fn ($q) => $q->where('name', 'drcp'))->first(), User::whereHas('role', fn ($q) => $q->where('name', 'dg'))->first(), $a->pi] as $other) {
            $this->actingAs($other)->get(route('seed.ranking.panel', [$a, 'stage' => 'proposal']))->assertForbidden();
        }
    }

    private function approvalsAreGmusOnTheRankingAndTheApproversOnTheirList(): void
    {
        $this->actingAs($this->gmu)->get(route('seed.approvals.index', ['call' => $this->call->id]))->assertRedirect(route('seed.ranking', ['call' => $this->call->id, 'stage' => 'proposal']));
        $this->assertSame(['Calls', 'Submissions', 'Ranking'], array_column(collect(\App\Support\SeedNav::groups($this->gmu))->flatten(1)->all(), 0));

        $a = $this->applications(S::RECOMMENDED)->first();
        $this->get(route('seed.approvals.show', $a))->assertOk()->assertSee('open=' . $a->id, false);
        $this->post(route('seed.approvals.decide', $a), ['decision' => 'approved', 'note' => 'Signed off alone.'])
            ->assertRedirect(route('seed.ranking', ['call' => $this->call->id, 'stage' => 'proposal', 'open' => $a->id]));

        $drcp = User::whereHas('role', fn ($q) => $q->where('name', 'drcp'))->first();
        $this->actingAs($drcp)->get(route('seed.approvals.index', ['call' => $this->call->id]))->assertOk()->assertSee($a->title);
        $this->get(route('seed.ranking', ['call' => $this->call->id]))->assertOk()->assertSee('Read only');
    }
}
