<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The call finder (plan of 14 Dec 2026, started 16 Dec): once a week Claude searches the web
 * and each donor's open-calls page, and fills one fixed brief per call, with the funder's own
 * words as proof of each key fact. GMU posts a found call from its brief, or dismisses it.
 */
return new class extends Migration
{
    public function up(): void
    {
        // The watch list: each donor's own page of open calls, read every week.
        Schema::table('donors', function (Blueprint $table) {
            $table->string('calls_page', 500)->nullable()->after('website');
        });

        Schema::create('finder_runs', function (Blueprint $table) {
            $table->id();
            $table->timestamp('started_at');
            $table->timestamp('finished_at')->nullable();
            $table->string('status', 20)->default('running'); // running, done, failed
            $table->unsignedInteger('searches')->default(0);
            $table->unsignedInteger('found')->default(0);
            $table->unsignedInteger('kept')->default(0);
            $table->json('filtered')->nullable(); // [{title, link, reason}]
            $table->text('error')->nullable();
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->timestamps();
        });

        Schema::create('found_calls', function (Blueprint $table) {
            $table->id();
            $table->foreignId('finder_run_id')->nullable()->constrained('finder_runs')->nullOnDelete();
            $table->string('title');
            $table->string('funder');
            $table->foreignId('donor_id')->nullable()->constrained('donors')->nullOnDelete();
            $table->string('link', 500);
            $table->string('reference', 100)->nullable();
            $table->date('opens')->nullable();
            $table->date('deadline');
            $table->decimal('amount', 15, 2)->nullable();
            $table->string('currency', 3)->nullable();
            $table->string('per_institution', 20)->default('not_stated'); // no_limit, limited, not_stated
            $table->unsignedSmallInteger('per_institution_count')->nullable();
            $table->string('stages', 30)->default('not_stated'); // one, letter_of_intent_first, not_stated
            $table->date('loi_deadline')->nullable();
            $table->string('can_nimr_apply', 10)->default('check'); // yes, check
            $table->text('eligibility')->nullable();
            $table->text('what_it_funds')->nullable();
            $table->text('why_it_fits')->nullable();
            $table->string('theme')->nullable();
            $table->json('facts');   // key => {value, quote, confirmed}
            $table->json('sources')->nullable();
            $table->string('status', 20)->default('new'); // new, posted, dismissed
            $table->foreignId('funding_call_id')->nullable()->constrained('funding_calls')->nullOnDelete();
            $table->text('dismiss_reason')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'deadline']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('found_calls');
        Schema::dropIfExists('finder_runs');
        Schema::table('donors', fn (Blueprint $table) => $table->dropColumn('calls_page'));
    }
};
