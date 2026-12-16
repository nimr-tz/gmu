<?php

namespace Tests\Feature\SeedGrant;

use App\Models\Seed\SeedCall;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsGrantFixtures;
use Tests\TestCase;

/**
 * The Finance officer does not apply and has no dashboard: the owner's side panel
 * for Finance holds Awards, Reports, Documents, Analytics and AI tools only.
 */
class FinanceOfficerTest extends TestCase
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

    public function test_finance_home_is_awards_with_donor_funding_on(): void
    {
        config(['gmu.external_grants' => true]);

        $this->actingAs($this->user('finance_officer'))->get(route('dashboard'))
            ->assertRedirect(route('awards.index'));
    }

    public function test_finance_is_never_shown_calls_to_apply_to(): void
    {
        config(['gmu.external_grants' => false]);
        $finance = $this->user('finance_officer');

        $this->actingAs($finance)->get(route('dashboard'))->assertRedirect(route('notifications.index'));

        $this->actingAs($finance)->get(route('notifications.index'))->assertOk()
            ->assertDontSee(route('seed.calls.index'))
            ->assertDontSee('>Dashboard<', false);
    }

    public function test_finance_cannot_start_an_application(): void
    {
        config(['gmu.external_grants' => false]);
        $finance = $this->user('finance_officer');

        $this->actingAs($finance)->post(route('seed.calls.apply', $this->call))->assertForbidden();
        $this->assertDatabaseCount('seed_applications', 0);

        $this->actingAs($finance)->get(route('seed.calls.show', $this->call))
            ->assertDontSee('Start your concept note');
    }
}
