<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A person may hold several roles (the owner, 22 Dec 2026). users.role_id stays their main
 * role; role_user holds the others. starts_as is the role they choose to open in when they sign in.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('role_user', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('role_id')->constrained()->cascadeOnDelete();
            $table->primary(['user_id', 'role_id']);
        });
        Schema::table('users', fn (Blueprint $table) => $table->string('starts_as', 40)->nullable()->after('role_id'));
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('starts_as'));
        Schema::dropIfExists('role_user');
    }
};
