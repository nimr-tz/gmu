<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Donor funding proposals run through the GMU coordinator (the owner, 14 Dec 2026):
 * a call says how many proposals NIMR may send and whether a junior member is required;
 * a proposal knows its review round and whether it waits on GMU; every version keeps
 * the review round it went to and what changed; every review and every return is kept
 * per round, with what the coordinator forwarded to the PI.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('funding_calls', function (Blueprint $table) {
            $table->unsignedSmallInteger('proposals_allowed')->default(1);
            $table->unsignedTinyInteger('junior_max_years')->nullable();
        });

        Schema::table('proposals', function (Blueprint $table) {
            $table->unsignedSmallInteger('review_round')->default(0);
            $table->timestamp('ready_for_review_at')->nullable();
            $table->timestamp('returned_at')->nullable();
            $table->timestamp('sent_to_drcp_at')->nullable();
            $table->text('team_note')->nullable();
            $table->unsignedBigInteger('team_note_by')->nullable();
            $table->timestamp('team_note_at')->nullable();
            $table->text('forward_draft')->nullable();
            $table->unsignedBigInteger('forward_draft_by')->nullable();
        });

        Schema::table('proposal_documents', function (Blueprint $table) {
            $table->text('change_note')->nullable();
            $table->unsignedSmallInteger('review_round')->nullable();
        });

        Schema::create('proposal_forwards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('proposal_id')->constrained('proposals')->cascadeOnDelete();
            $table->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('note')->nullable();
            $table->boolean('sends_back')->default(false);
            $table->timestamps();
        });

        Schema::create('proposal_review_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('proposal_id')->constrained('proposals')->cascadeOnDelete();
            $table->unsignedSmallInteger('round')->default(1);
            $table->string('source', 20);   // technical, compliance, budget, drcp, dg
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('decision', 20); // approved, needs_revision, rejected, returned
            $table->text('comments')->nullable();
            $table->unsignedTinyInteger('score')->nullable();
            $table->foreignId('proposal_forward_id')->nullable()->constrained('proposal_forwards')->nullOnDelete();
            $table->timestamps();
            $table->index(['proposal_id', 'round']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('proposal_review_entries');
        Schema::dropIfExists('proposal_forwards');

        Schema::table('proposal_documents', function (Blueprint $table) {
            $table->dropColumn(['change_note', 'review_round']);
        });

        Schema::table('proposals', function (Blueprint $table) {
            $table->dropColumn(['review_round', 'ready_for_review_at', 'returned_at', 'sent_to_drcp_at',
                'team_note', 'team_note_by', 'team_note_at', 'forward_draft', 'forward_draft_by']);
        });

        Schema::table('funding_calls', function (Blueprint $table) {
            $table->dropColumn(['proposals_allowed', 'junior_max_years']);
        });
    }
};
