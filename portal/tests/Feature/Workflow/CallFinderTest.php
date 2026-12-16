<?php

namespace Tests\Feature\Workflow;

use App\Models\FinderRun;
use App\Models\FoundCall;
use App\Models\FundingCall;
use App\Models\GmuNotification;
use App\Models\User;
use App\Services\CallFinder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\Support\BuildsGrantFixtures;
use Tests\TestCase;

/**
 * The call finder (plan of 14 Dec 2026): Claude records one brief per call, the portal keeps
 * what passes its checks and says why it filtered the rest, and GMU posts a found call from
 * its brief or dismisses it with a reason the next search reads. The API is faked throughout.
 */
class CallFinderTest extends TestCase
{
    use RefreshDatabase, BuildsGrantFixtures;

    private User $coordinator;
    private User $planning;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['gmu.external_grants' => true, 'services.anthropic.api_key' => 'test-key']);
        $this->coordinator = $this->user('coordinator');
        $this->planning = $this->user('planning_officer');
    }

    /** One brief as Claude would record it; every fact stated, every quote showing its value. */
    private function brief(array $over = []): array
    {
        $deadline = now()->addDays(45);

        return $over + [
            'title' => 'Implementation research on maternal and newborn health',
            'funder' => 'Example Foundation', 'link' => 'https://funder.example.org/calls/mnh-2027', 'reference' => 'EF-MNH-27',
            'opens' => '', 'deadline' => $deadline->toDateString(),
            'deadline_quote' => 'Full applications must be received by 17:00 GMT on ' . $deadline->format('j F Y') . '.',
            'amount' => '250000', 'currency' => 'USD', 'amount_quote' => 'Awards of up to USD 250,000 over 24 months.',
            'per_institution' => 'limited', 'per_institution_count' => 1, 'per_institution_quote' => 'Each eligible institution may submit only one application.',
            'stages' => 'one', 'loi_deadline' => '', 'stages_quote' => 'Applications are made in a single stage.',
            'can_nimr_apply' => 'yes', 'eligibility' => 'Research institutions in sub-Saharan Africa.',
            'eligibility_quote' => 'Open to research institutions based in sub-Saharan Africa.',
            'what_it_funds' => 'Studies that test ways to deliver maternal and newborn care in public facilities.',
            'why_it_fits' => 'Matches NIMR’s maternal and child health theme.', 'theme' => 'Maternal, newborn and child health',
            'sources' => ['https://funder.example.org/calls/mnh-2027/guidelines.pdf'],
        ];
    }

    private function recordCalls(array $briefs): array
    {
        return ['stop_reason' => 'tool_use', 'usage' => ['input_tokens' => 1200, 'output_tokens' => 800, 'server_tool_use' => ['web_search_requests' => 6]],
            'content' => [['type' => 'text', 'text' => 'Recording what I found.'],
                ...array_map(fn ($b, $i) => ['type' => 'tool_use', 'id' => 'toolu_' . $i, 'name' => 'record_call', 'input' => $b], $briefs, array_keys($briefs))]];
    }

    private function done(): array
    {
        return ['stop_reason' => 'end_turn', 'usage' => ['input_tokens' => 300, 'output_tokens' => 20], 'content' => [['type' => 'text', 'text' => 'Recorded 2 calls.']]];
    }

    public function test_the_finder_keeps_what_passes_and_says_why_it_filtered_the_rest(): void
    {
        $this->fundingCall($this->coordinator, ['title' => 'Malaria vector surveillance in East Africa']);

        Http::fake(['api.anthropic.com/*' => Http::sequence()
            ->push(['stop_reason' => 'pause_turn', 'content' => [['type' => 'server_tool_use', 'id' => 'srvtoolu_1', 'name' => 'web_search', 'input' => ['query' => 'malaria grants Africa']]], 'container' => ['id' => 'container_1']])
            ->push($this->recordCalls([
                $this->brief(),
                // The finder's own words don't show its values: kept, with the facts to check.
                $this->brief(['title' => 'TB vaccine delivery', 'link' => 'https://funder.example.org/calls/tb', 'deadline_quote' => 'Deadline in spring.',
                    'amount' => '1500000', 'amount_quote' => 'Up to 1.5 million euros.', 'currency' => 'EUR', 'per_institution' => 'not_stated',
                    'per_institution_count' => 0, 'per_institution_quote' => '', 'stages' => 'letter_of_intent_first',
                    'loi_deadline' => now()->addDays(10)->toDateString(), 'stages_quote' => 'A pre-proposal is due first.', 'can_nimr_apply' => 'check']),
                $this->brief(['title' => 'Closed already', 'link' => 'https://funder.example.org/calls/old', 'deadline' => now()->subDay()->toDateString()]),
                $this->brief(['title' => 'Malaria vector surveillance in East Africa', 'link' => 'https://other.example.org/x']),
                $this->brief(['title' => 'No link', 'link' => 'see the website']),
            ]))
            ->push($this->done())
            // next week: the same call again
            ->push($this->recordCalls([$this->brief()]))->push($this->done()),
        ]);

        $run = app(CallFinder::class)->run();

        $this->assertSame('done', $run->status);
        $this->assertSame(5, $run->found);
        $this->assertSame(2, $run->kept);
        $this->assertSame(6, $run->searches);
        $this->assertEqualsCanonicalizing(
            ['its deadline has passed', 'GMU has already posted it', 'its link is not a web address'],
            array_column($run->filtered, 'reason'));

        $mnh = FoundCall::where('title', 'like', 'Implementation%')->sole();
        $this->assertSame([], $mnh->toCheck());
        $this->assertSame('1 from NIMR', $mnh->limitLabel());
        $tb = FoundCall::where('title', 'TB vaccine delivery')->sole();
        $this->assertEqualsCanonicalizing(['deadline', 'per_institution', 'eligibility'], $tb->toCheck()); // 1.5 million shows the amount; "pre-proposal" shows the stages
        $this->assertNotNull($tb->loi_deadline);

        // The API was asked the right way: the model, web tools, a strict brief, fallbacks;
        // a paused turn resumed as it was; each brief answered with what the portal made of it.
        $sent = Http::recorded()->map(fn ($pair) => $pair[0])->values();
        $this->assertCount(3, $sent);
        $first = $sent[0]->data();
        $this->assertSame('claude-opus-5-5', $first['model']);
        $this->assertSame('default', $first['fallbacks']);
        $this->assertSame(['web_search', 'web_fetch', 'record_call'], array_column($first['tools'], 'name'));
        $this->assertTrue($first['tools'][2]['strict']);
        $this->assertStringContainsString('Malaria vector surveillance in East Africa', $first['messages'][0]['content']);
        $this->assertSame('server-side-fallback-2026-07-01', $sent[0]->header('anthropic-beta')[0]);
        $this->assertSame('container_1', $sent[1]->data()['container']);
        $this->assertCount(2, $sent[1]->data()['messages']); // resumed with no extra user message
        $answers = collect(end($sent[2]->data()['messages'])['content'])->pluck('content')->all();
        $this->assertSame(['Recorded for GMU.', 'Recorded for GMU.', 'Not recorded: its deadline has passed.', 'Not recorded: GMU has already posted it.', 'Not recorded: its link is not a web address.'], $answers);

        // GMU hears, once each, by portal and email.
        foreach ([$this->coordinator, $this->planning] as $gmu) {
            $this->assertSame(1, GmuNotification::where('user_id', $gmu->id)->where('type', 'calls_found')->count());
        }

        // A second run doesn't bring back what is already waiting.
        $again = app(CallFinder::class)->run();
        $this->assertSame(0, $again->kept);
        $this->assertSame('it is already waiting for GMU', $again->filtered[0]['reason']);
    }

    public function test_a_failed_search_is_recorded_and_gmu_is_told(): void
    {
        Http::fake(['api.anthropic.com/*' => Http::response(['type' => 'error', 'error' => ['type' => 'overloaded_error', 'message' => 'Overloaded']], 529)]);

        $run = app(CallFinder::class)->run();

        $this->assertSame('failed', $run->status);
        $this->assertStringContainsString('Overloaded', $run->error);
        $this->assertSame(1, GmuNotification::where('user_id', $this->coordinator->id)->where('type', 'finder_failed')->count());
        $this->actingAs($this->planning)->get(route('calls.index'))->assertSee('The last call search did not finish');
    }

    public function test_the_command_waits_for_the_switch_and_the_key(): void
    {
        Http::fake();
        config(['services.anthropic.api_key' => null]);
        $this->artisan('gmu:find-calls')->assertSuccessful()->expectsOutputToContain('ANTHROPIC_API_KEY');
        Http::assertNothingSent();
        $this->assertSame(0, FinderRun::count());
    }

    public function test_gmu_posts_a_found_call_from_its_brief_or_dismisses_it(): void
    {
        $donor = $this->donor();
        Http::fake(['api.anthropic.com/*' => Http::sequence()
            ->push($this->recordCalls([$this->brief(['funder' => $donor->name]), $this->brief(['title' => 'Off-topic call', 'link' => 'https://funder.example.org/calls/off'])]))
            ->push($this->done())
            ->push($this->done())]); // and next week, nothing new
        app(CallFinder::class)->run();
        $found = FoundCall::where('title', 'like', 'Implementation%')->sole();
        $off = FoundCall::where('title', 'Off-topic call')->sole();
        $this->assertSame($donor->id, $found->donor_id);

        // Only GMU sees the found calls.
        $this->actingAs($this->planning)->get(route('calls.index'))->assertSee('Found by the call finder')->assertSee($found->title)->assertSee('1 from NIMR');
        $this->actingAs($this->user('pi'))->get(route('calls.index'))->assertDontSee('Found by the call finder');
        $this->actingAs($this->user('pi'))->post(route('found-calls.dismiss', $off), ['reason' => 'x'])->assertForbidden();

        // The form starts from the brief, the facts and the funder's words beside it.
        $this->actingAs($this->planning)->get(route('calls.create', ['found' => $found->id]))->assertOk()
            ->assertSee('Found by the call finder')->assertSee('Each eligible institution may submit only one application.')
            ->assertSee('value="' . $found->title . '"', false)->assertSee('EF-MNH-27');

        $this->actingAs($this->planning)->post(route('calls.store'), [
            'title' => $found->title, 'donor_id' => $donor->id, 'currency' => 'USD', 'deadline' => $found->deadline->toDateString(),
            'interest_deadline' => now()->addDays(5)->toDateString(), 'initiation_type' => 'gmu_posted', 'status' => 'open',
            'proposals_allowed' => 1, 'found_call_id' => $found->id,
        ])->assertSessionHasNoErrors();
        $call = FundingCall::sole();
        $this->assertSame('posted', $found->fresh()->status);
        $this->assertSame($call->id, $found->fresh()->funding_call_id);
        $this->assertSame($found->link, $call->link);

        // Dismissed with a reason, which next week's search reads.
        $this->actingAs($this->coordinator)->post(route('found-calls.dismiss', $off), [])->assertSessionHasErrors('reason');
        $this->actingAs($this->coordinator)->post(route('found-calls.dismiss', $off), ['reason' => 'Only for European institutions.'])->assertSessionHas('success');
        $this->assertSame('dismissed', $off->fresh()->status);
        $this->actingAs($this->planning)->get(route('calls.index'))->assertDontSee('Found by the call finder');

        app(CallFinder::class)->run();
        Http::assertSent(fn (Request $r) => str_contains($r->data()['messages'][0]['content'], 'Off-topic call: Only for European institutions.'));
    }
}
