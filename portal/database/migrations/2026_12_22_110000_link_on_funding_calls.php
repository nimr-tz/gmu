<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The donor's own page for a call, so staff can read it there. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('funding_calls', 'link')) {
            Schema::table('funding_calls', fn (Blueprint $table) => $table->string('link', 500)->nullable()->after('solicitation_number'));
        }
    }

    public function down(): void
    {
        Schema::table('funding_calls', fn (Blueprint $table) => $table->dropColumn('link'));
    }
};
