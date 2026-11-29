<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Self-service "Delete account" (mobile app Profile screen and the public
        // /account-deletion page; required by Google Play for apps with sign-up).
        // Set when the user asks; the account is disabled at the same moment and an
        // admin finishes the deletion from Admin > Users ("Deletion requested" filter).
        Schema::table('users', function (Blueprint $table): void {
            $table->timestamp('deletion_requested_at')->nullable()->after('is_active');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('deletion_requested_at');
        });
    }
};
