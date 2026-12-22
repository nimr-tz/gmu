<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The email manager is for any list and any purpose, so it no longer tracks who has joined the portal since. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('email_recipients', fn (Blueprint $table) => $table->dropColumn('was_new'));
    }

    public function down(): void
    {
        Schema::table('email_recipients', fn (Blueprint $table) => $table->boolean('was_new')->default(false));
    }
};
