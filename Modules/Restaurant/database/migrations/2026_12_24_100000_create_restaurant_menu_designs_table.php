<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Menu Designer: the look, web address and publish switch of a public menu page.
// One row per menu, plus one without a menu for the main link (menus running now).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('restaurant_menu_designs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignId('menu_id')->nullable()->constrained('restaurant_menus')->cascadeOnDelete();
            $table->string('slug', 70)->unique();
            $table->boolean('is_public')->default(false);
            // Null = the same look as the main link
            $table->json('design')->nullable();
            // The till's timezone, used when the business has none set
            $table->string('timezone', 64)->nullable();
            $table->timestamps();
            $table->unique(['business_id', 'menu_id'], 'restaurant_menu_design_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('restaurant_menu_designs');
    }
};
