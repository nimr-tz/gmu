<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** What GMU has checked on the funder's page before a found call can be posted: fact => {by, name, at}. */
    public function up(): void
    {
        Schema::table('found_calls', fn (Blueprint $table) => $table->json('checks')->nullable()->after('facts'));
    }

    public function down(): void
    {
        Schema::table('found_calls', fn (Blueprint $table) => $table->dropColumn('checks'));
    }
};
