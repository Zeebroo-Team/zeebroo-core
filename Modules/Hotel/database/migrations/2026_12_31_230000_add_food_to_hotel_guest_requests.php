<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Food that a guest orders from the page behind the QR code. It waits here until the staff accept it. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hotel_guest_requests', function (Blueprint $table): void {
            $table->json('food')->nullable(); // the dishes, only for kind "food"
            $table->unsignedBigInteger('restaurant_order_id')->nullable(); // the Room Service order it became
        });
    }

    public function down(): void
    {
        Schema::table('hotel_guest_requests', fn (Blueprint $table) => $table->dropColumn(['food', 'restaurant_order_id']));
    }
};
