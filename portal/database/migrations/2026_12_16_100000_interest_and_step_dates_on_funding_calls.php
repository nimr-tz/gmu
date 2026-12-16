<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Posting a donor call (the owner, 15-16 Dec 2026): GMU's own interest deadline, a target
 * date for every step up to the donor's deadline, when staff were told of the call (a call
 * with a later opening date is held until then) and which interest reminder went last.
 * An interest says whether the person would lead it as PI or join a team, and what they
 * would bring; a contested pick keeps the coordinator's reason.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('funding_calls', function (Blueprint $table) {
            $table->date('interest_deadline')->nullable();
            $table->date('team_due')->nullable();
            $table->date('draft_due')->nullable();
            $table->date('review_due')->nullable();
            $table->date('drcp_due')->nullable();
            $table->date('dg_due')->nullable();
            $table->timestamp('announced_at')->nullable();
            $table->unsignedTinyInteger('interest_reminded_days')->nullable();
        });

        Schema::table('call_interests', function (Blueprint $table) {
            $table->string('capacity', 10)->default('lead');
            $table->json('contributions')->nullable();
            $table->text('pick_reason')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('funding_calls', function (Blueprint $table) {
            $table->dropColumn(['interest_deadline', 'team_due', 'draft_due', 'review_due', 'drcp_due', 'dg_due', 'announced_at', 'interest_reminded_days']);
        });

        Schema::table('call_interests', function (Blueprint $table) {
            $table->dropColumn(['capacity', 'contributions', 'pick_reason']);
        });
    }
};
