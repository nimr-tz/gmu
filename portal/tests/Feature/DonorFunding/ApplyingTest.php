<?php

namespace Tests\Feature\DonorFunding;

use App\Models\CallTip;
use App\Models\Donor;
use App\Models\DonorApplication as A;
use App\Models\DonorPerson;
use App\Models\DonorRequest;
use App\Models\FundingCall;
use App\Models\GmuNotification;
use App\Models\RegularCall;
use App\Models\Role;
use App\Models\User;
use App\Services\DonorFunding\Applying;
use App\Support\DonorTime;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoDataSeeder;
use Database\Seeders\DonorApplyingDemoSeeder;
use Database\Seeders\RolesAndAdminSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Applying for donor funding, as agreed with the owner on 24 Dec 2026. */
class ApplyingTest extends TestCase
{
    use RefreshDatabase;

    private User $gmu;
    private User $lead;
    private User $mate;
    private User $scientist;
    private User $finance;
    private User $drcp;
    private User $dg;

    protected function setUp(): void
    {
        parent::setUp();
        config(['gmu.external_grants' => true]);
        Storage::fake('local');
        Mail::fake();
        $this->seed(RolesAndAdminSeeder::class);
        foreach (['gmu' => 'coordinator', 'lead' => 'pi', 'mate' => 'pi', 'scientist' => 'pi', 'finance' => 'finance_officer', 'drcp' => 'drcp', 'dg' => 'dg'] as $key => $role) {
            $this->$key = $this->person($key, $role);
        }
    }

    private function person(string $name, string $role = 'pi'): User
    {
        $user = User::factory()->create(['name' => ucfirst($name) . ' Person', 'email' => $name . '@example.test', 'is_active' => true, 'role_id' => Role::where('name', $role)->value('id')]);
        $user->forceFill(['reviewer_agreed_at' => now()])->save();

        return $user->fresh();
    }

    private function fund(int $days = 90, ?int $allowed = null): FundingCall
    {
        $donor = Donor::firstOrCreate(['name' => 'Secret Donor Trust'], ['type' => 'foundation']);

        return FundingCall::create(['title' => 'Hidden call on vaccines', 'donor_id' => $donor->id, 'posted_by' => $this->gmu->id, 'currency' => 'USD', 'deadline' => today()->addDays($days), 'initiation_type' => 'gmu_posted', 'status' => 'open', 'applications_allowed' => $allowed]);
    }

    private function doc(string $name = 'file.pdf'): UploadedFile { return UploadedFile::fake()->create($name, 20, 'application/pdf'); }

    private function drafted(?FundingCall $call = null, ?User $lead = null): A
    {
        $lead ??= $this->lead;
        $a = app(Applying::class)->lead($lead, $call ?? $this->fund(), null, [$this->mate->id]);
        $this->actingAs($this->mate)->post(route('donor.applications.ask.answer', $a), ['yes' => 1])->assertRedirect();
        $this->actingAs($lead)->post(route('donor.applications.draft', $a))->assertSessionHas('success');
        foreach (array_keys(A::FILES) as $kind) {
            $this->post(route('donor.applications.files.store', $a), ['kind' => $kind, 'file' => $this->doc()])->assertSessionHas('success');
        }
        $this->patch(route('donor.applications.details', $a), ['title' => 'Cold boxes that report', 'amount' => 200000, 'currency' => 'USD', 'years' => 2])->assertSessionHas('success');

        return $a->fresh();
    }

    private function reviewing(?FundingCall $call = null, ?User $lead = null): A
    {
        $a = $this->drafted($call, $lead);
        $this->post(route('donor.applications.send', $a))->assertSessionHas('success');
        $this->actingAs($this->gmu)->post(route('donor.proposals.reviewers', $a), ['science' => $this->scientist->id, 'budget' => $this->finance->id])->assertSessionHas('success');

        return $a->fresh();
    }

