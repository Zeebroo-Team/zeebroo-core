<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Who pays a booking, and the monthly invoices of travel agents and companies. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hotel_bookings', function (Blueprint $table): void {
            $table->string('bill_to', 10)->default('guest'); // guest | stay (company: rooms and package) | all (company: everything)
        });

        Schema::table('hotel_companies', function (Blueprint $table): void {
            $table->foreignId('pos_customer_id')->nullable()->constrained('pos_customers')->nullOnDelete(); // its credit is kept in Customers
        });

        Schema::create('hotel_invoices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained('hotel_companies')->cascadeOnDelete();
            $table->unsignedInteger('number');
            $table->string('month', 7); // 2026-12: the guests who left in this month
            $table->date('issued_on');
            $table->date('due_on');
            $table->decimal('total', 14, 2);
            $table->string('user_name', 120)->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->string('sent_to', 150)->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason', 200)->nullable();
            $table->timestamps();

            $table->unique(['business_id', 'number']);
        });

        // What is paid is not saved here: it comes from the credit of each stay's sale
        Schema::create('hotel_invoice_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('invoice_id')->constrained('hotel_invoices')->cascadeOnDelete();
            $table->foreignId('booking_id')->constrained('hotel_bookings')->cascadeOnDelete();
            $table->decimal('amount', 14, 2);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hotel_invoice_lines');
        Schema::dropIfExists('hotel_invoices');
        Schema::table('hotel_companies', fn (Blueprint $table) => $table->dropConstrainedForeignId('pos_customer_id'));
        Schema::table('hotel_bookings', fn (Blueprint $table) => $table->dropColumn('bill_to'));
    }
};
