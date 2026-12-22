<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Combo / set meal: groups of dishes to choose from, e.g. Main: Kottu or Fried Rice
        Schema::table('restaurant_menu_items', function (Blueprint $table): void {
            $table->json('combo_groups')->nullable();
        });

        // The dishes of a combo are their own lines (for the kitchen and stock), at no price,
        // pointing to the combo line that carries the price.
        Schema::table('restaurant_order_items', function (Blueprint $table): void {
            $table->unsignedBigInteger('combo_parent_id')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('restaurant_order_items', function (Blueprint $table): void {
            $table->dropIndex(['combo_parent_id']);
            $table->dropColumn('combo_parent_id');
        });
        Schema::table('restaurant_menu_items', function (Blueprint $table): void {
            $table->dropColumn('combo_groups');
        });
    }
};
