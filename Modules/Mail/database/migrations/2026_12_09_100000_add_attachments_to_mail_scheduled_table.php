<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mail_scheduled', function (Blueprint $table) {
            // [{name, mime, disk, path, size}] - files live in private storage until sent/cancelled.
            $table->json('attachments')->nullable()->after('body');
        });
    }

    public function down(): void
    {
        Schema::table('mail_scheduled', function (Blueprint $table) {
            $table->dropColumn('attachments');
        });
    }
};
