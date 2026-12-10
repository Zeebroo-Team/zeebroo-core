<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ecom_stores', function (Blueprint $table) {
            // Extra questions the store owner adds to the checkout form:
            // [{key, label, type, required, options[], placeholder}]. See Store::normalizeCheckoutFields().
            $table->json('checkout_fields')->nullable()->after('min_order_amount');
        });

        Schema::table('ecom_orders', function (Blueprint $table) {
            // The customer's answers, with the label as it was at checkout: [{key, label, value}].
            $table->json('custom_fields')->nullable()->after('notes');
        });
    }

    public function down(): void
    {
        Schema::table('ecom_stores', function (Blueprint $table) {
            $table->dropColumn('checkout_fields');
        });

        Schema::table('ecom_orders', function (Blueprint $table) {
            $table->dropColumn('custom_fields');
        });
    }
};
