<?php

use App\Support\SeedGrant;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Every screening GMU records, kept for good. Before this, the screening sat
 * in single columns on the application, so a note returned twice kept only its
 * last screening, and resubmitting replaced the date it was first sent. The
 * call promises "an auditable record of screening".
 *
 * Screenings already recorded are carried over. One returned and since
 * resubmitted has lost its first submission date, so that stays empty.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seed_screenings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('seed_application_id')->constrained('seed_applications')->cascadeOnDelete();
            $table->timestamp('submitted_at')->nullable();   // the submission this screening judged
            $table->string('result', 10);                    // eligible, return, ineligible
            $table->json('checks')->nullable();               // GMU's judgements: key => yes or no
            $table->json('reasons')->nullable();              // why, for each judgement answered no
            $table->json('sections')->nullable();             // on a return: the sections to correct (A, B3, C…)
            $table->text('note')->nullable();                 // what the applicant reads
            $table->foreignId('screened_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        DB::table('seed_applications')->whereNotNull('screened_at')->whereNotNull('screened_by')->orderBy('id')
            ->each(function ($a) {
                $result = match (true) {
                    $a->status === SeedGrant::INELIGIBLE => 'ineligible',
                    in_array($a->status, [SeedGrant::DRAFT, SeedGrant::SUBMITTED], true) => 'return',
                    default => 'eligible',
                };
                DB::table('seed_screenings')->insert([
                    'seed_application_id' => $a->id,
                    'submitted_at'        => $a->status === SeedGrant::SUBMITTED ? null : $a->concept_submitted_at,
                    'result'              => $result,
                    'checks'              => $a->screening_checks,
                    'note'                => $a->screening_note,
                    'screened_by'         => $a->screened_by,
                    'created_at'          => $a->screened_at,
                    'updated_at'          => $a->screened_at,
                ]);
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('seed_screenings');
    }
};
