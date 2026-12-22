<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What each call search cost, and who asked for it when it was not the weekly one. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('finder_runs', function (Blueprint $table) {
            $table->decimal('cost', 8, 4)->default(0)->after('output_tokens'); // US dollars, at list prices
            $table->foreignId('requested_by')->nullable()->after('status')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('finder_runs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('requested_by');
            $table->dropColumn('cost');
        });
    }
};
