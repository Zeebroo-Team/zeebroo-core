<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Check-in gives each booked room a real room number: one stay per room.
 * A room is occupied while it has a stay without left_on, so the hand-set
 * is_occupied switch is gone.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hotel_stays', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('booking_id')->constrained('hotel_bookings')->cascadeOnDelete();
            $table->foreignId('room_id')->nullable()->constrained('hotel_rooms')->nullOnDelete();
            // The type of the room itself; differs from the booked type after an upgrade
            $table->foreignId('room_type_id')->nullable()->constrained('hotel_room_types')->nullOnDelete();
            $table->string('room_name', 60);
            $table->date('arrived_on');
            $table->date('left_on')->nullable();

            $table->index(['room_id', 'left_on']);
        });

        // hotel_bookings.status can now also be checked_in or checked_out
        Schema::table('hotel_bookings', function (Blueprint $table): void {
            $table->decimal('paid_amount', 14, 2)->default(0); // taken at check-out, on top of the advance
            $table->string('paid_method', 20)->nullable();
        });

        Schema::table('hotel_rooms', function (Blueprint $table): void {
            $table->dropColumn('is_occupied');
        });
    }

    public function down(): void
    {
        Schema::table('hotel_rooms', function (Blueprint $table): void {
            $table->boolean('is_occupied')->default(false);
        });
        Schema::table('hotel_bookings', function (Blueprint $table): void {
            $table->dropColumn(['paid_amount', 'paid_method']);
        });
        Schema::dropIfExists('hotel_stays');
    }
};