    private function checking(?FundingCall $call = null, ?User $lead = null): A
    {
        $a = $this->reviewing($call, $lead);
        foreach ($a->reviews as $r) {
            $this->actingAs($r->reviewer)->post(route('donor.reviews.save', $r), ['comments' => ['Improve section ' . $r->kind], 'send' => 1])->assertSessionHas('success');
        }
        $this->actingAs($this->gmu)->post(route('donor.proposals.comments', $a))->assertSessionHas('success');
        $a = $a->fresh();
        $this->travel(1)->minutes();
        $this->actingAs($lead ?? $this->lead)->post(route('donor.applications.files.store', $a), ['kind' => 'proposal', 'file' => $this->doc()]);
        $this->post(route('donor.applications.answers', $a), ['answers' => $a->comments()->mapWithKeys(fn ($c) => [$c->id => 'Done'])->all(), 'send' => 1])->assertSessionHas('success');

        return $a->fresh();
    }

    public function test_the_time_is_shared_out_as_agreed(): void
    {
        $time = DonorTime::between(CarbonImmutable::parse('2026-12-24'), CarbonImmutable::parse('2027-02-22'));
        $this->assertSame(['team' => '30 Dec', 'draft' => '25 Jan', 'reviews' => '1 Feb', 'changes' => '5 Feb', 'up' => '8 Feb', 'drcp' => '11 Feb', 'dg' => '16 Feb', 'closes' => '22 Feb'], array_map(fn ($d) => $d->format('j M'), $time->dates));

        // Whatever the length, no step ends before the one before it.
        foreach ([1, 3, 7, 10, 14, 18, 21, 32, 45, 99, 180, 365] as $days) {
            $dates = array_values(DonorTime::between(today(), today()->addDays($days))->dates);
            for ($i = 1; $i < count($dates); $i++) {
                $this->assertTrue($dates[$i]->gte($dates[$i - 1]), "{$days} days, step {$i}");
            }
        }
    }

    public function test_the_whole_way_from_applying_to_the_donor(): void
    {
        $call = $this->fund();
        $this->actingAs($this->lead)->get(route('calls.show', $call))->assertOk()->assertSee('I’m applying');
        $this->post(route('donor.apply.store', $call), ['how' => 'team', 'people' => [$this->mate->id]])->assertSessionHas('success');
        A::query()->delete();

        $a = $this->checking($call);
        $this->assertSame(A::CHECKING, $a->status);
        $this->actingAs($this->gmu)->post(route('donor.proposals.up', $a))->assertSessionHas('success');
        $this->actingAs($this->dg)->get(route('dashboard'))->assertOk()->assertSee('Nothing is waiting for you');
        $this->actingAs($this->drcp)->get(route('dashboard'))->assertOk()->assertSee('1 proposal is waiting for you')->assertSee('Cold boxes that report');
        $this->post(route('donor.approvals.approve'), ['applications' => [$a->id]])->assertSessionHas('success');
        $this->assertSame(A::DG, $a->fresh()->status);
        $this->actingAs($this->dg)->post(route('donor.approvals.approve'), ['applications' => [$a->id]])->assertSessionHas('success');
        $this->actingAs($this->gmu)->post(route('donor.proposals.hand-out', $a))->assertSessionHas('error');   // no letter yet
        $this->post(route('donor.proposals.letter', $a), ['file' => $this->doc('letter.pdf')])->assertSessionHas('success');
        $this->post(route('donor.proposals.hand-out', $a))->assertSessionHas('success');

        $zip = $this->actingAs($this->lead)->get(route('donor.applications.everything', $a))->assertOk()->streamedContent();
        $this->assertStringStartsWith("PK\x03\x04", $zip);
        $this->assertStringContainsString('Letter of support.pdf', $zip);
        $this->post(route('donor.applications.applied', $a))->assertSessionHas('success');
        $this->assertSame(A::APPLIED, $a->fresh()->status);
        $this->assertSame(2, $a->fresh()->file('proposal')->version);
    }

