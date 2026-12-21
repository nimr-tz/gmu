<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A concept note is marked answer by answer; `scores` holds the marks added up by criterion. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('seed_reviews', function (Blueprint $table) {
            $table->json('question_scores')->nullable()->after('scores');   // concept note only, keyed by SeedGrant::CONCEPT_QUESTIONS
        });
    }

    public function down(): void
    {
        Schema::table('seed_reviews', function (Blueprint $table) {
            $table->dropColumn('question_scores');
        });
    }
};
