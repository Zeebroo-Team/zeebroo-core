<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What the rooms cost without a company or special price, so a booking can show that its price was changed. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hotel_booking_lines', function (Blueprint $table): void {
            $table->decimal('normal_total', 14, 2)->nullable(); // null: booked before this was saved
        });
    }

    public function down(): void
    {
        Schema::table('hotel_booking_lines', fn (Blueprint $table) => $table->dropColumn('normal_total'));
    }
};
