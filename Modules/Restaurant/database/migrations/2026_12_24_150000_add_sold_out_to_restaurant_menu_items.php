<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Sold out for now, apart from is_available (switched off, so hidden).
     * sold_out_at set = sold out; sold_out_until null = until someone puts it back.
     */
    public function up(): void
    {
        Schema::table('restaurant_menu_items', function (Blueprint $table): void {
            $table->dateTime('sold_out_at')->nullable();
            $table->dateTime('sold_out_until')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('restaurant_menu_items', function (Blueprint $table): void {
            $table->dropColumn(['sold_out_at', 'sold_out_until']);
        });
    }
};
