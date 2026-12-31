<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Where a guest booked: directly or on a website, with the price there and what the website was paid. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hotel_bookings', function (Blueprint $table): void {
            $table->string('source', 20)->default('direct'); // HotelBooking::SOURCES
            $table->string('source_name', 60)->nullable(); // typed, for other
            $table->string('source_ref', 60)->nullable(); // the booking number of the website
            $table->decimal('source_price', 14, 2)->nullable(); // rooms and package, service charge and tax included
            $table->decimal('source_paid', 14, 2)->default(0); // paid to the website, not to the hotel
            $table->decimal('own_package_total', 14, 2)->nullable(); // the hotel's own price, while the website's is used
        });

        Schema::table('hotel_booking_lines', function (Blueprint $table): void {
            $table->decimal('own_total', 14, 2)->nullable(); // the same for the rooms
        });
    }

    public function down(): void
    {
        Schema::table('hotel_booking_lines', fn (Blueprint $table) => $table->dropColumn('own_total'));
        Schema::table('hotel_bookings', fn (Blueprint $table) => $table->dropColumn(['source', 'source_name', 'source_ref', 'source_price', 'source_paid', 'own_package_total']));
    }
};