    public function test_gmu_and_the_team_see_comments_only_when_sent_and_never_a_reviewers_name(): void
    {
        $a = $this->reviewing();
        $this->freezeSecond();   // a file from the same second as the comments is not a new version
        [$one, $two] = $a->reviews;
        $this->actingAs($one->reviewer)->postJson(route('donor.reviews.save', $one), ['comments' => ['Half a thought']])->assertOk();
        $this->actingAs($this->gmu)->get(route('donor.proposals.show', $a))->assertOk()->assertDontSee('Half a thought');
        $this->post(route('donor.proposals.comments', $a))->assertSessionHas('error');

        $this->actingAs($one->reviewer)->post(route('donor.reviews.save', $one), ['comments' => ['Add a sample size'], 'send' => 1]);
        $this->actingAs($two->reviewer)->get(route('donor.reviews.show', $two))->assertOk()->assertDontSee('Add a sample size');
        $this->actingAs($this->lead)->get(route('donor.applications.show', $a))->assertOk()->assertDontSee('Add a sample size');
        $this->actingAs($two->reviewer)->post(route('donor.reviews.save', $two), ['comments' => ['Add overhead'], 'send' => 1]);
        $this->actingAs($this->gmu)->post(route('donor.proposals.comments', $a));

        $page = $this->actingAs($this->lead)->get(route('donor.applications.show', $a))->assertOk()->assertSee('Add a sample size')->assertSee('Add overhead');
        $page->assertDontSee($this->scientist->name)->assertDontSee($this->finance->name);
        $this->assertFalse(GmuNotification::where('user_id', $this->lead->id)->get()->contains(fn ($n) => str_contains($n->title . $n->message, $this->scientist->name)));
        // Nothing goes back until every comment is answered and something new is uploaded.
        $this->post(route('donor.applications.answers', $a), ['answers' => [], 'send' => 1])->assertSessionHas('error');
        $this->travel(1)->minutes();
        $all = $a->fresh()->comments()->mapWithKeys(fn ($c) => [$c->id => 'Done'])->all();
        $this->post(route('donor.applications.answers', $a), ['answers' => $all, 'send' => 1])->assertSessionHas('error');
        $this->assertSame(A::ANSWERING, $a->fresh()->status);
    }

    public function test_going_back_gives_half_the_days_left_and_stops_when_there_is_no_time(): void
    {
        $a = $this->checking();
        $days = $a->time()->returnDays();
        $this->assertSame((int) ceil(CarbonImmutable::today()->diffInDays($a->time()->dates['up']) / 2), $days);
        $this->actingAs($this->gmu)->post(route('donor.proposals.back', $a), ['why' => 'One table is missing'])->assertSessionHas('success');
        $this->assertSame(today()->addDays($days)->toDateString(), $a->fresh()->due_on->toDateString());

        $a->refresh()->update(['status' => A::CHECKING]);
        $this->travelTo($a->time()->dates['up']->subDay()->setTime(9, 0));
        $this->actingAs($this->gmu)->get(route('donor.proposals.show', $a))->assertSee('no time left to send it back');
        $this->post(route('donor.proposals.back', $a), ['why' => 'Again'])->assertSessionHas('error');
    }

