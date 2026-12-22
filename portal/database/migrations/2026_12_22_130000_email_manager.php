<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The email manager: an address book GMU fills by email address, lists to group it, the messages
 * sent to it, and what became of each copy.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('email_contacts', function (Blueprint $table) {
            $table->id();
            $table->string('email')->unique();
            $table->string('name')->nullable();
            $table->string('centre')->nullable();
            // Their portal account, once they have one.
            $table->foreignId('user_id')->nullable()->unique()->constrained()->nullOnDelete();
            // They asked not to get these emails.
            $table->timestamp('opted_out_at')->nullable();
            $table->foreignId('added_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('email_lists', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->timestamps();
        });

        Schema::create('email_contact_email_list', function (Blueprint $table) {
            $table->foreignId('email_contact_id')->constrained()->cascadeOnDelete();
            $table->foreignId('email_list_id')->constrained()->cascadeOnDelete();
            $table->primary(['email_contact_id', 'email_list_id']);
        });

        Schema::create('email_messages', function (Blueprint $table) {
            $table->id();
            $table->string('subject')->nullable();
            $table->text('body')->nullable();
            $table->string('button_label')->nullable();
            $table->string('button_url', 500)->nullable();
            $table->string('reply_to')->nullable();
            $table->json('audience')->nullable();
            $table->string('status')->default('draft')->index(); // draft, sending, sent
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
        });

        Schema::create('email_recipients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('email_message_id')->constrained()->cascadeOnDelete();
            $table->foreignId('email_contact_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name')->nullable();
            $table->string('email');
            $table->string('status')->default('waiting'); // waiting, sending, sent, failed, stopped
            $table->boolean('was_new')->default(false);   // had never signed in when it was sent
            $table->boolean('notified')->default(false);  // the copy in their portal notifications
            $table->string('error', 500)->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            $table->unique(['email_message_id', 'email']);
            $table->index(['status', 'id']);
        });
    }

    public function down(): void
    {
        foreach (['email_recipients', 'email_messages', 'email_contact_email_list', 'email_lists', 'email_contacts'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
