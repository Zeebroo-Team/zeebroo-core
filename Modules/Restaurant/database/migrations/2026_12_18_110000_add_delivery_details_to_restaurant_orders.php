<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('restaurant_orders', function (Blueprint $table): void {
            $table->text('delivery_address')->nullable()->after('customer_phone');
            $table->decimal('delivery_fee', 12, 2)->default(0)->after('discount_amount');
            $table->string('rider_name')->nullable()->after('delivery_address');
        });
    }

    public function down(): void
    {
        Schema::table('restaurant_orders', function (Blueprint $table): void {
            $table->dropColumn(['delivery_address', 'delivery_fee', 'rider_name']);
        });
    }
};
