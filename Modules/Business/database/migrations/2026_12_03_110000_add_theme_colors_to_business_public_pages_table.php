<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Extra brand colours for the public page. null = use the template's own colour.
        Schema::table('business_public_pages', function (Blueprint $table) {
            $table->string('background_color', 20)->nullable()->after('accent_color');
            $table->string('text_color', 20)->nullable()->after('background_color');
        });
    }

    public function down(): void
    {
        Schema::table('business_public_pages', function (Blueprint $table) {
            $table->dropColumn(['background_color', 'text_color']);
        });
    }
};
