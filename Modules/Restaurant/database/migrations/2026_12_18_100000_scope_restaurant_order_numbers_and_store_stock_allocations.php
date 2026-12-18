<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Order numbers restart per business each day (ORD-yymmdd-001), so they
        // can only be unique within a business, not across the whole table.
        Schema::table('restaurant_orders', function (Blueprint $table): void {
            $table->dropUnique(['order_number']);
            $table->unique(['business_id', 'order_number']);
        });

        // Which stock batches a packaged product line came from, so removing
        // the line or cancelling the order can put the stock back.
        Schema::table('restaurant_order_items', function (Blueprint $table): void {
            $table->json('stock_allocations')->nullable()->after('product_id');
        });
    }

    public function down(): void
    {
        Schema::table('restaurant_order_items', function (Blueprint $table): void {
            $table->dropColumn('stock_allocations');
        });

        Schema::table('restaurant_orders', function (Blueprint $table): void {
            $table->dropUnique(['business_id', 'order_number']);
            $table->unique('order_number');
        });
    }
};
