<?php

namespace Tests\Feature\Admin;

use App\Models\ActivityLog;
use App\Models\Role;
use App\Models\Seed\SeedApplication;
use App\Models\Seed\SeedCall;
use App\Models\User;
use App\Support\SeedGrant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsGrantFixtures;
use Tests\TestCase;

/** One person, several roles (the owner, 22 Dec 2026): given together, worked in one at a time. */
class SeveralRolesTest extends TestCase
{
    use RefreshDatabase, BuildsGrantFixtures;

    private function holding(string ...$names): User
    {
        $user = $this->user($names[0]);
        $user->giveRoles(collect($names)->map(fn ($n) => Role::firstOrCreate(['name' => $n], ['display_name' => \Illuminate\Support\Str::headline($n)])));

        return $user->fresh();
    }

    private function application(User $pi, string $status): SeedApplication
    {
        $call = SeedCall::create(['title' => 'Seed grant', 'code' => '2627', 'fiscal_year' => '2026/27', 'min_amount' => 2_000_000, 'max_amount' => 10_000_000,
            'envelope' => 50_000_000, 'duration_months' => 12, 'equipment_cap_percent' => 20, 'status' => 'open', 'concept_deadline' => now()->addWeeks(3)->toDateString()]);
        $application = new SeedApplication(['title' => 'Bed nets in Tanga']);
        $application->forceFill(['seed_call_id' => $call->id, 'pi_id' => $pi->id, 'reference' => 'SG-2627-001', 'status' => $status])->save();

        return $application;
    }

    public function test_the_administrator_gives_three_roles_at_once(): void
    {
        $person = $this->user('pi');
        foreach (['coordinator', 'finance_officer'] as $name) {
            Role::firstOrCreate(['name' => $name], ['display_name' => \Illuminate\Support\Str::headline($name)]);
        }

        $this->actingAs($this->user(Role::ADMIN))->put(route('admin.users.update', $person), [
            'name' => $person->name, 'email' => $person->email, 'is_active' => 1,
            'roles' => ['pi', 'coordinator', 'finance_officer'], 'is_reviewer' => 1,
        ])->assertSessionHasNoErrors()->assertRedirect(route('admin.users.show', $person));

        $person = $person->fresh();
        $this->assertSame(['pi', 'coordinator', 'finance_officer'], $person->heldRoles()->pluck('name')->all());
        $this->assertTrue($person->is_reviewer);
        $this->assertTrue(User::holding('finance_officer')->whereKey($person->id)->exists(), 'Letters to finance reach them.');
        $this->assertStringContainsString('Coordinator', ActivityLog::where('model_id', $person->id)->latest('id')->first()->new_values['roles']);

        // Taking them away again leaves only what is ticked.
        $person->giveRoles(Role::where('name', 'finance_officer')->get());
        $this->assertSame(['finance_officer'], $person->fresh()->heldRoles()->pluck('name')->all());
    }

    public function test_they_work_in_one_role_at_a_time(): void
    {
        $person = $this->holding('pi', 'coordinator');

        $this->actingAs($person)->get(route('dashboard'))->assertOk()->assertSee('Working as Pi');
        $this->assertFalse($person->can('manage-seed-grants'));

        $this->get(route('work-as', 'coordinator'))->assertRedirect(route('dashboard'));
        $this->get(route('dashboard'))->assertOk()->assertSee('Working as Coordinator')->assertSee('as-coordinator', false);
        $this->get(route('profile.edit'))->assertOk()->assertSee('Working as Coordinator');

        $this->get(route('work-as', 'dg'))->assertNotFound();   // not theirs
    }

    public function test_a_link_opens_with_whichever_of_their_roles_may_open_it(): void
    {
        $person = $this->holding('pi', 'finance_officer', 'coordinator');

        // Working as Staff, they follow a link to People and roles.
        $this->actingAs($person)->get(route('dashboard'));
        $this->followingRedirects()->get(route('admin.users.index'))->assertOk()->assertSee('People and roles')->assertSee('Working as Coordinator');
        // And one that none of their roles opens is refused, back in the role they were in.
        $other = $this->holding('pi', 'secretary');
        $this->actingAs($other)->get(route('dashboard'));
        $this->followingRedirects()->get(route('admin.users.index'))->assertForbidden();
        $this->get(route('dashboard'))->assertSee('Working as Pi');
    }

    public function test_an_approval_opens_as_the_level_it_waits_at(): void
    {
        $application = $this->application($this->user('pi'), SeedGrant::WITH_DRCP);
        $person = $this->holding('pi', 'drcp');

        $this->actingAs($person)->get(route('seed.approvals.show', $application))->assertOk()->assertSee('Working as DRCP');
    }

