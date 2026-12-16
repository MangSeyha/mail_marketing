<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('templates', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->json('design')->nullable();   // builder JSON (settings + blocks)
            $table->longText('html')->nullable(); // rendered HTML
            $table->timestamps();
        });

        Schema::create('campaigns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('audience_id')->constrained()->cascadeOnDelete();
            $table->foreignId('segment_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('tag_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->string('subject')->nullable();
            $table->string('preview_text')->nullable();
            $table->string('from_name')->nullable();
            $table->string('from_email')->nullable();
            $table->string('reply_to')->nullable();
            $table->json('design')->nullable();
            $table->longText('html')->nullable();
            $table->string('status', 20)->default('draft'); // draft|scheduled|sending|sent|cancelled
            $table->boolean('track_opens')->default(true);
            $table->boolean('track_clicks')->default(true);
            $table->timestamp('scheduled_at')->nullable();
            $table->timestamp('sending_started_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->unsignedInteger('recipients_count')->default(0);
            $table->timestamps();

            $table->index(['status', 'scheduled_at']);
        });

        Schema::create('automations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('audience_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('trigger', 30);              // subscribed|tag_added|manual
            $table->foreignId('trigger_tag_id')->nullable()->constrained('tags')->nullOnDelete();
            $table->string('status', 20)->default('draft'); // draft|active|paused
            $table->boolean('allow_reentry')->default(false);
            $table->timestamps();
        });

        Schema::create('automation_steps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('automation_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('position')->default(0);
            $table->string('type', 20); // email|wait|add_tag|remove_tag|condition
            $table->json('config')->nullable();
            // email-step fields (kept as columns so the builder can be shared)
            $table->string('subject')->nullable();
            $table->string('preview_text')->nullable();
            $table->json('design')->nullable();
            $table->longText('html')->nullable();
            $table->timestamps();
        });

        Schema::create('automation_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('automation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('contact_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('position')->default(0);   // index into ordered steps
            $table->string('status', 20)->default('active');   // active|completed|exited
            $table->timestamp('next_run_at')->nullable();
            $table->foreignId('last_message_id')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'next_run_at']);
            $table->index(['automation_id', 'contact_id']);
        });

        // One row per email delivered to one contact (campaign or automation).
        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('campaign_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('automation_step_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('contact_id')->constrained()->cascadeOnDelete();
            $table->string('email');
            $table->string('status', 20)->default('queued'); // queued|sent|failed|bounced
            $table->text('error')->nullable();
            $table->unsignedInteger('opens_count')->default(0);
            $table->unsignedInteger('clicks_count')->default(0);
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('opened_at')->nullable();
            $table->timestamp('clicked_at')->nullable();
            $table->timestamp('bounced_at')->nullable();
            $table->timestamp('complained_at')->nullable();
            $table->timestamp('unsubscribed_at')->nullable();
            $table->timestamps();

            $table->unique(['campaign_id', 'contact_id']);
            $table->index(['campaign_id', 'status']);
            $table->index(['automation_step_id', 'status']);
            $table->index('email');
        });

        Schema::create('email_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('message_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20); // open|click|bounce|complaint|unsubscribe
            $table->text('url')->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['message_id', 'type']);
            $table->index(['type', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_events');
        Schema::dropIfExists('messages');
        Schema::dropIfExists('automation_runs');
        Schema::dropIfExists('automation_steps');
        Schema::dropIfExists('automations');
        Schema::dropIfExists('campaigns');
        Schema::dropIfExists('templates');
    }
};
