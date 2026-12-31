<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Messages to guests about a booking, by email or WhatsApp. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hotel_messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('booking_id')->constrained('hotel_bookings')->cascadeOnDelete();
            $table->string('kind', 20); // confirmation | changed | cancelled | reminder | bill
            $table->string('channel', 10); // email | whatsapp
            $table->string('recipient', 191);
            $table->string('subject', 200)->nullable();
            $table->text('body');
            $table->string('status', 10); // sent | failed | opened (WhatsApp was opened; staff press send there)
            $table->string('error', 500)->nullable();
            $table->string('sent_by', 120)->nullable();
            $table->timestamps();
            $table->index(['booking_id', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hotel_messages');
    }
};
