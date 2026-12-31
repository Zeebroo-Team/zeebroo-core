<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The hotel answers for its guests: who the tour companies are, their papers, and the driver and vehicle of each trip. */
return new class extends Migration
{
    private const COMPANY = [
        'contact_person', 'emergency_phone', 'whatsapp', 'email', 'address', 'registration_number', 'licence_number', 'licence_expires_on',
        'insurance_company', 'insurance_number', 'insurance_expires_on', 'bank_details', 'notes', 'status',
    ];

    public function up(): void
    {
        Schema::table('hotel_tour_companies', function (Blueprint $table): void {
            $table->string('contact_person', 100)->nullable();
            $table->string('emergency_phone', 40)->nullable(); // answered day and night
            $table->string('whatsapp', 40)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('address', 255)->nullable();
            $table->string('registration_number', 60)->nullable();
            $table->string('licence_number', 60)->nullable();
            $table->date('licence_expires_on')->nullable();
            $table->string('insurance_company', 100)->nullable();
            $table->string('insurance_number', 60)->nullable();
            $table->date('insurance_expires_on')->nullable();
            $table->string('bank_details', 500)->nullable();
            $table->string('notes', 500)->nullable();
            $table->string('status', 10)->default('unchecked'); // approved | unchecked | blocked
        });

        Schema::table('hotel_tours', function (Blueprint $table): void {
            $table->string('driver_phone', 40)->nullable();
            $table->string('vehicle_number', 40)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('hotel_tours', fn (Blueprint $table) => $table->dropColumn(['driver_phone', 'vehicle_number']));
        Schema::table('hotel_tour_companies', fn (Blueprint $table) => $table->dropColumn(self::COMPANY));
    }
};
