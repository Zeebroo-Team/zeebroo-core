<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Headers a business adds to its webhook requests, stored encrypted (encrypted:array). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('developer_webhooks', function (Blueprint $table) {
            $table->text('custom_headers')->nullable()->after('secret');
        });
    }

    public function down(): void
    {
        Schema::table('developer_webhooks', function (Blueprint $table) {
            $table->dropColumn('custom_headers');
        });
    }
};
