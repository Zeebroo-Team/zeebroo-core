<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The guest bill: extra charges during the stay, a discount with a reason, and
 * a history of who changed what. hotel_bookings.total stays the price of the
 * rooms and package; HotelBooking::bill() adds the rest.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Price list of common extras. A charge copies the name and price, so a later change here never touches a bill
        Schema::create('hotel_charge_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->decimal('price', 12, 2)->default(0);
            $table->timestamps();

            $table->unique(['business_id', 'name']);
        });

        Schema::create('hotel_booking_charges', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('booking_id')->constrained('hotel_bookings')->cascadeOnDelete();
            $table->string('name', 80);
            $table->decimal('price', 12, 2);
            $table->decimal('quantity', 10, 2)->default(1);
            $table->decimal('total', 14, 2);
            $table->string('room_name', 60)->nullable(); // empty: for the whole booking
            $table->date('charged_on');
        });

        Schema::create('hotel_bill_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('booking_id')->constrained('hotel_bookings')->cascadeOnDelete();
            $table->string('text', 200);
            $table->string('reason', 200)->nullable();
            $table->string('user_name', 120)->nullable();
            $table->timestamp('created_at')->nullable();
        });

        Schema::table('hotel_bookings', function (Blueprint $table): void {
            $table->string('discount_type', 10)->nullable(); // percent | amount
            $table->decimal('discount_value', 14, 2)->default(0);
            $table->string('discount_reason', 200)->nullable();
            $table->string('discount_by', 120)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('hotel_bookings', function (Blueprint $table): void {
            $table->dropColumn(['discount_type', 'discount_value', 'discount_reason', 'discount_by']);
        });
        Schema::dropIfExists('hotel_bill_events');
        Schema::dropIfExists('hotel_booking_charges');
        Schema::dropIfExists('hotel_charge_items');
    }
};