    public function test_nobody_handles_their_own_application(): void
    {
        $person = $this->holding('pi', 'coordinator');
        $application = $this->application($person, SeedGrant::RECOMMENDED);
        $this->actingAs($person)->get(route('work-as', 'coordinator'));

        $this->get(route('seed.submissions.show', $application))->assertRedirect(route('dashboard'))->assertSessionHas('error');
        $this->post(route('seed.approvals.decide', $application), ['decision' => 'approved'])->assertRedirect(route('dashboard'));
        $this->post(route('seed.ranking.send'), ['ids' => [$application->id]]);
        $this->assertSame(SeedGrant::RECOMMENDED, $application->fresh()->status);

        // Nor do they see where it stands in the ranking, or who reviews it; someone else in GMU does.
        $this->get(route('seed.ranking', ['stage' => 'proposal']))->assertOk()->assertSee('Your own application in this call is left out')->assertDontSee('SG-2627-001');
        $this->get(route('seed.submissions.index'))->assertOk()->assertDontSee('SG-2627-001');
        $this->actingAs($this->user('coordinator'))->get(route('seed.ranking', ['stage' => 'proposal']))->assertSee('SG-2627-001');
        $this->actingAs($person);

        // As its applicant, they follow it like anyone else.
        $this->get(route('seed.applications.show', $application))->assertOk()->assertSee('Working as Pi');
    }

    public function test_they_choose_the_role_they_start_in(): void
    {
        $person = $this->holding('pi', 'coordinator');

        $this->actingAs($person)->get(route('settings.edit'))->assertOk()->assertSee('Your roles');
        $this->patch(route('settings.update'), ['starts_as' => 'dg'])->assertSessionHasErrors('starts_as');
        $this->patch(route('settings.update'), ['starts_as' => 'coordinator'])->assertSessionHasNoErrors();

        $this->flushSession();
        $this->actingAs($person->fresh())->get(route('dashboard'))->assertOk()->assertSee('Working as Coordinator');
    }

    public function test_someone_who_only_reviews_lands_on_their_reviews(): void
    {
        $person = $this->roleless(['is_reviewer' => true]);

        $this->actingAs($person)->get(route('dashboard'))->assertRedirect(route('seed.reviews.index'));
        $this->get(route('seed.reviews.index'))->assertOk();
        $this->get(route('settings.edit'))->assertOk()->assertSee('Reviewer');
        $this->get(route('profile.edit'))->assertOk();
    }

    public function test_the_role_pages_open(): void
    {
        $person = $this->holding('pi', 'coordinator');
        $this->roleless(['name' => 'Nobody Yet']);

        $this->actingAs($this->user(Role::ADMIN))->get(route('admin.users.index'))->assertOk()->assertSee('1 with more than one role');
        $this->get(route('admin.users.index', ['role' => 'none']))->assertOk()->assertSee('Nobody Yet')->assertDontSee($person->email);
        $this->get(route('admin.users.index', ['role' => 'coordinator']))->assertOk()->assertSee($person->email);
        $this->get(route('admin.users.show', $person))->assertOk()->assertSee('Runs the calls and decisions');
        $this->get(route('admin.users.edit', $person))->assertOk()->assertSee('Tick as many as they need');
        $this->get(route('admin.users.create'))->assertOk();
    }

    public function test_nobody_can_hold_two_levels_of_sign_off(): void
    {
        $person = $this->holding('pi');
        foreach (['coordinator', 'planning_officer', 'drcp', 'dg'] as $name) {
            Role::firstOrCreate(['name' => $name], ['display_name' => $name]);
        }
        $save = fn (array $roles) => $this->actingAs($this->user(Role::ADMIN))->put(route('admin.users.update', $person), [
            'name' => $person->name, 'email' => $person->email, 'is_active' => 1, 'roles' => $roles]);

        foreach ([['coordinator', 'drcp'], ['coordinator', 'dg'], ['planning_officer', 'dg'], ['drcp', 'dg']] as $both) {
            $save(['pi', ...$both])->assertSessionHasErrors(['roles' => User::SIGN_OFF_RULE]);
            $this->assertSame(['pi'], $person->fresh()->heldRoles()->pluck('name')->all());
        }

        // Adding someone new is held to it too, and so is any other code that gives roles.
        $this->post(route('admin.users.store'), ['name' => 'New Person', 'email' => 'new@nimr.or.tz', 'roles' => ['coordinator', 'dg'],
            'password' => 'Long-enough-123', 'password_confirmation' => 'Long-enough-123'])->assertSessionHasErrors('roles');
        $this->assertDatabaseMissing('users', ['email' => 'new@nimr.or.tz']);
        try {
            $person->giveRoles(Role::whereIn('name', ['drcp', 'dg'])->get());
            $this->fail('Two levels were given.');
        } catch (\DomainException) {
        }

        // Two GMU roles sign off at the same level, so they may go together.
        $save(['pi', 'coordinator', 'planning_officer'])->assertSessionHasNoErrors();
        $this->assertCount(3, $person->fresh()->heldRoles());
    }
}
