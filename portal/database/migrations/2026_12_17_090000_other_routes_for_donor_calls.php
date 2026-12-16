<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The other routes into donor funding (the owner, 16 Dec 2026):
 *  - staff share a call they found; GMU posts it or says why not;
 *  - a call whose PI the donor or partner names to GMU skips interest and starts at the team;
 *  - a letter of intent, and NIMR's share as a partner in another institution's bid, get the
 *    coordinator's check only; a letter of intent the donor answers with an invitation goes on
 *    to the full proposal with the same PI and team.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('funding_calls', function (Blueprint $table) {
            $table->string('link', 500)->nullable()->after('solicitation_number');
            $table->string('pi_route', 10)->default('open')->after('status');           // open | named
            $table->string('nimr_role', 10)->default('lead')->after('pi_route');         // lead | partner
            $table->string('lead_institution')->nullable()->after('nimr_role');
            $table->date('loi_deadline')->nullable()->after('deadline');                 // set: two donor stages
        });

        Schema::table('proposals', function (Blueprint $table) {
            $table->string('stage', 10)->nullable()->after('status');                    // loi while at the letter of intent
            $table->timestamp('gmu_checked_at')->nullable();
            $table->foreignId('gmu_checked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('loi_sent_at')->nullable();
            $table->string('loi_outcome', 15)->nullable();                               // invited | not_invited
            $table->timestamp('loi_outcome_at')->nullable();
        });

        Schema::create('shared_calls', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shared_by')->constrained('users')->cascadeOnDelete();
            $table->string('link', 500);
            $table->string('donor_name');
            $table->string('title');
            $table->date('deadline');
            $table->text('why');
            $table->string('document')->nullable();
            $table->string('status', 10)->default('new');                                // new | posted | declined
            $table->foreignId('funding_call_id')->nullable()->constrained('funding_calls')->nullOnDelete();
            $table->text('decline_reason')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shared_calls');

        Schema::table('proposals', function (Blueprint $table) {
            $table->dropConstrainedForeignId('gmu_checked_by');
            $table->dropColumn(['stage', 'gmu_checked_at', 'loi_sent_at', 'loi_outcome', 'loi_outcome_at']);
        });

        Schema::table('funding_calls', function (Blueprint $table) {
            $table->dropColumn(['link', 'pi_route', 'nimr_role', 'lead_institution', 'loi_deadline']);
        });
    }
};
