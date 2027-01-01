<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A tour or taxi that a guest asks for on the page behind the QR code. It waits here until the staff accept it. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hotel_guest_requests', function (Blueprint $table): void {
            $table->json('tour')->nullable(); // service, day, time, people and pickup, only for kind "tour"
            $table->unsignedBigInteger('hotel_tour_id')->nullable(); // the booking in Tours & Taxi it became
        });
    }

    public function down(): void
    {
        Schema::table('hotel_guest_requests', fn (Blueprint $table) => $table->dropColumn(['tour', 'hotel_tour_id']));
    }
};
