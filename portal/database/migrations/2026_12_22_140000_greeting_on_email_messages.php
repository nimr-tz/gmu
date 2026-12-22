<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** How each of GMU's emails opens: the word, and whether the person's own name follows it. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('email_messages', function (Blueprint $table) {
            $table->string('greeting', 60)->nullable()->after('subject'); // empty means "Dear"
            $table->boolean('greet_by_name')->default(true)->after('greeting');
        });
    }

    public function down(): void
    {
        Schema::table('email_messages', function (Blueprint $table) {
            $table->dropColumn(['greeting', 'greet_by_name']);
        });
    }
};
