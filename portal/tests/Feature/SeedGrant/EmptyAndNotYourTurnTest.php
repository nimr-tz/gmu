<?php

namespace Tests\Feature\SeedGrant;

use App\Models\Seed\SeedApplication;
use App\Models\Seed\SeedCall;
use App\Models\User;
use App\Services\SeedGrant\Workflow;
use App\Support\SeedGrant as S;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsGrantFixtures;
use Tests\TestCase;

/**
 * The pages up to the shortlist away from the happy path: before there is anything
 * to show, and when someone opens a page that is not theirs or not theirs yet.
 * Every one answers plainly (a page, a redirect or a refusal), never an error.
 */
class EmptyAndNotYourTurnTest extends TestCase
{
    use RefreshDatabase, BuildsGrantFixtures;

    private function staff(array $attributes = []): User
    {
        return $this->user('pi', $attributes + ['employment_type' => 'permanent', 'first_appointment_date' => now()->subYears(2)]);
    }

    private function makeCall(array $attributes = []): SeedCall
    {
        return SeedCall::create($attributes + [
            'title' => 'Seed grant', 'code' => '2627', 'fiscal_year' => '2026/27', 'min_amount' => 2_000_000, 'max_amount' => 10_000_000,
            'envelope' => 50_000_000, 'duration_months' => 12, 'equipment_cap_percent' => 20, 'status' => 'open',
            'concept_deadline' => now()->addWeeks(3)->toDateString(),
        ]);
    }

    public function test_before_any_call_each_side_is_told_what_will_appear(): void
    {
        config(['gmu.external_grants' => false]);
        $staff = $this->staff();
        $gmu = $this->user('coordinator');

        $this->actingAs($staff)->get(route('dashboard'))->assertOk()->assertSee('No call is open');
        $this->actingAs($staff)->get(route('seed.calls.index'))->assertOk();
        $this->actingAs($staff)->get(route('seed.mine'))->assertRedirect(route('seed.calls.index'));

        $this->actingAs($gmu)->get(route('dashboard'))->assertOk()->assertSee(route('seed.calls.create'), false);
        $this->actingAs($gmu)->get(route('seed.calls.index'))->assertOk();
        $this->assertLessThan(500, $this->actingAs($gmu)->get(route('seed.ranking'))->status());
        $this->assertLessThan(500, $this->actingAs($gmu)->get(route('seed.submissions.index'))->status());
    }

    public function test_the_staff_side_panel_leads_with_their_own_applications(): void
    {
        config(['gmu.external_grants' => true]);
        $staff = $this->staff();
        $call = $this->makeCall();
        $panel = fn () => \Illuminate\Support\Str::betweenFirst($this->actingAs($staff)->get(route('dashboard'))->assertOk()->getContent(), '<aside id="sidebar"', '</aside>');

        // Nothing started: only the links that lead somewhere.
        $empty = $panel();
        $this->assertStringNotContainsString('Step ', $empty);
        $this->assertStringContainsString(route('my-grants'), $empty);
        $this->assertStringContainsString('Donor calls', $empty);
        $this->assertStringContainsString('Regular calls', $empty);
        $this->assertStringContainsString('Join a team', $empty);
        $this->assertStringNotContainsString('My awards', $empty);
        $this->assertStringNotContainsString('My reports', $empty);

        $a = SeedApplication::forceCreate(['seed_call_id' => $call->id, 'pi_id' => $staff->id, 'reference' => 'SG-2627-001', 'title' => 'Malaria in pregnancy', 'status' => S::DRAFT]);
        $draft = $panel();
        $this->assertStringContainsString(route('seed.applications.show', $a), $draft);
        $this->assertStringContainsString('Step 1 of 8', $draft);
        $this->assertStringContainsString('Concept note due', $draft);
        $this->assertStringContainsString($call->concept_deadline->format('j M Y'), $draft);

        $a->forceFill(['status' => S::SUBMITTED])->save();
        $this->assertStringContainsString('With GMU', $panel());

        // A closed one is on My grants, not beside every page.
        $a->forceFill(['status' => S::CONCEPT_DECLINED])->save();
        $this->assertStringNotContainsString('SG-2627-001', $panel());

        // Someone else never sees it, and GMU keeps the usual entries.
        $a->forceFill(['status' => S::SUBMITTED])->save();
        $this->actingAs($this->staff())->get(route('dashboard'))->assertOk()->assertDontSee('SG-2627-001');
        $this->actingAs($this->user('coordinator'))->get(route('seed.calls.index'))->assertOk()->assertDontSee('My application');
        $this->actingAs($this->user('coordinator'))->get(route('my-grants'))->assertRedirect(route('dashboard'));
    }