    public function test_a_consortium_is_only_gmus_to_see(): void
    {
        $this->actingAs($this->lead)->post(route('donor.tell.store'), ['how' => 'consortium', 'call_title' => 'Private network call', 'consortium_lead' => 'Makerere University', 'nimr_part' => 'Test samples', 'closes_on' => today()->addDays(30)->toDateString(),
            'needs_people' => 1, 'needs' => '1 biostatistician', 'topic' => 'Work with Makerere University', 'reply_by' => today()->addDays(5)->toDateString()])->assertSessionHasErrors('topic');
        $this->post(route('donor.tell.store'), ['how' => 'consortium', 'call_title' => 'Private network call', 'consortium_lead' => 'Makerere University', 'nimr_part' => 'Test samples', 'closes_on' => today()->addDays(30)->toDateString(),
            'needs_people' => 1, 'needs' => '1 biostatistician', 'topic' => 'Vaccine storage', 'reply_by' => today()->addDays(5)->toDateString()])->assertSessionHas('success');
        $a = A::first();

        $this->actingAs($this->mate)->get(route('donor.teams'))->assertOk()->assertSee('Vaccine storage')->assertDontSee('Makerere')->assertDontSee('Private network')->assertDontSee($this->lead->name);
        $this->get(route('donor.applications.show', $a))->assertForbidden();
        $this->actingAs($this->drcp)->get(route('donor.approvals.index'))->assertOk()->assertDontSee('Private network');
        // GMU's jobs are on GMU's desk alone: the approvers and Finance have theirs.
        foreach ([$this->drcp, $this->dg, $this->finance] as $other) {
            $this->actingAs($other)->get(route('dashboard'))->assertOk()->assertDontSee('Private network')->assertDontSee('Check NIMR')->assertDontSee('Calls colleagues saw');
        }
        $this->actingAs($this->gmu)->get(route('donor.proposals.show', $a))->assertOk()->assertSee('Makerere');

        $this->actingAs($this->mate)->post(route('donor.teams.offer', DonorRequest::first()), ['brings' => 'Ten years of statistics'])->assertSessionHas('success');
        foreach (array_keys(A::PART_FILES) as $kind) {
            $this->actingAs($this->lead)->post(route('donor.applications.files.store', $a), ['kind' => $kind, 'file' => $this->doc()]);
        }
        $this->post(route('donor.applications.send', $a))->assertSessionHas('success');
        $this->actingAs($this->gmu)->post(route('donor.proposals.part', $a), ['yes' => 1])->assertSessionHas('success');
        $this->assertSame(A::READY, $a->fresh()->status);
        $this->assertSame(0, GmuNotification::whereIn('user_id', [$this->drcp->id, $this->dg->id])->count());
        // The person who offered never learns the call from their notices.
        $this->assertFalse(GmuNotification::where('user_id', $this->mate->id)->get()->contains(fn ($n) => str_contains($n->title . $n->message, 'Private network') || str_contains($n->message, 'Makerere')));
    }

    public function test_gmu_never_picks_between_two_leads(): void
    {
        $call = $this->fund(90, 1);
        $a = $this->checking($call);
        $b = app(Applying::class)->lead($this->person('rival'), $call);
        $this->actingAs($this->gmu)->post(route('donor.proposals.up', $a))->assertSessionHas('error');
        $this->get(route('donor.calls.applying', $call))->assertOk()->assertSee('Bring them together')->assertDontSee('Rival Person leads');
        $this->post(route('donor.calls.invite', $call))->assertSessionHas('success');
        $this->post(route('donor.calls.to-drcp', $call))->assertSessionHas('success');
        $this->actingAs($this->drcp)->get(route('donor.approvals.index'))->assertOk()->assertSee('Who leads for NIMR?');
        $this->post(route('donor.approvals.settle', $call), ['application' => $a->id])->assertSessionHas('success');
        $this->assertSame(A::CLOSED, $b->fresh()->status);
        $this->assertTrue($a->fresh()->includes($b->lead));
        $this->assertFalse($call->fresh()->hasTooMany());
    }

    public function test_the_lead_can_hand_over_and_gmu_checks_the_new_lead(): void
    {
        $a = $this->drafted();
        $this->actingAs($this->lead)->post(route('donor.applications.hand-over', $a), ['to' => $this->mate->id])->assertSessionHas('success');
        $this->assertSame($this->lead->id, $a->fresh()->lead_id);
        $this->actingAs($this->mate)->get(route('donor.applications.show', $a))->assertOk()->assertSee('take over as lead');
        $this->post(route('donor.applications.hand-over.answer', $a), ['yes' => 1])->assertSessionHas('success');
        $a = $a->fresh();
        $this->assertSame($this->mate->id, $a->lead_id);
        $this->assertTrue($a->includes($this->lead));
        $this->actingAs($this->gmu)->get(route('donor.proposals.show', $a))->assertSee('is the new lead');
        $this->post(route('donor.proposals.lead-checked', $a))->assertSessionHas('success');
        $this->assertNull($a->fresh()->lead_unchecked_at);
    }

