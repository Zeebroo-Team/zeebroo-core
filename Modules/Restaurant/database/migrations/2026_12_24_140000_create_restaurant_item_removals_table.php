<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Dishes taken off an order after it was sent to the kitchen: what, who, when and why. */
    public function up(): void
    {
        Schema::create('restaurant_item_removals', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('business_id');
            $table->foreignId('order_id')->constrained('restaurant_orders')->cascadeOnDelete();
            $table->unsignedBigInteger('menu_item_id')->nullable();
            $table->string('name'); // with its options
            $table->unsignedSmallInteger('quantity');
            $table->decimal('unit_price', 12, 2)->default(0);
            $table->string('order_status', 20); // how far the kitchen was
            $table->boolean('food_made')->default(false);
            $table->string('reason')->nullable(); // asked once cooking has started
            $table->nullableMorphs('removed_by'); // a user or a cashier login
            $table->string('removed_by_name')->nullable();
            $table->timestamps();
            $table->index(['business_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('restaurant_item_removals');
    }
};
