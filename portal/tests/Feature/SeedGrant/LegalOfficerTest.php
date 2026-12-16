<?php

namespace Tests\Feature\SeedGrant;

use App\Models\Seed\SeedCall;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsGrantFixtures;
use Tests\TestCase;

/**
 * The Legal officer comes in only once a grant is won: no dashboard, no applying,
 * and no calls or proposals still in the pipeline.
 */
class LegalOfficerTest extends TestCase
{
    use RefreshDatabase, BuildsGrantFixtures;

    private SeedCall $call;

    protected function setUp(): void
    {
        parent::setUp();

        $this->call = SeedCall::create([
            'title' => 'Early-Career Researchers’ Implementation Science Seed Grant', 'code' => '2627', 'fiscal_year' => '2026/27',
            'min_amount' => 2_000_000, 'max_amount' => 10_000_000, 'envelope' => 50_000_000, 'duration_months' => 12,
            'equipment_cap_percent' => 20, 'status' => 'open', 'concept_deadline' => now()->addWeeks(3),
        ]);
    }

    public function test_legal_home_is_awards_without_calls_or_proposals(): void
    {
        config(['gmu.external_grants' => true]);
        $legal = $this->user('legal_officer');

        $this->actingAs($legal)->get(route('dashboard'))->assertRedirect(route('awards.index'));

        $this->actingAs($legal)->get(route('awards.index'))->assertOk()
            ->assertSee(route('awards.index'))
            ->assertDontSee(route('calls.index'))
            ->assertDontSee(route('proposals.index'))
            ->assertDontSee('>Dashboard<', false);
    }

    public function test_legal_reads_only_awarded_proposals(): void
    {
        config(['gmu.external_grants' => true]);
        $legal = $this->user('legal_officer');
        $pi = $this->user('pi');
        $inDevelopment = $this->proposal($pi, null, ['status' => 'under_development']);
        $awarded = $this->proposal($pi, null, ['status' => 'awarded']);

        $this->assertFalse($legal->can('view', $inDevelopment));
        $this->assertTrue($legal->can('view', $awarded));
    }

    public function test_legal_is_never_shown_calls_to_apply_to(): void
    {
        config(['gmu.external_grants' => false]);
        $legal = $this->user('legal_officer');

        $this->actingAs($legal)->get(route('dashboard'))->assertRedirect(route('notifications.index'));

        $this->actingAs($legal)->get(route('notifications.index'))->assertOk()
            ->assertDontSee(route('seed.calls.index'))
            ->assertDontSee('>Dashboard<', false);
    }

    public function test_legal_cannot_start_an_application(): void
    {
        config(['gmu.external_grants' => false]);
        $legal = $this->user('legal_officer');

        $this->actingAs($legal)->post(route('seed.calls.apply', $this->call))->assertForbidden();
        $this->assertDatabaseCount('seed_applications', 0);

        $this->actingAs($legal)->get(route('seed.calls.show', $this->call))
            ->assertDontSee('Start your concept note');
    }
}
