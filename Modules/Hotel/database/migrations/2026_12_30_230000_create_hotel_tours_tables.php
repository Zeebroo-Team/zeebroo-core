<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Tour and taxi desk: outside services booked for guests, and what the hotel and the companies owe each other. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hotel_tour_companies', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('phone', 40)->nullable();
            $table->timestamps();

            $table->unique(['business_id', 'name']);
        });

        Schema::create('hotel_tour_services', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained('hotel_tour_companies')->cascadeOnDelete();
            $table->string('name', 80);
            $table->string('kind', 10)->default('taxi'); // taxi | tour | other
            $table->decimal('price', 12, 2)->default(0);
            $table->string('charge_per', 10)->default('trip'); // trip | person
            $table->string('commission_type', 10)->default('percent'); // percent | amount
            $table->decimal('commission_value', 12, 2)->default(0);
            $table->timestamps();
        });

        // A booked service copies the name and commission rule, so a later change of the service never touches it
        Schema::create('hotel_tours', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('booking_id')->constrained('hotel_bookings')->cascadeOnDelete();
            $table->foreignId('company_id')->constrained('hotel_tour_companies')->cascadeOnDelete();
            $table->foreignId('service_id')->nullable()->constrained('hotel_tour_services')->nullOnDelete();
            $table->string('name', 80);
            $table->string('kind', 10);
            $table->string('charge_per', 10);
            $table->string('commission_type', 10);
            $table->decimal('commission_value', 12, 2);
            $table->date('service_date');
            $table->string('service_time', 5)->nullable(); // HH:MM
            $table->unsignedSmallInteger('people')->default(1);
            $table->string('pickup', 150)->nullable();
            $table->string('driver', 200)->nullable();
            $table->string('notes', 500)->nullable();
            $table->decimal('price', 12, 2);      // what the guest pays, for everybody
            $table->decimal('commission', 12, 2); // the hotel's part of the price
            $table->string('pay_by', 10);         // room: on the guest's bill | direct: the guest pays the company
            $table->string('status', 10)->default('booked'); // booked | done | cancelled
            $table->string('cancel_reason', 200)->nullable();
            $table->string('user_name', 120)->nullable(); // who booked it
            $table->timestamps();

            $table->index(['business_id', 'status', 'service_date']);
        });

        // Above zero: paid to the company. Below zero: commission received from it
        Schema::create('hotel_tour_payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained('hotel_tour_companies')->cascadeOnDelete();
            $table->decimal('amount', 14, 2);
            $table->string('method', 20);
            $table->string('note', 200)->nullable();
            $table->string('user_name', 120)->nullable();
            $table->timestamp('paid_at')->nullable();

            $table->index(['business_id', 'paid_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hotel_tour_payments');
        Schema::dropIfExists('hotel_tours');
        Schema::dropIfExists('hotel_tour_services');
        Schema::dropIfExists('hotel_tour_companies');
    }
};
