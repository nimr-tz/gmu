<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Found calls are uploaded as a file (the owner, 22 Dec 2026), not searched for with the Claude API:
 * a run holds the calls still to check, and no longer counts searches, tokens and cost. The search
 * does not read the portal, so a donor's open-calls page has no use here either.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('finder_runs', fn (Blueprint $table) => $table->json('calls')->nullable()->after('requested_by'));
        Schema::table('finder_runs', fn (Blueprint $table) => $table->dropColumn(['searches', 'input_tokens', 'output_tokens', 'cost']));
        Schema::table('donors', fn (Blueprint $table) => $table->dropColumn('calls_page'));
    }

    public function down(): void
    {
        Schema::table('donors', fn (Blueprint $table) => $table->string('calls_page', 500)->nullable()->after('website'));
        Schema::table('finder_runs', function (Blueprint $table) {
            $table->dropColumn('calls');
            $table->unsignedInteger('searches')->default(0);
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->decimal('cost', 8, 4)->default(0);
        });
    }
};
