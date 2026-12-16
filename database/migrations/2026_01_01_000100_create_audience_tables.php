<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audiences', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();             // used in public signup form URLs
            $table->string('name');
            $table->string('from_name');
            $table->string('from_email');
            $table->string('reply_to')->nullable();
            $table->string('company')->nullable();      // shown in email footer (anti-spam laws)
            $table->string('address')->nullable();
            $table->boolean('double_opt_in')->default(false);
            // Hosted / embedded signup form settings
            $table->string('form_title')->nullable();
            $table->text('form_description')->nullable();
            $table->string('form_button')->default('Subscribe');
            $table->string('form_success_message')->nullable();
            $table->string('form_redirect_url')->nullable();
            $table->boolean('form_ask_name')->default(true);
            $table->timestamps();
        });

        Schema::create('contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('audience_id')->constrained()->cascadeOnDelete();
            $table->string('email');
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('phone', 50)->nullable();
            $table->string('status', 20)->default('subscribed'); // subscribed|unsubscribed|pending|cleaned
            $table->json('fields')->nullable();                    // custom fields
            $table->string('source', 40)->nullable();              // manual|import|form|api
            $table->string('confirm_token', 64)->nullable()->unique();
            $table->timestamp('subscribed_at')->nullable();
            $table->timestamp('unsubscribed_at')->nullable();
            $table->timestamps();

            $table->unique(['audience_id', 'email']);
            $table->index(['audience_id', 'status']);
            $table->index('email');
        });

        Schema::create('tags', function (Blueprint $table) {
            $table->id();
            $table->foreignId('audience_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->timestamps();
            $table->unique(['audience_id', 'name']);
        });

        Schema::create('contact_tag', function (Blueprint $table) {
            $table->foreignId('contact_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tag_id')->constrained()->cascadeOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->primary(['contact_id', 'tag_id']);
        });

        Schema::create('segments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('audience_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('match', 3)->default('all'); // all|any
            $table->json('conditions');
            $table->timestamps();
        });

        Schema::create('contact_imports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('audience_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('file_path');
            $table->string('original_name');
            $table->json('mapping')->nullable();
            $table->json('tag_ids')->nullable();
            $table->boolean('update_existing')->default(true);
            $table->string('status', 20)->default('pending'); // pending|processing|completed|failed
            $table->unsignedInteger('total')->default(0);
            $table->unsignedInteger('created_count')->default(0);
            $table->unsignedInteger('updated_count')->default(0);
            $table->unsignedInteger('skipped_count')->default(0);
            $table->json('errors')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contact_imports');
        Schema::dropIfExists('segments');
        Schema::dropIfExists('contact_tag');
        Schema::dropIfExists('tags');
        Schema::dropIfExists('contacts');
        Schema::dropIfExists('audiences');
    }
};
