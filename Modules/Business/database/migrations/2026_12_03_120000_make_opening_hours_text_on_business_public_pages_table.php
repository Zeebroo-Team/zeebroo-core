<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Opening hours is now rich text (HTML), which no longer fits a 1000-char string.
        Schema::table('business_public_pages', function (Blueprint $table) {
            $table->text('opening_hours')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('business_public_pages', function (Blueprint $table) {
            $table->string('opening_hours', 1000)->nullable()->change();
        });
    }
};
