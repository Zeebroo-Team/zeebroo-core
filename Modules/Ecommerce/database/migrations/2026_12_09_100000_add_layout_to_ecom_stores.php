<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Website builder: one variant per storefront part (header, hero, card, product, checkout, footer).
        // Null = use the parts of the store's template preset.
        Schema::table('ecom_stores', function (Blueprint $table) {
            $table->json('layout')->nullable()->after('template');
        });
    }

    public function down(): void
    {
        Schema::table('ecom_stores', function (Blueprint $table) {
            $table->dropColumn('layout');
        });
    }
};
