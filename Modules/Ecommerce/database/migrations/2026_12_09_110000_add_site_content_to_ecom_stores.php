<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ecom_stores', function (Blueprint $table) {
            // Extra contact details shown across the storefront.
            $table->string('whatsapp_number', 40)->nullable()->after('contact_phone');
            $table->boolean('whatsapp_chat')->default(true)->after('whatsapp_number'); // floating chat button
            $table->string('business_hours', 255)->nullable()->after('address');
            $table->string('map_url', 500)->nullable()->after('business_hours');
            // Homepage sections (ordered list of blocks). Null = Store::defaultSections().
            $table->json('sections')->nullable()->after('layout');
            // Policy pages: shipping, returns, privacy, terms (plain text).
            $table->json('pages')->nullable()->after('sections');
        });
    }

    public function down(): void
    {
        Schema::table('ecom_stores', function (Blueprint $table) {
            $table->dropColumn(['whatsapp_number', 'whatsapp_chat', 'business_hours', 'map_url', 'sections', 'pages']);
        });
    }
};
