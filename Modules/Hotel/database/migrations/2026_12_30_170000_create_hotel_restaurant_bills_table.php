<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Restaurant orders charged to a guest's room. The guest pays them at check-out, with the rest of the hotel bill. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hotel_restaurant_bills', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('booking_id')->constrained('hotel_bookings')->cascadeOnDelete();
            $table->unsignedBigInteger('restaurant_order_id')->unique(); // an order is on one hotel bill only
            $table->string('order_number', 60);
            $table->decimal('amount', 14, 2); // with the restaurant's own service charge and tax
            $table->decimal('food_cost', 14, 2)->nullable(); // for the profit of the sale made at check-out
            $table->string('room_name', 60)->nullable();
            $table->string('user_name', 120)->nullable();
            $table->date('charged_on'); // the hotel's own date
            $table->timestamp('charged_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hotel_restaurant_bills');
    }
};
