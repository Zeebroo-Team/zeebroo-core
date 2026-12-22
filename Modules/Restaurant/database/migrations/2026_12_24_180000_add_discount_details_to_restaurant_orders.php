<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // discount_amount was already there (always 0): these say how it was given.
        Schema::table('restaurant_orders', function (Blueprint $table): void {
            $table->string('discount_type', 10)->nullable();          // percent | amount
            $table->decimal('discount_value', 12, 2)->nullable();     // the % or this order's share of the amount
            $table->string('discount_reason', 255)->nullable();
            $table->string('discount_by_type')->nullable();
            $table->unsignedBigInteger('discount_by_id')->nullable();
            $table->string('discount_by_name')->nullable();
            $table->timestamp('discounted_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('restaurant_orders', function (Blueprint $table): void {
            $table->dropColumn(['discount_type', 'discount_value', 'discount_reason', 'discount_by_type', 'discount_by_id', 'discount_by_name', 'discounted_at']);
        });
    }
};
