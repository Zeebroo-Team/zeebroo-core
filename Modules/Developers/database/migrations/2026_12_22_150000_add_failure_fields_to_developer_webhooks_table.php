<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Why a webhook is failing, kept on the webhook itself because delivery
 * rows are pruned after 30 days. Cleared on the next good send or when the
 * webhook is turned on again.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('developer_webhooks', function (Blueprint $table) {
            $table->string('last_error', 500)->nullable()->after('failure_count');
            $table->timestamp('last_failed_at')->nullable()->after('last_error');
            $table->timestamp('disabled_at')->nullable()->after('last_failed_at'); // turned itself off
        });
    }

    public function down(): void
    {
        Schema::table('developer_webhooks', function (Blueprint $table) {
            $table->dropColumn(['last_error', 'last_failed_at', 'disabled_at']);
        });
    }
};
