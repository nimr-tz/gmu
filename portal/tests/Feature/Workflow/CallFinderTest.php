<?php

namespace Tests\Feature\Workflow;

use App\Models\FinderRun;
use App\Models\FoundCall;
use App\Models\FundingCall;
use App\Models\GmuNotification;
use App\Models\User;
use App\Services\CallFinder;
use App\Services\CallPages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\Support\BuildsGrantFixtures;
use Tests\TestCase;

/**
 * The call finder (the owner, 22 Dec 2026): GMU uploads the file its weekly search left, the
 * portal keeps the calls that pass its own checks and says why it left out the rest, and GMU
 * posts a found call or dismisses it with a reason. The funders' pages are faked throughout.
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
        config(['gmu.external_grants' => true, 'gmu.call_finder' => true]);
        $this->coordinator = $this->user('coordinator');
        $this->planning = $this->user('planning_officer');

        // The funder's site: its pages carry the quotes of brief(), set in markup as a real page would.
        Http::preventStrayRequests();
        $this->app->bind(CallPages::class, fn () => new class extends CallPages
        {
            protected function addresses(string $host): array
            {
                return $host === 'intranet.example.org' ? ['10.0.0.5'] : ['93.184.215.14'];
            }
        });
        Http::fake([
            'funder.example.org/calls/removed' => Http::response('Not found', 404),
            'funder.example.org/calls/refused' => Http::response('Forbidden', 403),
            'funder.example.org/calls/moved' => Http::response('', 302, ['Location' => 'http://intranet.example.org/']),
            'funder.example.org/*.pdf' => Http::response('%PDF-1.7', 200, ['Content-Type' => 'application/pdf']),
            'funder.example.org/*' => fn () => Http::response('<html><script>var x = "Never on the page at all";</script><p>Full applications must be received by <b>17:00&nbsp;GMT</b> on '
                . now()->addDays(45)->format('j F Y') . '.</p><p>Awards of up to USD&nbsp;250,000 over 24&#32;months.</p><li>Each eligible institution may submit <em>only one</em> application.</li>'
                . '<p>Applications are made in a single stage. Open to research institutions based in sub-Saharan Africa.</p><p>Up to 1.5 million euros. A pre-proposal is due first. Deadline in spring.</p></html>', 200, ['Content-Type' => 'text/html; charset=utf-8']),
        ]);
    }

    /** One call as the search would write it; every fact stated, every quote showing its value. */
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

    private function file(array $calls, string $name = 'calls-2027-01-04.json'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, json_encode(['searched' => '2027-01-04', 'themes' => ['Malaria'], 'calls' => $calls]));
    }

    /** GMU uploads a file; it is checked as soon as the page has been answered. */
    private function upload(array $calls, ?User $by = null): FinderRun
    {
        $this->actingAs($by ?? $this->coordinator)->post(route('found-calls.upload'), ['file' => $this->file($calls)])->assertSessionHasNoErrors()->assertSessionHas('success');

        return FinderRun::latest('id')->first();
    }

    public function test_the_finder_keeps_what_passes_and_says_why_it_filtered_the_rest(): void
    {
        $this->fundingCall($this->coordinator, ['title' => 'Malaria vector surveillance in East Africa']);

        $run = $this->upload([
            $this->brief(),
            // The search's own words don't show its values: kept, with the facts to check.
            $this->brief(['title' => 'TB vaccine delivery', 'link' => 'https://funder.example.org/calls/tb', 'deadline_quote' => 'Deadline in spring.',
                'amount' => '1500000', 'amount_quote' => 'Up to 1.5 million euros.', 'currency' => 'EUR', 'per_institution' => 'not_stated',
                'per_institution_count' => 0, 'per_institution_quote' => '', 'stages' => 'letter_of_intent_first',
                'loi_deadline' => now()->addDays(10)->toDateString(), 'stages_quote' => 'A pre-proposal is due first.', 'can_nimr_apply' => 'check']),
            $this->brief(['title' => 'Closed already', 'link' => 'https://funder.example.org/calls/old', 'deadline' => now()->subDay()->toDateString()]),
            $this->brief(['title' => 'Malaria vector surveillance in East Africa', 'link' => 'https://other.example.org/x']),
            $this->brief(['title' => 'No link', 'link' => 'see the website']),
            $this->brief(['title' => 'Too late to start', 'link' => 'https://funder.example.org/calls/late', 'stages' => 'letter_of_intent_first', 'loi_deadline' => now()->subDay()->toDateString()]),
        ]);

        $this->assertSame('done', $run->status);
        $this->assertSame(6, $run->found);
        $this->assertSame(2, $run->kept);
        $this->assertNull($run->calls);
        $this->assertEqualsCanonicalizing(
            ['its deadline has passed', 'its first stage has closed', 'GMU has already posted it', 'its link is not a web address'],
            array_column($run->filtered, 'reason'));

        $mnh = FoundCall::where('title', 'like', 'Implementation%')->sole();
        $this->assertSame([], $mnh->toCheck());
        $this->assertSame('1 from NIMR', $mnh->limitLabel());
        $tb = FoundCall::where('title', 'TB vaccine delivery')->sole();
        $this->assertEqualsCanonicalizing(['deadline', 'per_institution', 'stages', 'eligibility'], $tb->toCheck()); // 1.5 million shows the amount; "pre-proposal" without its date does not show the stages
        // It counts down to the first stage, so it comes before one whose only deadline is sooner than its last.
        $this->assertSame(now()->addDays(10)->toDateString(), $tb->firstDeadline()->toDateString());
        $this->assertSame([$tb->id, $mnh->id], \App\Support\GmuWaiting::found()->pluck('model.id')->all());

        // GMU hears, once each, by portal and email.
        foreach ([$this->coordinator, $this->planning] as $gmu) {
            $note = GmuNotification::where('user_id', $gmu->id)->where('type', 'calls_found')->sole();
            $this->assertStringContainsString('1 because its deadline has passed', $note->message);
        }

        // The same call in a later file is skipped, and only the person who uploaded it is told.
        $again = $this->upload([$this->brief()], $this->planning);
        $this->assertSame(0, $again->kept);
        $this->assertSame('it is already waiting for GMU', $again->filtered[0]['reason']);
        $this->assertSame([1, 2], [GmuNotification::where('user_id', $this->coordinator->id)->count(), GmuNotification::where('user_id', $this->planning->id)->count()]);
    }

    public function test_only_gmu_uploads_and_only_a_file_of_found_calls(): void
    {
        $url = route('found-calls.upload');
        $this->actingAs($this->user('pi'))->post($url, ['file' => $this->file([$this->brief()])])->assertForbidden();

        $this->actingAs($this->coordinator)->get(route('calls.index'))->assertSee('Upload found calls');
        $this->post($url)->assertSessionHasErrors('file');
        $this->post($url, ['file' => $this->file([$this->brief()], 'calls.pdf')])->assertSessionHasErrors('file');
        foreach (['not json', '[]', '{"calls":[]}', '{"calls":"x"}', '{"calls":{"title":"x"}}', '{"calls":["x"]}', 'null'] as $bad) {
            $this->post($url, ['file' => UploadedFile::fake()->createWithContent('calls.json', $bad)])->assertSessionHasErrors('file');
        }
        $this->post($url, ['file' => $this->file(array_fill(0, 101, $this->brief()))])->assertSessionHasErrors('file');
        $this->assertSame(0, FinderRun::count());

        // Some editors put a mark at the start of a file.
        $this->post($url, ['file' => UploadedFile::fake()->createWithContent('calls.json', "\xEF\xBB\xBF" . json_encode(['calls' => [$this->brief()]]))])->assertSessionHasNoErrors();
        $this->assertSame(1, FoundCall::count());
    }

    public function test_calls_that_share_a_page_and_new_rounds_are_not_taken_for_the_same_call(): void
    {
        $page = 'https://funder.example.org/calls/mnh-2027';
        $two = [$this->brief(['title' => 'Grant A', 'link' => $page]), $this->brief(['title' => 'Grant B', 'link' => $page])];
        $this->assertSame(2, $this->upload($two)->kept);
        $this->assertSame(0, $this->upload($two)->kept);

        // Reworded, with the same page and deadline: the same call. Another deadline on that page: another call.
        $this->assertSame(0, $this->upload([$this->brief(['title' => 'The A Grant', 'link' => $page])])->kept);
        $this->assertSame(1, $this->upload([$this->brief(['title' => 'Grant C', 'link' => $page, 'deadline' => now()->addDays(90)->toDateString()])])->kept);

        // Next year's round of a call GMU dismissed comes back; this year's does not.
        FoundCall::where('title', 'Grant A')->update(['status' => 'dismissed']);
        $this->assertSame('GMU dismissed it before', $this->upload([$two[0]])->filtered[0]['reason']);
        FoundCall::where('title', 'Grant A')->update(['deadline' => now()->subDay()]);
        $this->assertSame(1, $this->upload([$this->brief(['title' => 'Grant A', 'link' => $page, 'deadline' => now()->addYear()->toDateString()])])->kept);
    }

    public function test_fellowships_and_prizes_are_left_out(): void
    {
        $run = $this->upload([
            $this->brief(['title' => 'Early Career Research Fellowships 2027']),
            $this->brief(['title' => 'NEWTON FELLOWSHIP', 'link' => 'https://funder.example.org/calls/b']),
            $this->brief(['title' => 'Africa Prize 2027', 'link' => 'https://funder.example.org/calls/tb']),
            $this->brief(['title' => 'Early Career Award for child health studies', 'link' => 'https://funder.example.org/calls/off']),
        ]);

        $this->assertSame(['it is a fellowship', 'it is a fellowship', 'it is a prize'], array_column($run->filtered, 'reason'));
        $this->assertSame('Early Career Award for child health studies', FoundCall::sole()->title);
    }

    public function test_nothing_in_the_file_is_taken_on_trust(): void
    {
        $run = $this->upload([
            ['title' => ['a', 'list'], 'link' => ['x'], 'deadline' => 5],
            [],
            $this->brief(['title' => 'Odd but usable', 'status' => 'posted', 'facts' => ['x'], 'donor_id' => 99, 'eligibility' => ['x'], 'per_institution_count' => 'many',
                'sources' => ['javascript://x.org/%0aalert(1)', ['y'], 'https://funder.example.org/calls/mnh-2027/guidelines.pdf']]),
            $this->brief(['title' => 'Script link', 'link' => 'javascript://x.org/%0aalert(1)']),
        ]);

        $this->assertSame(['done', 4, 1], [$run->status, $run->found, $run->kept]);
        $found = FoundCall::sole();
        $this->assertSame(['new', null, 'https://funder.example.org/calls/mnh-2027'], [$found->status, $found->donor_id, $found->link]);
        $this->assertSame(['https://funder.example.org/calls/mnh-2027/guidelines.pdf'], $found->sources);
    }

    public function test_the_daily_search_hands_over_only_what_is_new_with_its_own_key(): void
    {
        $key = str_repeat('k', 40);
        $send = fn (array $calls, ?string $with = null) => $this->postJson('/api/found-calls', ['calls' => $calls], ['Authorization' => 'Bearer ' . ($with ?? $key)]);
        $known = fn () => $this->getJson('/api/found-calls', ['Authorization' => 'Bearer ' . $key])->assertOk()->json();

        // Shut without a key, or with one short enough to guess; and to a wrong key or none.
        $send([$this->brief()])->assertNotFound();
        config(['gmu.finder_key' => 'short']);
        $send([$this->brief()], 'short')->assertNotFound();
        config(['gmu.finder_key' => $key]);
        $send([$this->brief()], 'wrong')->assertUnauthorized();
        $this->getJson('/api/found-calls')->assertUnauthorized();
        $this->assertSame(0, FinderRun::count());

        // New calls are checked and wait for GMU, who are told once.
        $send([$this->brief(), $this->brief(['title' => 'Closed', 'deadline' => now()->subDay()->toDateString()])])->assertStatus(202)->assertJson(['received' => 2]);
        $this->assertSame(1, FoundCall::waiting()->count());
        $told = GmuNotification::count();
        $this->assertGreaterThan(0, $told);

        // The search can see what the portal has and what it left out, so it brings neither again.
        $has = $known();
        $this->assertContains($this->brief()['title'], array_column($has['known'], 'title'));
        $this->assertSame(['title', 'link', 'deadline'], array_keys($has['known'][0]));
        $this->assertSame(['Closed'], array_column($has['left_out'], 'title'));
        $this->assertSame(['done', 2, 1], [$has['last']['status'], $has['last']['received'], $has['last']['new']]);

        // Nothing new: it shows that it ran, and GMU is not disturbed. The same if it repeats a call.
        $send([])->assertStatus(202);
        $send([$this->brief()])->assertStatus(202);
        $this->assertSame([3, 1, $told], [FinderRun::where('status', 'done')->count(), FoundCall::count(), GmuNotification::count()]);
        $this->actingAs($this->coordinator)->get(route('calls.index'))->assertSee('Last search for calls')->assertSee('nothing new');

        // Not a list of calls, or too many.
        $send(['x'])->assertStatus(422);
        $send(array_fill(0, 101, $this->brief()))->assertStatus(422);
        $this->postJson('/api/found-calls', [], ['Authorization' => 'Bearer ' . $key])->assertStatus(422);
        $this->assertSame(3, FinderRun::count());

        // One already being checked: this one waits for the scheduler.
        FinderRun::create(['started_at' => now(), 'status' => 'running', 'filtered' => []]);
        $send([$this->brief(['title' => 'Another', 'link' => 'https://funder.example.org/calls/tb'])])->assertStatus(202);
        $this->assertSame(1, FoundCall::count());
        $this->artisan('gmu:check-found-calls')->assertSuccessful();
        $this->assertSame(2, FoundCall::count());

        config(['gmu.call_finder' => false]);
        $send([$this->brief()])->assertNotFound();
    }

    public function test_an_upload_cut_short_is_finished_by_the_scheduler(): void
    {
        $run = FinderRun::create(['started_at' => now(), 'status' => 'running', 'requested_by' => $this->coordinator->id, 'filtered' => [], 'calls' => [$this->brief()]]);

        // Being checked now: left alone, and a second file waits its turn.
        $this->artisan('gmu:check-found-calls')->assertSuccessful();
        $this->assertSame(0, FoundCall::count());
        $this->actingAs($this->coordinator)->get(route('calls.index'))->assertSee('Checking found calls')->assertDontSee('Upload found calls');
        $this->post(route('found-calls.upload'), ['file' => $this->file([$this->brief()])])->assertSessionHas('error');
        $this->assertSame(1, FinderRun::count());

        // It has not moved for a while, so it died: the rest is checked, once.
        $this->travel(FinderRun::QUIET_MINUTES + 1)->minutes();
        $this->artisan('gmu:check-found-calls')->assertSuccessful();
        $this->artisan('gmu:check-found-calls')->assertSuccessful();
        $this->assertSame(['done', 1], [$run->fresh()->status, $run->fresh()->kept]);
        $this->assertSame(1, GmuNotification::where('user_id', $this->coordinator->id)->where('type', 'calls_found')->count());
    }

    public function test_gmu_posts_a_found_call_from_its_brief_or_dismisses_it(): void
    {
        $donor = $this->donor();
        $this->upload([$this->brief(['funder' => $donor->name]), $this->brief(['title' => 'Off-topic call', 'link' => 'https://funder.example.org/calls/off'])]);
        $found = FoundCall::where('title', 'like', 'Implementation%')->sole();
        $off = FoundCall::where('title', 'Off-topic call')->sole();
        $this->assertSame($donor->id, $found->donor_id);

        // Only GMU sees the found calls: on its dashboard, with a pointer on the calls page.
        $this->actingAs($this->planning)->get(route('dashboard', ['pile' => 'found']))->assertOk()->assertSee('Check found calls')->assertSee($found->title)
            ->assertSee('Each eligible institution may submit only one application.');
        $this->actingAs($this->planning)->get(route('calls.index'))->assertSee('2 found calls to check');
        $staff = $this->user('pi');
        $this->actingAs($staff)->get(route('calls.index'))->assertDontSee('found calls to check');
        $this->actingAs($staff)->get(route('found-calls.show', $found))->assertForbidden();
        $this->actingAs($staff)->post(route('found-calls.post', $found), [])->assertForbidden();
        $this->actingAs($staff)->post(route('found-calls.dismiss', $off), ['reason' => 'x'])->assertForbidden();

        // First the facts, with the funder's words; the posting form only once every one is checked.
        $this->actingAs($this->planning)->get(route('found-calls.show', $found))->assertOk()
            ->assertSee('Each eligible institution may submit only one application.')->assertSee('It matches the page')->assertDontSee('Post funding call');
        $this->checkAll($found);
        $this->get(route('found-calls.show', $found))->assertOk()->assertSee('Post funding call')->assertSee('Checked by ' . $this->planning->name)
            ->assertSee('value="' . $found->title . '"', false)->assertSee('EF-MNH-27');

        $form = $this->form($found, ['donor_id' => $donor->id]);
        $this->post(route('found-calls.post', $found), ['title' => ''] + $form)->assertSessionHasErrors('title');
        $this->assertSame('new', $found->fresh()->status);
        $this->post(route('found-calls.post', $found), $form)->assertSessionHasNoErrors()->assertRedirect(route('dashboard', ['pile' => 'found', 'call' => $off->id]));
        $call = FundingCall::sole();
        $this->assertSame(['posted', $call->id], [$found->fresh()->status, $found->fresh()->funding_call_id]);
        $this->assertSame($found->link, $call->link);
        $this->assertSame(1, GmuNotification::where('user_id', $staff->id)->where('type', 'new_call')->count());
        $this->actingAs($staff)->get(route('calls.show', $call))->assertSee($found->link);
        // Pressed twice, it is posted once.
        $this->actingAs($this->planning)->post(route('found-calls.post', $found), $form)->assertSessionHas('error');
        $this->assertSame(1, FundingCall::count());

        // Dismissed with a reason, and never brought back.
        $this->actingAs($this->coordinator)->post(route('found-calls.dismiss', $off), [])->assertSessionHasErrors('reason');
        $this->actingAs($this->coordinator)->post(route('found-calls.dismiss', $off), ['reason' => 'Only for European institutions.'])->assertSessionHas('success');
        $this->assertSame('dismissed', $off->fresh()->status);
        $this->actingAs($this->planning)->get(route('dashboard'))->assertDontSee('Check found calls');

        $again = $this->upload([$this->brief(['title' => 'Off-topic call', 'link' => 'https://funder.example.org/calls/off'])]);
        $this->assertSame('GMU dismissed it before', $again->filtered[0]['reason']);
    }

    public function test_the_portal_opens_the_link_and_looks_for_the_words_itself(): void
    {
        $run = $this->upload([
            $this->brief(['title' => 'Real page']),
            $this->brief(['title' => 'Invented words', 'link' => 'https://funder.example.org/calls/b', 'eligibility_quote' => 'Open to every institute in Tanzania without conditions.',
                'amount' => '15000000', 'amount_quote' => 'Up to 15 million euros.', 'stages_quote' => 'Never on the page at all']),
            $this->brief(['title' => 'Removed', 'link' => 'https://funder.example.org/calls/removed']),
            $this->brief(['title' => 'Refused', 'link' => 'https://funder.example.org/calls/refused']),
            $this->brief(['title' => 'Inside the office', 'link' => 'https://funder.example.org/calls/moved']),
            $this->brief(['title' => 'Local', 'link' => 'http://intranet.example.org/calls']),
        ]);

        $this->assertSame(3, $run->kept);
        $this->assertSame(['its link leads to no page', 'its link is not a public web page', 'its link is not a public web page'], array_column($run->filtered, 'reason'));
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'intranet.example.org'));
        $this->assertSame([], FoundCall::where('title', 'Real page')->sole()->toCheck());

        // Words not on the page, 15 for 1.5, and words only in a script: each is for GMU to check.
        $invented = FoundCall::where('title', 'Invented words')->sole();
        $this->assertEqualsCanonicalizing(['eligibility', 'amount', 'stages'], $invented->toCheck());
        $this->assertStringContainsString('did not find these words', $invented->facts['eligibility']['why']);

        // A site that turns the portal away proves nothing: the call is kept, every fact to check.
        $refused = FoundCall::where('title', 'Refused')->sole();
        $this->assertEqualsCanonicalizing(array_keys(FoundCall::FACTS), $refused->toCheck());
        $this->actingAs($this->planning)->get(route('found-calls.show', $refused))
            ->assertSee('The portal could not open this page')->assertSee('could not read the funder’s page');
    }

    public function test_a_found_call_is_posted_only_once_every_fact_is_checked(): void
    {
        $this->upload([
            $this->brief(['funder' => 'New Funder']),
            $this->brief(['title' => 'The same call, named by another page', 'funder' => 'New Funder', 'link' => 'https://funder.example.org/calls/off', 'amount' => '', 'amount_quote' => '']),
        ]);
        [$found, $twin] = [FoundCall::where('title', 'like', 'Implementation%')->sole(), FoundCall::where('title', 'like', 'The same call%')->sole()];
        $check = fn (FoundCall $f, array $data) => $this->post(route('found-calls.check', $f), $data);

        // The desk is for reading: the way on is to check, never to post.
        $this->actingAs($this->coordinator)->get(route('dashboard', ['pile' => 'found']))->assertOk()
            ->assertSee('Check the facts')->assertSee('Not checked yet')->assertSee('This may be the same call as')->assertDontSee('action="' . route('found-calls.post', $found) . '"', false)->assertDontSee('Post funding call');

        // Neither posted nor kept as a draft before the checks, whatever is sent.
        foreach (['open', 'draft'] as $status) {
            $this->post(route('found-calls.post', $found), $this->form($found, ['status' => $status]))->assertRedirect(route('found-calls.show', $found))->assertSessionHas('error');
        }
        $this->assertSame(0, FundingCall::count());

        // One fact at a time, with who checked it; on to the next one.
        $check($found, ['fact' => 'link', 'link' => $found->link])->assertRedirect(route('found-calls.show', [$found, 'step' => 'check']) . '#fact-deadline');
        $this->assertSame($this->coordinator->name, $found->refresh()->checked('link')['name']);
        $this->assertTrue($found->fact('link')['confirmed']);

        // Mistakes are refused, and the fact stays unchecked.
        $check($found, ['fact' => 'nothing'])->assertSessionHasErrors('fact');
        $check($found, ['fact' => 'deadline', 'deadline' => now()->subDay()->toDateString()])->assertSessionHasErrors('deadline');
        $check($found, ['fact' => 'stages', 'stages' => 'letter_of_intent_first'])->assertSessionHasErrors('loi_deadline');
        $check($found, ['fact' => 'eligibility', 'eligibility' => ''])->assertSessionHasErrors('eligibility');
        $check($found, ['fact' => 'amount', 'amount' => '5000'])->assertSessionHasErrors('currency');
        $this->assertCount(5, $found->refresh()->leftToCheck());

        // A correction replaces what the search had, and keeps it on record. An unchanged one keeps the funder's words.
        $later = now()->addDays(60);
        $check($found, ['fact' => 'deadline', 'deadline' => $later->toDateString()]);
        $check($found, ['fact' => 'amount', 'amount' => '250000', 'currency' => 'usd']);
        $check($found, ['fact' => 'per_institution', 'per_institution' => 'limited', 'per_institution_count' => '2']);
        $check($found, ['fact' => 'stages', 'stages' => 'one']);
        $this->assertSame([$later->format('j M Y'), now()->addDays(45)->format('j M Y')], [$found->refresh()->fact('deadline')['value'], $found->fact('deadline')['was']]);
        $this->assertNotEmpty($found->fact('amount')['quote']);
        $this->assertSame(['eligibility'], $found->leftToCheck());
        $this->get(route('found-calls.show', $found))->assertSee('Yes, NIMR can apply')->assertSee('The search had:')->assertDontSee('Post funding call');
        $check($found, ['fact' => 'eligibility', 'eligibility' => 'Public research institutes in Africa.'])->assertRedirect(route('found-calls.show', $found));

        // Undone, it cannot be posted; a different page undoes the rest.
        $check($found, ['fact' => 'amount', 'undo' => '1']);
        $this->assertSame(['amount'], $found->refresh()->leftToCheck());
        $check($found, ['fact' => 'amount', 'amount' => '250000', 'currency' => 'USD']);

        // What was checked is what staff get, even if something else is sent.
        $this->post(route('found-calls.post', $found), $this->form($found, ['deadline' => now()->addDays(9)->toDateString(), 'link' => 'https://elsewhere.example.org', 'eligibility' => 'Anyone', 'estimated_budget' => 1]))
            ->assertSessionHasNoErrors()->assertRedirect(route('dashboard', ['pile' => 'found']));
        $call = FundingCall::sole();
        $this->assertSame([$found->title, 'New Funder', $found->link, 250000.0, 'USD', 'Public research institutes in Africa. Limit per institution: 2.'],
            [$call->title, $call->donor->name, $call->link, (float) $call->estimated_budget, $call->currency, $call->eligibility]);
        $this->assertTrue($call->deadline->isSameDay($later));
        $check($found, ['fact' => 'stages', 'stages' => 'one'])->assertSessionHas('error');

        // A record from before every fact was kept still opens, and "the funder does not say" is an answer.
        $twin->update(['facts' => ['deadline' => $twin->facts['deadline']]]);
        $this->get(route('dashboard', ['pile' => 'found', 'call' => $twin->id]))->assertOk()->assertSee($twin->title);
        $check($twin, ['fact' => 'amount', 'amount' => '', 'currency' => 'USD']);
        $this->get(route('found-calls.show', $twin))->assertOk()->assertSee('The funder does not say');
        $check($twin, ['fact' => 'link', 'link' => 'https://funder.example.org/calls/tb']);
        $this->assertSame(['link'], array_keys($twin->refresh()->checks));

        $this->actingAs($this->user('pi'))->post(route('found-calls.check', $twin), ['fact' => 'link', 'link' => $twin->link])->assertForbidden();
    }

    /** GMU confirms every fact as the search gave it. */
    private function checkAll(FoundCall $found): void
    {
        foreach (array_keys(FoundCall::FACTS) as $fact) {
            $this->post(route('found-calls.check', $found), ['fact' => $fact] + collect($found->only(['link', 'per_institution', 'per_institution_count', 'stages', 'eligibility', 'amount', 'currency']))->all()
                + ['deadline' => $found->deadline->toDateString(), 'loi_deadline' => $found->loi_deadline?->toDateString()])->assertSessionHasNoErrors();
        }
        $this->assertTrue($found->refresh()->ready());
    }

    /** What GMU posts from the form for a found call. */
    private function form(FoundCall $found, array $over = []): array
    {
        return $over + ['title' => $found->title, 'donor_id' => 'new', 'currency' => 'USD', 'deadline' => $found->deadline->toDateString(),
            'link' => $found->link, 'initiation_type' => 'gmu_posted', 'status' => 'open'];
    }

    public function test_it_works_on_its_own_switch_while_the_donor_pages_are_off(): void
    {
        config(['gmu.external_grants' => false]);
        // Even before the first seed grant call, GMU lands where it can upload.
        $this->actingAs($this->coordinator)->get(route('dashboard'))->assertOk()->assertSee('Upload found calls');
        $this->seed(\Database\Seeders\SeedGrantCallSeeder::class);
        $run = FinderRun::create(['started_at' => now(), 'status' => 'done', 'finished_at' => now(), 'filtered' => []]);
        app(CallFinder::class)->take($this->brief(), $run);
        $found = FoundCall::sole();
        $this->assertNull($found->donor_id);

        $this->actingAs($this->coordinator)->get(route('dashboard'))->assertOk()->assertSee('Check found calls')->assertSee('Upload found calls')->assertDontSee(route('calls.create'));
        $this->checkAll($found);
        $this->get(route('found-calls.show', $found))->assertOk()->assertSee('saved as a draft')->assertSee('as a new donor')->assertDontSee(route('donors.create'));

        // Asking for "open" makes no difference: staff could not open it, so nobody is told.
        $staff = $this->user('pi');
        $this->post(route('found-calls.post', $found), $this->form($found))->assertSessionHasNoErrors();
        $call = FundingCall::sole();
        $this->assertSame(['draft', 'Example Foundation'], [$call->status, $call->donor->name]);
        $this->assertSame(0, GmuNotification::where('user_id', $staff->id)->count());
    }

    public function test_switched_off_nothing_of_it_shows_or_runs(): void
    {
        $run = FinderRun::create(['started_at' => now(), 'status' => 'done', 'finished_at' => now(), 'filtered' => []]);
        app(CallFinder::class)->take($this->brief(), $run);
        config(['gmu.call_finder' => false]);

        $this->actingAs($this->coordinator)->get(route('dashboard'))->assertOk()->assertDontSee('Check found calls')->assertDontSee('Upload found calls');
        $this->get(route('calls.index'))->assertOk()->assertDontSee('to check');
        $this->get(route('found-calls.show', FoundCall::sole()))->assertNotFound();
        $this->post(route('found-calls.upload'))->assertNotFound();
        $this->artisan('gmu:check-found-calls')->assertSuccessful();
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'anthropic'));
    }
}