    public function test_nobody_handles_or_reads_what_is_not_theirs(): void
    {
        $a = $this->reviewing();
        $file = $a->file('cvs');
        $stranger = $this->person('stranger');
        $this->actingAs($stranger)->get(route('donor.applications.show', $a))->assertForbidden();
        $this->get(route('donor.applications.files.show', [$a, $file]))->assertForbidden();
        $this->get(route('donor.proposals.show', $a))->assertForbidden();
        $this->get(route('donor.reviews.show', $a->reviews->first()))->assertForbidden();
        $this->actingAs($this->finance)->get(route('donor.applications.files.show', [$a, $file]))->assertForbidden();   // CVs are the scientist's to read
        $this->actingAs($this->scientist)->get(route('donor.applications.files.show', [$a, $file]))->assertOk();
        $this->actingAs($this->drcp)->get(route('donor.applications.files.show', [$a, $file]))->assertForbidden();   // not sent up yet
        $this->actingAs($this->mate)->post(route('donor.applications.send', $a))->assertForbidden();   // the lead's to send

        // GMU's own: a colleague handles it. A teammate cannot review it.
        $a->people()->create(['user_id' => $this->gmu->id, 'state' => 'on']);
        $this->actingAs($this->gmu)->get(route('donor.proposals.show', $a))->assertForbidden();
        $other = $this->drafted($this->fund());
        $this->actingAs($this->lead)->post(route('donor.applications.send', $other));
        $this->actingAs($this->gmu)->post(route('donor.proposals.reviewers', $other), ['science' => $this->mate->id, 'budget' => $this->finance->id])->assertSessionHas('error');
    }

    public function test_someone_who_offers_to_a_call_is_picked_by_a_lead(): void
    {
        $call = $this->fund();
        $this->actingAs($this->mate)->post(route('donor.apply.store', $call), ['how' => 'join', 'brings' => 'I know the data very well'])->assertSessionHas('success');
        $a = app(Applying::class)->lead($this->lead, $call);
        $this->actingAs($this->lead)->get(route('donor.applications.show', $a))->assertOk()->assertSee('I know the data very well');
        $this->post(route('donor.applications.pick', [$a, DonorPerson::first()]))->assertSessionHas('success');
        $this->assertTrue($a->fresh()->includes($this->mate));
    }

    public function test_a_colleague_who_tells_gmu_about_a_call_always_hears_back(): void
    {
        $this->travelTo('2026-12-24 10:00');   // a Thursday: two working days end on Monday
        $this->actingAs($this->lead)->post(route('donor.tell.store'), ['how' => 'seen', 'link' => 'https://www.example.org/call'])->assertRedirect(route('donor.tell'));
        $tip = CallTip::first();
        $this->assertSame('2026-12-28', $tip->answer_by->toDateString());
        $this->actingAs($this->gmu)->get(route('donor.tips.index'))->assertOk()->assertSee('example.org');
        $this->post(route('donor.tips.answer', $tip), ['posted' => 0, 'answer' => 'Only universities can apply.'])->assertSessionHas('success');
        $this->assertTrue(GmuNotification::where('user_id', $this->lead->id)->where('message', 'like', '%Only universities%')->exists());
    }

    public function test_dates_are_reminded_once_and_regular_calls_two_months_before(): void
    {
        $this->travelTo('2026-12-24 10:00');
        $a = $this->drafted();
        $regular = RegularCall::create(['title' => 'Every March', 'donor_name' => 'A donor', 'months' => [3]]);
        $regular->watchers()->attach($this->mate);
        $told = fn ($type) => GmuNotification::where('type', $type)->count();
        $this->artisan('gmu:donor-dates')->assertSuccessful();
        $this->assertSame([0, 0], [$told('donor_regular'), $told('donor_late')]);
        $this->travelTo('2027-01-02 07:10');
        $this->artisan('gmu:donor-dates');
        $this->artisan('gmu:donor-dates');
        $this->assertSame(1, $told('donor_regular'));
        $this->travelTo($a->due_on->copy()->addDay()->setTime(7, 10));
        $this->artisan('gmu:donor-dates');
        $this->artisan('gmu:donor-dates');
        $this->assertSame(1, $told('donor_late'));
    }

