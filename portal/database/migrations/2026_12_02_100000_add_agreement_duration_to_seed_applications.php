<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A call's study length can now change after it opens (management, 2 Dec 2026),
 * so a grant agreement records the length it was issued with and never
 * changes with the call afterwards. Agreements already issued take the
 * call's length today.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('seed_applications', function (Blueprint $table) {
            $table->unsignedTinyInteger('agreement_duration_months')->nullable()->after('agreement_issued_at');
        });

        foreach (DB::table('seed_calls')->pluck('duration_months', 'id') as $callId => $months) {
            DB::table('seed_applications')->where('seed_call_id', $callId)->whereNotNull('agreement_issued_at')
                ->update(['agreement_duration_months' => $months]);
        }
    }

    public function down(): void
    {
        Schema::table('seed_applications', function (Blueprint $table) {
            $table->dropColumn('agreement_duration_months');
        });
    }
};
