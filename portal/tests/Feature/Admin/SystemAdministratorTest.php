<?php

namespace Tests\Feature\Admin;

use App\Models\Role;
use App\Models\User;
use App\Services\SeedGrant\Workflow;
use Database\Seeders\RolesAndAdminSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsGrantFixtures;
use Tests\TestCase;

/**
 * The System administrator (the owner, 15 Dec 2026): the account the setup creates,
 * in charge of accounts and of every role, the Coordinator's included, and with no
 * part in grants.
 */
class SystemAdministratorTest extends TestCase
{
    use RefreshDatabase, BuildsGrantFixtures;

    private function roleId(string $name): int
    {
        return Role::firstOrCreate(['name' => $name], ['display_name' => $name])->id;
    }

    private function giveRole(User $by, User $subject, string $role, bool $active = true)
    {
        $this->roleId($role);

        return $this->actingAs($by)->put(route('admin.users.update', $subject), [
            'name' => $subject->name, 'email' => $subject->email,
            'roles' => [$role], 'is_active' => $active ? '1' : '0',
        ]);
    }

    public function test_the_setup_creates_a_system_administrator_not_a_coordinator(): void
    {
        $this->seed(RolesAndAdminSeeder::class);

        $first = User::where('email', config('gmu.admin_email'))->firstOrFail();
        $this->assertTrue($first->isSystemAdmin());
        $this->assertSame(0, User::whereHas('role', fn ($q) => $q->where('name', 'coordinator'))->count());
    }

    public function test_the_administrator_makes_someone_coordinator(): void
    {
        $admin = $this->user(Role::ADMIN);
        $staff = $this->user('pi');

        $this->giveRole($admin, $staff, 'coordinator')->assertSessionHasNoErrors()->assertRedirect();

        $this->assertTrue($staff->fresh()->isCoordinator());
    }

    public function test_the_coordinator_still_gives_gmu_roles(): void
    {
        $coordinator = $this->user('coordinator');
        $staff = $this->user('pi');

        $this->giveRole($coordinator, $staff, 'finance_officer')->assertSessionHasNoErrors();

        $this->assertTrue($staff->fresh()->isFinanceOfficer());
    }

    public function test_the_coordinator_cannot_make_anyone_administrator(): void
    {
        $this->user(Role::ADMIN);
        $coordinator = $this->user('coordinator');
        $staff = $this->user('pi');

        $this->giveRole($coordinator, $staff, Role::ADMIN)->assertSessionHasErrors('roles.0');

        $this->assertFalse($staff->fresh()->isSystemAdmin());
    }

    public function test_the_coordinator_cannot_change_an_administrator_account(): void
    {
        $admin = $this->user(Role::ADMIN);
        $coordinator = $this->user('coordinator');

        $this->actingAs($coordinator)->get(route('admin.users.edit', $admin))->assertForbidden();
        $this->giveRole($coordinator, $admin, 'pi')->assertForbidden();
        $this->actingAs($coordinator)->delete(route('admin.users.destroy', $admin))->assertForbidden();

        $this->assertTrue($admin->fresh()->isSystemAdmin());
    }

    public function test_the_last_administrator_cannot_be_switched_off_or_moved(): void
    {
        $admin = $this->user(Role::ADMIN);

        $this->giveRole($admin, $admin, Role::ADMIN, active: false)->assertSessionHas('error');
        $this->giveRole($admin, $admin, 'coordinator')->assertSessionHas('error');

        $this->assertTrue($admin->fresh()->isSystemAdmin());
        $this->assertTrue($admin->fresh()->is_active);
    }

    public function test_with_a_second_administrator_the_first_can_step_down(): void
    {
        $first = $this->user(Role::ADMIN);
        $second = $this->user(Role::ADMIN);

        $this->giveRole($second, $first, 'pi')->assertSessionHasNoErrors();

        $this->assertFalse($first->fresh()->isSystemAdmin());
    }

    public function test_the_administrator_lands_on_people_and_roles_and_has_no_grant_pages(): void
    {
        $admin = $this->user(Role::ADMIN);

        $this->actingAs($admin)->get(route('dashboard'))->assertRedirect(route('admin.users.index'));
        $this->actingAs($admin)->get(route('admin.users.index'))->assertOk()->assertSee('People and roles');
        $this->actingAs($admin)->get(route('admin.activity-log.index'))->assertOk();
        $this->actingAs($admin)->get(route('seed.submissions.index'))->assertForbidden();
    }

    public function test_the_administrator_cannot_apply_or_review(): void
    {
        $admin = $this->user(Role::ADMIN);
        $workflow = app(Workflow::class);

        $this->assertNotEmpty($workflow->eligibilityProblems($admin));
        $this->assertStringContainsString('System administrator', $workflow->eligibilityProblems($admin)[0]);
    }
}
