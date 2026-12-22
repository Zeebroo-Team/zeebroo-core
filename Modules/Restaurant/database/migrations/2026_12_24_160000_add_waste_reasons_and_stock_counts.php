<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('restaurant_stock_transactions', function (Blueprint $table): void {
            $table->string('reason', 200)->nullable();
            $table->string('user_name')->nullable();
            // The price on the day, so past waste keeps its value. Null = older rows.
            $table->decimal('unit_cost', 12, 4)->nullable();
            // Made by the till for each waste entry: a save sent twice counts once
            $table->uuid('client_ref')->nullable();
            $table->unique(['business_id', 'client_ref'], 'rst_stock_tx_client_ref_unique');
        });

        Schema::create('restaurant_stock_counts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->uuid('client_ref');
            $table->string('notes', 500)->nullable();
            $table->string('user_name')->nullable();
            $table->timestamps();
            $table->unique(['business_id', 'client_ref'], 'rst_stock_counts_client_ref_unique');
        });

        // Every ingredient that was counted, also when nothing was missing
        Schema::create('restaurant_stock_count_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('stock_count_id')->constrained('restaurant_stock_counts')->cascadeOnDelete();
            $table->foreignId('ingredient_id')->nullable()->constrained('restaurant_ingredients')->nullOnDelete();
            $table->string('name');
            $table->string('unit', 20);
            $table->decimal('expected', 12, 3);
            $table->decimal('counted', 12, 3);
            $table->decimal('unit_cost', 12, 4)->default(0);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('restaurant_stock_count_items');
        Schema::dropIfExists('restaurant_stock_counts');
        Schema::table('restaurant_stock_transactions', function (Blueprint $table): void {
            $table->dropUnique('rst_stock_tx_client_ref_unique');
            $table->dropColumn(['reason', 'user_name', 'unit_cost', 'client_ref']);
        });
    }
};
