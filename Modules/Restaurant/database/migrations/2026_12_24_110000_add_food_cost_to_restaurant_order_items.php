<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * What the whole line cost to make, saved when its ingredients are used, so
     * later price changes don't rewrite past profit. Null = not known (older
     * orders, or a dish with no recipe); reports then estimate it if they can.
     */
    public function up(): void
    {
        Schema::table('restaurant_order_items', function (Blueprint $table): void {
            $table->decimal('food_cost', 14, 4)->nullable()->after('unit_price');
        });
    }

    public function down(): void
    {
        Schema::table('restaurant_order_items', function (Blueprint $table): void {
            $table->dropColumn('food_cost');
        });
    }
};