    public function test_the_donor_pages_are_closed_while_donor_funding_is_off(): void
    {
        config(['gmu.external_grants' => false]);
        $this->actingAs($this->lead)->get('/donor/teams')->assertNotFound();
        $this->get(route('dashboard'))->assertOk()->assertDontSee('Seen a call');
    }

    /** Every page, as everyone who may open it, with an application at every stage. */
    public function test_every_page_opens_at_every_stage(): void
    {
        $this->seed([DemoDataSeeder::class, DonorApplyingDemoSeeder::class]);
        User::query()->update(['reviewer_agreed_at' => now()]);
        $who = fn ($handle) => User::where('email', $handle)->firstOrFail();
        $open = function (User $user, string $url) {
            $response = $this->actingAs($user)->get($url);
            $this->assertSame(200, $response->status(), $user->email . ' ' . $url . ' ' . ($response->exception?->getMessage() ?? ''));
            $this->assertDoesNotMatchRegularExpression('/seed grant|express your interest/i', strip_tags($response->getContent()), $url);
        };
        foreach (A::with(['lead', 'people.user', 'reviews.reviewer'])->get() as $a) {
            $open($a->lead, route('donor.applications.show', $a));
            $a->isConsortium() || $open($a->lead, route('donor.applications.time', $a));
            foreach ($a->team() as $p) {
                $open($p->user, route('donor.applications.show', $a));
            }
            foreach ($a->reviewers() as $r) {
                $open($r->reviewer, route('donor.reviews.show', $r));
            }
            $open($who('coordinator@nimr.or.tz'), route('donor.proposals.show', $a));
        }
        foreach (FundingCall::all() as $call) {
            $open($who('rose@demo.nimr.or.tz'), route('calls.show', $call));
            $call->status === 'open' && $open($who('rose@demo.nimr.or.tz'), route('donor.apply', $call));
            $open($who('coordinator@nimr.or.tz'), route('donor.calls.applying', $call));
            $open($who('coordinator@nimr.or.tz'), route('calls.show', $call));
        }
        foreach (['f.mchome@nimr.or.tz', 'rose@demo.nimr.or.tz', 'scientist@nimr.or.tz', 'z.lyimo@nimr.or.tz'] as $staff) {
            foreach (['dashboard', 'my-grants', 'calls.index', 'donor.tell', 'donor.teams', 'donor.regular'] as $page) {
                $open($who($staff), route($page));
            }
        }
        foreach (['scientist@nimr.or.tz', 'finance@nimr.or.tz'] as $reviewer) {
            $open($who($reviewer), route('donor.reviews.index'));
        }
        foreach (['dashboard', 'donor.proposals.index', 'donor.tips.index', 'donor.regular', 'calls.index', 'calls.create'] as $page) {
            $open($who('coordinator@nimr.or.tz'), route($page));
        }
        foreach (['others', 'sent'] as $show) {
            $open($who('coordinator@nimr.or.tz'), route('donor.proposals.index', ['show' => $show]));
        }
        foreach (['drcp@nimr.or.tz', 'dg@nimr.or.tz'] as $approver) {
            $open($who($approver), route('donor.approvals.index'));
            $open($who($approver), route('dashboard'));
        }
        $open($who('rose@demo.nimr.or.tz'), route('donor.regular.apply', RegularCall::whereNull('months')->first()));
        // Every notice opens a page the person may see.
        foreach (GmuNotification::with('user')->where('type', 'like', 'donor\_%')->get()->unique(fn ($n) => $n->type . $n->user_id) as $n) {
            $this->assertContains($this->actingAs($n->user)->get($n->actionUrl())->status(), [200, 302], $n->type . ' ' . $n->user->email);
        }
    }
}
