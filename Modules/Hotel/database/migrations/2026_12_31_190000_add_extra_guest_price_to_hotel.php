<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A charge per night for more guests than the room price includes, and the room type whose price a guest pays after a room change. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hotel_room_types', function (Blueprint $table): void {
            $table->unsignedSmallInteger('included_guests')->nullable(); // guests in the room price; null: all
            $table->decimal('extra_guest_price', 14, 2)->nullable(); // per extra guest and night; null: free
        });
        Schema::table('hotel_booking_lines', function (Blueprint $table): void {
            $table->decimal('extra_per_night', 14, 2)->default(0); // for all extra guests of the line, in its total already
        });
        Schema::table('hotel_stays', function (Blueprint $table): void {
            // Differs from room_type_id when the guest was moved and the price was kept. Null: checked in before this was saved
            $table->foreignId('price_type_id')->nullable()->constrained('hotel_room_types')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('hotel_stays', fn (Blueprint $table) => $table->dropConstrainedForeignId('price_type_id'));
        Schema::table('hotel_booking_lines', fn (Blueprint $table) => $table->dropColumn('extra_per_night'));
        Schema::table('hotel_room_types', fn (Blueprint $table) => $table->dropColumn(['included_guests', 'extra_guest_price']));
    }
};
