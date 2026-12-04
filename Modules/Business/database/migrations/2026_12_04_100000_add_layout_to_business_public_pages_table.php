<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The page parts the owner picked (header, hero, product card, footer) and their options.
        // null = the template's own parts with default options.
        Schema::table('business_public_pages', function (Blueprint $table) {
            $table->json('layout')->nullable()->after('text_color');
        });
    }

    public function down(): void
    {
        Schema::table('business_public_pages', function (Blueprint $table) {
            $table->dropColumn('layout');
        });
    }
};
