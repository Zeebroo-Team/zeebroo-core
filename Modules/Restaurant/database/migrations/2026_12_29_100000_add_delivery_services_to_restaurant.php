<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Who delivers (Own Delivery, Uber Eats...). The name is kept, so an old order
        // still reads right after a service is renamed or deleted.
        Schema::table('restaurant_orders', function (Blueprint $table): void {
            $table->string('delivery_service', 36)->nullable();
            $table->string('delivery_service_name', 60)->nullable();
            $table->string('delivery_ref', 60)->nullable();   // the order number in the delivery app
            $table->string('price_type', 20)->nullable();     // wholesale, or null = normal prices
        });

        // Prices per delivery service: {"uber_eats": {"price": 700, "wholesale": 650}}
        Schema::table('restaurant_menu_items', function (Blueprint $table): void {
            $table->decimal('wholesale_price', 12, 2)->nullable();
            $table->json('service_prices')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('restaurant_menu_items', function (Blueprint $table): void {
            $table->dropColumn(['wholesale_price', 'service_prices']);
        });
        Schema::table('restaurant_orders', function (Blueprint $table): void {
            $table->dropColumn(['delivery_service', 'delivery_service_name', 'delivery_ref', 'price_type']);
        });
    }
};
