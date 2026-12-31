<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Service charge and taxes on the hotel bill. The rates are copied from the hotel's bill
 * settings when a booking is made, so a later change never moves an agreed price.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hotel_bookings', function (Blueprint $table): void {
            $table->decimal('service_percent', 5, 2)->default(0);
            $table->json('tax_lines')->nullable(); // [{name, type: percentage|flat, value}]
        });
    }

    public function down(): void
    {
        Schema::table('hotel_bookings', function (Blueprint $table): void {
            $table->dropColumn(['service_percent', 'tax_lines']);
        });
    }
};
