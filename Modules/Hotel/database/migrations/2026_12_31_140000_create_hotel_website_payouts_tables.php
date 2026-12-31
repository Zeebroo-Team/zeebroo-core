<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The money that Booking.com and other websites send to the hotel for guests who paid there. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hotel_bookings', function (Blueprint $table): void {
            // The guest did not come, or cancelled too late, and the website still pays the hotel
            $table->decimal('source_kept', 14, 2)->default(0);
        });

        Schema::create('hotel_website_payouts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('source', 20);
            $table->string('source_name', 60); // as shown, also when the bookings change later
            $table->decimal('owed', 14, 2); // what the guests paid there
            $table->decimal('amount', 14, 2); // what the hotel got; the rest is the commission
            $table->string('method', 10);
            $table->dateTime('paid_at'); // the day the money arrived
            $table->string('note', 200)->nullable();
            $table->string('user_name', 120)->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason', 200)->nullable();
            $table->timestamps();

            $table->index(['business_id', 'paid_at']);
        });

        Schema::create('hotel_website_payout_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payout_id')->constrained('hotel_website_payouts')->cascadeOnDelete();
            $table->foreignId('booking_id')->constrained('hotel_bookings')->cascadeOnDelete();
            $table->decimal('owed', 14, 2);
            $table->decimal('amount', 14, 2);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hotel_website_payout_lines');
        Schema::dropIfExists('hotel_website_payouts');
        Schema::table('hotel_bookings', fn (Blueprint $table) => $table->dropColumn('source_kept'));
    }
};
