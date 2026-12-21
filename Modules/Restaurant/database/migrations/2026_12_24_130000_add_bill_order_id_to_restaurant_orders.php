<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Dishes added after the kitchen started become a second order. This is the
     * first order of the bill they belong to, so both are paid together.
     * Null = the order is its own bill. Dine-in bills are grouped by table instead.
     */
    public function up(): void
    {
        Schema::table('restaurant_orders', function (Blueprint $table): void {
            $table->unsignedBigInteger('bill_order_id')->nullable()->after('table_id')->index();
        });
    }

    public function down(): void
    {
        Schema::table('restaurant_orders', function (Blueprint $table): void {
            $table->dropIndex(['bill_order_id']);
            $table->dropColumn('bill_order_id');
        });
    }
};
