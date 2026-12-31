<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Travel agents and companies that send guests, with their own room prices. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hotel_companies', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('kind', 10)->default('agent'); // agent | company
            $table->boolean('is_active')->default(true); // off: not in the list for new bookings
            $table->string('contact_person', 100)->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('address', 255)->nullable();
            $table->string('tax_number', 60)->nullable();
            $table->string('notes', 500)->nullable();
            $table->decimal('discount_percent', 5, 2)->default(0); // off the normal price of every room type
            $table->decimal('credit_limit', 14, 2)->nullable(); // null: no limit
            $table->unsignedSmallInteger('pay_days')->default(30);
            $table->timestamps();

            $table->unique(['business_id', 'name']);
        });

        // A fixed price per night. It is used instead of the percentage
        Schema::create('hotel_company_prices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('hotel_companies')->cascadeOnDelete();
            $table->foreignId('room_type_id')->constrained('hotel_room_types')->cascadeOnDelete();
            $table->decimal('price_per_night', 12, 2);

            $table->unique(['company_id', 'room_type_id']);
        });

        Schema::table('hotel_bookings', function (Blueprint $table): void {
            $table->foreignId('company_id')->nullable()->constrained('hotel_companies')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('hotel_bookings', fn (Blueprint $table) => $table->dropConstrainedForeignId('company_id'));
        Schema::dropIfExists('hotel_company_prices');
        Schema::dropIfExists('hotel_companies');
    }
};
