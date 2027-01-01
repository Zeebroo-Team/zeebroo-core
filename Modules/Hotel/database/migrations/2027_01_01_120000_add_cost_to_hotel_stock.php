<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What the hotel paid for its items, so the report can say what lost and damaged ones cost. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hotel_charge_items', fn (Blueprint $table) => $table->decimal('cost', 12, 2)->nullable()); // of one, when last bought
        Schema::table('hotel_stock_moves', function (Blueprint $table): void {
            $table->decimal('unit_cost', 12, 2)->nullable(); // at that time; empty: not known
            $table->unsignedBigInteger('charge_id')->nullable(); // a lost item: what the guest pays for it on the bill
        });
    }

    public function down(): void
    {
        Schema::table('hotel_stock_moves', fn (Blueprint $table) => $table->dropColumn(['unit_cost', 'charge_id']));
        Schema::table('hotel_charge_items', fn (Blueprint $table) => $table->dropColumn('cost'));
    }
};
