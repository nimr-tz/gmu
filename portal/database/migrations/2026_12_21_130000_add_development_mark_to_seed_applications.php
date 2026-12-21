<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** GMU's own mark on a concept note, for applicant development and mentorship: its reviewers read blind. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('seed_applications', function (Blueprint $table) {
            $table->decimal('development_mark', 4, 1)->nullable();
            $table->text('development_note')->nullable();          // GMU only
            $table->foreignId('development_marked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('development_marked_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('seed_applications', function (Blueprint $table) {
            $table->dropConstrainedForeignId('development_marked_by');
            $table->dropColumn(['development_mark', 'development_note', 'development_marked_at']);
        });
    }
};
