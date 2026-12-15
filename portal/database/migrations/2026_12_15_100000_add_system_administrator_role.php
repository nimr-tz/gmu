<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The System administrator (the owner, 15 Dec 2026): the account the setup creates is
 * in charge of accounts and gives out every role, the Coordinator's included. It takes
 * no part in calls, reviews or decisions.
 *
 * Installs made before this created that first account as a Coordinator. It moves to
 * the new role, so the administrator now assigns the Coordinator rather than being one.
 */
return new class extends Migration
{
    public function up(): void
    {
        $admin = DB::table('roles')->where('name', 'admin')->value('id') ?? DB::table('roles')->insertGetId([
            'name'         => 'admin',
            'display_name' => 'System administrator',
            'description'  => 'Adds people and gives out every role; no part in calls, reviews or decisions',
            'created_at'   => now(),
            'updated_at'   => now(),
        ]);

        $coordinator = DB::table('roles')->where('name', 'coordinator')->value('id');
        if ($coordinator) {
            DB::table('users')
                ->where('email', mb_strtolower((string) config('gmu.admin_email')))
                ->where('role_id', $coordinator)
                ->update(['role_id' => $admin, 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        $admin = DB::table('roles')->where('name', 'admin')->value('id');
        if (! $admin) {
            return;
        }

        DB::table('users')->where('role_id', $admin)->update([
            'role_id' => DB::table('roles')->where('name', 'coordinator')->value('id'),
        ]);
        DB::table('roles')->where('id', $admin)->delete();
    }
};
