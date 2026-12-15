<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class RolesAndAdminSeeder extends Seeder
{
    /**
     * Seed the GMU roles and the first account: the System administrator, who
     * adds people and gives out every role, the Coordinator's included.
     *
     * Audit finding H4: this used to hardcode the administrator password, so
     * every copy of the source carried a working credential for every install.
     * The password now comes from GMU_ADMIN_PASSWORD, or is generated and
     * printed once, and the account cannot be used until it is changed.
     */
    public function run(): void
    {
        $roles = [
            ['name' => Role::ADMIN,          'display_name' => 'System administrator',      'description' => 'Adds people and gives out every role; no part in calls, reviews or decisions'],
            ['name' => 'coordinator',        'display_name' => 'GMU Coordinator',           'description' => 'Full system access; oversees all grant activities'],
            ['name' => 'planning_officer',   'display_name' => 'Planning Officer',           'description' => 'Posts and manages funding calls and opportunities'],
            ['name' => 'finance_officer',    'display_name' => 'Finance Officer',            'description' => 'Reviews budgets and tracks financial expenditures'],
            ['name' => 'legal_officer',      'display_name' => 'Legal & Compliance Officer', 'description' => 'Reviews contracts and donor compliance requirements'],
            ['name' => 'research_scientist', 'display_name' => 'Research Scientist',         'description' => 'Conducts technical reviews of proposals'],
            ['name' => 'pi',                 'display_name' => 'Staff',                      'description' => 'NIMR staff: applies to open calls as lead applicant, and reviews when GMU assigns them'],
            ['name' => 'secretary',          'display_name' => 'Secretary / Admin',          'description' => 'Administrative support and document management'],
            ['name' => 'drcp',                'display_name' => 'Director, Research Coordination & Promotion', 'description' => 'Institutional clearance of proposals before the Director General'],
            ['name' => 'dg',                  'display_name' => 'Director General',           'description' => 'Final institutional approval and Letter of Support'],
        ];

        foreach ($roles as $role) {
            Role::firstOrCreate(['name' => $role['name']], $role);
        }

        $email = config('gmu.admin_email');

        if (User::withTrashed()->where('email', $email)->exists()) {
            $this->command?->info("Administrator {$email} already exists — password left untouched.");

            return;
        }

        // `GMU_ADMIN_PASSWORD=` left empty (as in .env.example) reads as "", which
        // used to become the password itself and lock everyone out. Empty means
        // "not set": generate one.
        $password  = filled(env('GMU_ADMIN_PASSWORD')) ? (string) env('GMU_ADMIN_PASSWORD') : null;
        $generated = $password === null;
        $password ??= Str::password(20, symbols: false);

        User::create([
            'name'                 => 'GMU Administrator',
            'email'                => $email,
            'password'             => Hash::make($password),
            'role_id'              => Role::where('name', Role::ADMIN)->value('id'),
            'department'           => 'Grants Management Unit',
            'is_active'            => true,
            'must_change_password' => true,
        ]);

        $this->command?->newLine();
        $this->command?->info("System administrator account created: {$email}");

        if ($generated) {
            $this->command?->warn("Generated password: {$password}");
            $this->command?->comment('This is shown once. Sign in with it and set your own password immediately.');
        } else {
            $this->command?->comment('Password taken from GMU_ADMIN_PASSWORD. It must be changed at first sign-in.');
        }

        $this->command?->newLine();
    }
}
