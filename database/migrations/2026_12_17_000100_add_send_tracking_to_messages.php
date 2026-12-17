<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * claimed_at: when a worker took the message for sending (status "sending"). A message that
 *             stays "sending" long after this was left behind by a killed worker.
 * interrupted_count: how often sending was interrupted and retried automatically, so a message
 *             that keeps crashing the worker is eventually marked failed instead of looping.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->timestamp('claimed_at')->nullable()->after('status');
            $table->unsignedSmallInteger('interrupted_count')->default(0)->after('claimed_at');
            $table->index(['status', 'claimed_at']);
        });
    }

    public function down(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->dropIndex(['status', 'claimed_at']);
            $table->dropColumn(['claimed_at', 'interrupted_count']);
        });
    }
};
