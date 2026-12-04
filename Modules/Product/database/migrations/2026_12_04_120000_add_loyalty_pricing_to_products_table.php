<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Loyalty customer pricing for loyalty-redeemable products: a separate selling
 * and wholesale price for customers selected at POS, plus an offer on top
 * (flat / percentage discount, free, or not for sale to those customers).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->decimal('loyalty_price', 12, 4)->nullable()->after('loyalty_redeemable');
            $table->decimal('loyalty_wholesale_price', 12, 4)->nullable()->after('loyalty_price');
            $table->string('loyalty_offer_type', 20)->nullable()->after('loyalty_wholesale_price');
            $table->decimal('loyalty_offer_value', 12, 4)->nullable()->after('loyalty_offer_type');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['loyalty_price', 'loyalty_wholesale_price', 'loyalty_offer_type', 'loyalty_offer_value']);
        });
    }
};
