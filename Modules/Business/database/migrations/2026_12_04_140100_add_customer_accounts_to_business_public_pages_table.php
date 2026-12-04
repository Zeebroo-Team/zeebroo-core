<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Lets customers sign up / sign in on the public page (member prices, profile, complaints). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('business_public_pages', function (Blueprint $table) {
            $table->boolean('customer_accounts')->default(true)->after('is_published');
        });
    }

    public function down(): void
    {
        Schema::table('business_public_pages', function (Blueprint $table) {
            $table->dropColumn('customer_accounts');
        });
    }
};
