<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A room can be added while the guest is in the hotel. Its nights before that day are not sold, and nights do not all cost the same any more. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hotel_stays', function (Blueprint $table): void {
            $table->date('added_on')->nullable(); // null: from the first night of the booking
        });
        // What one of the nights that are left costs, after a change during the stay. Null: every night costs the average
        Schema::table('hotel_booking_lines', function (Blueprint $table): void {
            $table->decimal('rest_per_night', 16, 4)->nullable();
        });
        Schema::table('hotel_bookings', function (Blueprint $table): void {
            $table->decimal('package_rest_per_night', 16, 4)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('hotel_bookings', fn (Blueprint $table) => $table->dropColumn('package_rest_per_night'));
        Schema::table('hotel_booking_lines', fn (Blueprint $table) => $table->dropColumn('rest_per_night'));
        Schema::table('hotel_stays', fn (Blueprint $table) => $table->dropColumn('added_on'));
    }
};
