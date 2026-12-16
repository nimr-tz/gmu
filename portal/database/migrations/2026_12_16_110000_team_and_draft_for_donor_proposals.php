<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The team and the draft of a donor proposal (the owner, 16 Dec 2026). A team member is
 * any staff member, as Co-PI, co-investigator, collaborator or finance, or someone outside
 * NIMR listed by name only (no sign-in yet). A document can belong to an outside member,
 * whose papers the PI uploads. A call lists the documents its donor asks for, and a
 * proposal remembers when the PI and the coordinator were told its draft was late.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('proposal_team_members', function (Blueprint $table) {
            $table->string('role', 20)->default('co_investigator')->change();
            $table->unsignedBigInteger('user_id')->nullable()->change();
            $table->string('outside_name')->nullable();
            $table->string('outside_institution')->nullable();
            $table->string('outside_country', 100)->nullable();
            $table->string('outside_email')->nullable();
        });

        Schema::table('proposal_documents', function (Blueprint $table) {
            $table->unsignedBigInteger('proposal_team_member_id')->nullable();
        });

        Schema::table('funding_calls', function (Blueprint $table) {
            $table->json('required_documents')->nullable();
        });

        Schema::table('proposals', function (Blueprint $table) {
            $table->timestamp('draft_late_told_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('proposals', fn (Blueprint $table) => $table->dropColumn('draft_late_told_at'));
        Schema::table('funding_calls', fn (Blueprint $table) => $table->dropColumn('required_documents'));
        Schema::table('proposal_documents', fn (Blueprint $table) => $table->dropColumn('proposal_team_member_id'));
        Schema::table('proposal_team_members', function (Blueprint $table) {
            $table->dropColumn(['outside_name', 'outside_institution', 'outside_country', 'outside_email']);
        });
    }
};