    public function test_the_staff_dashboard_shows_the_portal_and_names_no_one_in_a_running_call(): void
    {
        config(['gmu.external_grants' => false]);
        $call = $this->makeCall();
        $other = $this->staff();
        $a = SeedApplication::forceCreate(['seed_call_id' => $call->id, 'pi_id' => $other->id, 'reference' => 'SG-2627-001', 'title' => 'Malaria in pregnancy', 'status' => S::CONCEPT_REVIEW]);
        SeedApplication::forceCreate(['seed_call_id' => $call->id, 'pi_id' => $this->staff()->id, 'reference' => 'SG-2627-002', 'title' => 'A draft', 'status' => S::DRAFT]);
        $viewer = $this->staff();
        $page = fn () => $this->actingAs($viewer)->get(route('dashboard'))->assertOk();

        // The call, its date and how many notes came in (a draft is not received); nobody's title or name.
        $page()->assertSee('1 call is open')->assertSee($call->concept_deadline->format('j M Y'))->assertSee('How far the internal grants have come')
            ->assertSee('You have no application running')->assertDontSee('Malaria in pregnancy')->assertDontSee($other->name)->assertDontSee('Projects awarded');
        $this->assertSame(1, \App\Support\StaffDesk::standing()->first()['received']);

        // Once awarded, the project is named.
        $a->forceFill(['status' => S::AWARDED, 'signed_agreement_uploaded_at' => now()])->save();
        $page()->assertSee('Projects awarded')->assertSee('Malaria in pregnancy')->assertSee($other->name);
    }

    public function test_an_open_call_with_nothing_submitted_yet(): void
    {
        config(['gmu.external_grants' => false]);
        $call = $this->makeCall();
        $gmu = $this->user('coordinator');

        $this->actingAs($gmu)->get(route('seed.calls.show', $call))->assertOk()->assertSee('Run this call')->assertSee('0 submitted');
        $this->actingAs($gmu)->get(route('seed.calls.index'))->assertOk();
        $this->assertLessThan(500, $this->actingAs($gmu)->get(route('seed.ranking', ['call' => $call->id]))->status());
        $this->actingAs($gmu)->get(route('dashboard'))->assertOk();
    }

    public function test_staff_cannot_open_gmu_pages_a_draft_call_or_someone_elses_application(): void
    {
        config(['gmu.external_grants' => false]);
        $call = $this->makeCall();
        $hidden = $this->makeCall(['code' => '2700', 'status' => 'draft']);
        $owner = $this->staff();
        $other = $this->staff();
        $application = app(Workflow::class)->start($owner, $call);

        foreach ([route('seed.submissions.index'), route('seed.ranking'), route('seed.calls.create'), route('seed.calls.edit', $call),
                  route('seed.submissions.show', $application)] as $url) {
            $this->assertSame(403, $this->actingAs($other)->get($url)->status(), $url);
        }
        $this->actingAs($other)->get(route('seed.calls.show', $hidden))->assertNotFound();
        $this->assertContains($this->actingAs($other)->get(route('seed.applications.show', $application))->status(), [403, 404]);
        $this->assertContains($this->actingAs($other)->get(route('seed.applications.edit', $application))->status(), [403, 404]);
    }

    public function test_a_submitted_note_is_no_longer_the_applicants_to_change(): void
    {
        config(['gmu.external_grants' => false]);
        $call = $this->makeCall();
        $staff = $this->staff();
        $application = app(Workflow::class)->start($staff, $call);
        $application->forceFill(['status' => S::SUBMITTED, 'concept_submitted_at' => now()])->save();

        $edit = $this->actingAs($staff)->get(route('seed.applications.edit', $application));
        $this->assertTrue($edit->isRedirect() || $edit->status() === 403, 'A submitted note cannot be edited by its applicant.');
        $this->actingAs($staff)->get(route('seed.applications.show', $application))->assertOk()
            ->assertSee('With GMU')->assertSee('GMU is screening your concept note');

        // A second application to the same call is refused, not an error.
        $this->assertLessThan(500, $this->actingAs($staff)->post(route('seed.calls.apply', $call))->status());
        $this->assertSame(1, SeedApplication::where('pi_id', $staff->id)->count());
    }

    public function test_someone_not_asked_to_review_cannot_open_a_review(): void
    {
        config(['gmu.external_grants' => false]);
        $outsider = $this->user('research_scientist', ['is_reviewer' => true, 'reviewer_agreed_at' => now()]);

        $this->actingAs($outsider)->get(route('seed.reviews.index'))->assertOk();
        $this->actingAs($outsider)->get(route('seed.reviews.done'))->assertOk();
        $this->assertContains($this->actingAs($outsider)->get(route('seed.reviews.show', 999))->status(), [403, 404]);
    }

    public function test_staff_home_with_the_donor_part_switched_on_and_nothing_yet(): void
    {
        config(['gmu.external_grants' => true]);
        $this->makeCall();
        $staff = $this->staff();

        $this->actingAs($staff)->get(route('my-grants'))->assertOk()
            ->assertSee('You have not applied for anything yet')->assertSee('Open calls')->assertDontSee('Compliance flags')->assertDontSee('My active award');
    }
}
