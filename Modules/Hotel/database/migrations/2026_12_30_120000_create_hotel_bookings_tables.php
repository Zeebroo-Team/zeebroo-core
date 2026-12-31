<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A booking holds a number of rooms per room type. The room itself is chosen at check-in. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hotel_bookings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('number'); // 1, 2, 3... per business, shown as BK-0001
            $table->string('status', 20)->default('confirmed'); // confirmed | cancelled | no_show
            $table->date('check_in');
            $table->date('check_out'); // departure day, not a night of the stay
            // The guest is a customer; the copy keeps the booking readable if that customer is deleted
            $table->foreignId('pos_customer_id')->nullable()->constrained('pos_customers')->nullOnDelete();
            $table->string('guest_name', 120);
            $table->string('guest_phone', 40)->nullable();
            // Prices are fixed when booked: a later price change does not touch them
            $table->foreignId('package_id')->nullable()->constrained('hotel_packages')->nullOnDelete();
            $table->string('package_name', 80)->nullable();
            $table->decimal('package_total', 14, 2)->default(0);
            $table->decimal('total', 14, 2)->default(0); // rooms + package
            $table->decimal('advance_amount', 14, 2)->default(0);
            $table->string('advance_method', 20)->nullable(); // cash | card | bank | other
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['business_id', 'number']);
            $table->index(['business_id', 'status', 'check_in', 'check_out']);
        });

        Schema::create('hotel_booking_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('booking_id')->constrained('hotel_bookings')->cascadeOnDelete();
            $table->foreignId('room_type_id')->nullable()->constrained('hotel_room_types')->nullOnDelete();
            $table->string('type_name', 60);
            $table->unsignedSmallInteger('rooms');
            $table->unsignedSmallInteger('guests'); // in all rooms of this line together
            $table->decimal('total', 14, 2); // all rooms, all nights
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hotel_booking_lines');
        Schema::dropIfExists('hotel_bookings');
    }
};
