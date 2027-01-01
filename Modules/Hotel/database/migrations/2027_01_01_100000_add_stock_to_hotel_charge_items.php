<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** How many umbrellas, towels or soft drinks the hotel has, and every change of that number. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hotel_charge_items', function (Blueprint $table): void {
            $table->boolean('track_stock')->default(false);
            $table->unsignedInteger('stock')->default(0); // in the hotel now, without what guests have
            $table->unsignedInteger('low_stock')->nullable(); // warn at this number; empty: only when nothing is left
        });

        Schema::table('hotel_booking_charges', function (Blueprint $table): void {
            $table->unsignedBigInteger('item_id')->nullable(); // only when it was taken from the stock of this item
        });

        Schema::create('hotel_stock_moves', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('item_id')->nullable()->constrained('hotel_charge_items')->nullOnDelete();
            $table->string('item_name', 80); // stays when the item is deleted
            $table->string('type', 10); // see HotelStockMove::TYPES
            $table->integer('change'); // of the number in the hotel; a lost item was out already, so 0
            $table->unsignedInteger('quantity');
            $table->unsignedInteger('stock_after');
            $table->string('reason', 200)->nullable();
            $table->string('room_name', 60)->nullable();
            $table->string('user_name', 120)->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index(['business_id', 'item_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hotel_stock_moves');
        Schema::table('hotel_booking_charges', fn (Blueprint $table) => $table->dropColumn('item_id'));
        Schema::table('hotel_charge_items', fn (Blueprint $table) => $table->dropColumn(['track_stock', 'stock', 'low_stock']));
    }
};
