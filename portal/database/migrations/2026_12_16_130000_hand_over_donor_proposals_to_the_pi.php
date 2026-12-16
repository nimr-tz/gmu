<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The hand-over that ends pre-award (the owner, 16 Dec 2026): once the Director General
 * approves, the versions freeze; the planning officer uploads the signed letter of support
 * and sends everything to the PI, who applies to the donor outside the portal.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('proposals', function (Blueprint $table) {
            $table->timestamp('sent_to_pi_at')->nullable();
            $table->foreignId('sent_to_pi_by')->nullable()->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('proposals', function (Blueprint $table) {
            $table->dropConstrainedForeignId('sent_to_pi_by');
            $table->dropColumn('sent_to_pi_at');
        });
    }
};
