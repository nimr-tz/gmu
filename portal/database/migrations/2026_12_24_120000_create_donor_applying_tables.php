<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Applying for donor funding: staff say how they are applying, and the portal carries it to the donor's site. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('funding_calls', function (Blueprint $table) {
            $table->unsignedSmallInteger('applications_allowed')->nullable();   // from NIMR; null is no limit
            $table->timestamp('leads_invited_at')->nullable();
            $table->timestamp('leads_to_drcp_at')->nullable();
        });

        // A call a staff member saw somewhere and told GMU about.
        Schema::create('call_tips', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('link', 500);
            $table->date('answer_by');
            $table->string('status', 20)->default('waiting');   // waiting, posted, declined
            $table->text('answer')->nullable();
            $table->foreignId('funding_call_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('answered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('answered_at')->nullable();
            $table->timestamps();
        });

        // Calls that are open all year, or come back in the same months.
        Schema::create('regular_calls', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('donor_name');
            $table->json('months')->nullable();   // 1 to 12; null is open all year
            $table->string('link', 500)->nullable();
            $table->string('note', 300)->nullable();
            $table->timestamps();
        });
        Schema::create('regular_call_user', function (Blueprint $table) {
            $table->foreignId('regular_call_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('told_on')->nullable();
            $table->primary(['regular_call_id', 'user_id']);
        });

        Schema::create('donor_applications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('funding_call_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('regular_call_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('lead_id')->constrained('users')->cascadeOnDelete();
            $table->string('route', 20)->default('lead');   // lead, consortium (GMU only)
            $table->string('status', 20)->default('team')->index();
            $table->string('title')->nullable();            // the proposal's own; until then the call's
            $table->string('call_title');
            $table->string('donor_name')->nullable();
            $table->string('link', 500)->nullable();
            $table->string('consortium_lead')->nullable();
            $table->text('nimr_part')->nullable();
            $table->decimal('amount', 15, 2)->nullable();
            $table->string('currency', 10)->default('USD');
            $table->unsignedTinyInteger('years')->nullable();
            $table->date('started_on');
            $table->date('closes_on');
            $table->date('due_on')->nullable();             // the current step's date
            $table->text('gmu_note')->nullable();           // GMU to the lead, with the comments or on sending back
            $table->unsignedTinyInteger('returns')->default(0);
            $table->foreignId('next_lead_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('needs_lead_at')->nullable();
            $table->timestamp('lead_unchecked_at')->nullable();   // a new lead GMU has not checked yet
            $table->timestamp('comments_sent_at')->nullable();
            $table->timestamp('answered_at')->nullable();
            $table->timestamp('sent_up_at')->nullable();
            $table->foreignId('drcp_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('drcp_at')->nullable();
            $table->foreignId('dg_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('dg_at')->nullable();
            $table->timestamp('ready_at')->nullable();
            $table->timestamp('applied_at')->nullable();
            $table->string('told_for', 40)->nullable();     // the step a reminder or late notice was last sent for
            $table->timestamps();
        });

        // Who is on it, was asked, or offered. An offer to a call with no team chosen yet has only the call.
        Schema::create('donor_people', function (Blueprint $table) {
            $table->id();
            $table->foreignId('donor_application_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('funding_call_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('state', 20);                    // asked, offered, suggested, on, no
            $table->string('part', 120)->nullable();
            $table->text('brings')->nullable();
            $table->timestamps();
        });

        // "They need 1 biostatistician": what staff see, never the donor or call of a consortium.
        Schema::create('donor_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('donor_application_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('needs', 200);
            $table->string('topic', 200);
            $table->string('time', 120)->nullable();
            $table->date('reply_by');
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('donor_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('donor_application_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20);
            $table->unsignedSmallInteger('version');
            $table->string('path');
            $table->string('name');
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('donor_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('donor_application_id')->constrained()->cascadeOnDelete();
            $table->foreignId('reviewer_id')->constrained('users')->cascadeOnDelete();
            $table->string('kind', 20);                     // science, budget
            $table->date('due_on');
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('left_at')->nullable();       // said they cannot, or GMU replaced them
            $table->string('left_why', 500)->nullable();
            $table->timestamps();
        });
        Schema::create('donor_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('donor_review_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position')->default(0);
            $table->text('body');
            $table->text('answer')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['donor_comments', 'donor_reviews', 'donor_files', 'donor_requests', 'donor_people', 'donor_applications', 'regular_call_user', 'regular_calls', 'call_tips'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('funding_calls', fn (Blueprint $table) => $table->dropColumn(['applications_allowed', 'leads_invited_at', 'leads_to_drcp_at']));
    }
};
