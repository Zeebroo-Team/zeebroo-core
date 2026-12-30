<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A lower price for a room type on one night, set by staff to fill empty rooms. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hotel_special_prices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('room_type_id')->constrained('hotel_room_types')->cascadeOnDelete();
            $table->date('night');
            $table->decimal('price', 12, 2);
            $table->string('user_name', 120)->nullable(); // who set it
            $table->timestamps();

            $table->unique(['room_type_id', 'night']);
            $table->index(['business_id', 'night']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hotel_special_prices');
    }
};
