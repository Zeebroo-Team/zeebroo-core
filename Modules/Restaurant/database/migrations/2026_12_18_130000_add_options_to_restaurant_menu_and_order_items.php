<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // [{id, name, min, max, options: [{id, name, price}]}] - "Size (pick 1)", "Extras".
        Schema::table('restaurant_menu_items', function (Blueprint $table): void {
            $table->json('option_groups')->nullable()->after('dietary_tags');
        });

        // What was picked, copied at order time: [{group, name, price}].
        Schema::table('restaurant_order_items', function (Blueprint $table): void {
            $table->json('options')->nullable()->after('notes');
        });
    }

    public function down(): void
    {
        Schema::table('restaurant_order_items', function (Blueprint $table): void {
            $table->dropColumn('options');
        });
        Schema::table('restaurant_menu_items', function (Blueprint $table): void {
            $table->dropColumn('option_groups');
        });
    }
};
