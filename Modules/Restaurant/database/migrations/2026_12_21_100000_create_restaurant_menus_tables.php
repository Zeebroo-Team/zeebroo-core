<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Menus (Breakfast, Lunch, Delivery): which dishes are sold when, for which
// order types and at what price. A business with no menus sells every dish all day.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('restaurant_menus', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->string('name');
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            // [1..7], Monday = 1. Null = every day.
            $table->json('days')->nullable();
            // "HH:MM" on the restaurant's clock. Both null = all day. An end before the start runs past midnight.
            $table->string('start_time', 5)->nullable();
            $table->string('end_time', 5)->nullable();
            // ["dine_in", "takeaway", "delivery"]
            $table->json('order_types');
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->index(['business_id', 'sort_order']);
        });

        Schema::create('restaurant_menu_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('menu_id')->constrained('restaurant_menus')->cascadeOnDelete();
            $table->foreignId('menu_item_id')->constrained('restaurant_menu_items')->cascadeOnDelete();
            // Null = the dish's normal price
            $table->decimal('price', 12, 2)->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->unique(['menu_id', 'menu_item_id'], 'restaurant_menu_entry_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('restaurant_menu_entries');
        Schema::dropIfExists('restaurant_menus');
    }
};
