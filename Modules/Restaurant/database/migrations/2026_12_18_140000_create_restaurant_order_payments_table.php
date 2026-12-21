<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Split bills: each part a guest pays is its own POS sale. One row per order the
// part covered, so an order is paid once its rows add up to its total.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('restaurant_order_payments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('business_id')->index();
            $table->unsignedBigInteger('order_id')->index();
            $table->unsignedBigInteger('sale_id')->nullable()->index();
            $table->decimal('amount', 14, 2);
            // 'amount' = an even share; 'items' = chosen dishes (items lists them)
            $table->string('mode', 10);
            $table->json('items')->nullable(); // [{order_item_id, quantity}]
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('restaurant_order_payments');
    }
};
