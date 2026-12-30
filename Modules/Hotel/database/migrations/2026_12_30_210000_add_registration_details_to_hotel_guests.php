<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Optional details for the registration card. The address is on the customer already. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pos_customers', function (Blueprint $table): void {
            $table->string('nationality', 80)->nullable();
            $table->date('birth_date')->nullable();
        });
        Schema::table('hotel_bookings', function (Blueprint $table): void {
            $table->string('vehicle_number', 40)->nullable(); // can be another one on the next stay
        });
    }

    public function down(): void
    {
        Schema::table('hotel_bookings', function (Blueprint $table): void {
            $table->dropColumn('vehicle_number');
        });
        Schema::table('pos_customers', function (Blueprint $table): void {
            $table->dropColumn(['nationality', 'birth_date']);
        });
    }
};
