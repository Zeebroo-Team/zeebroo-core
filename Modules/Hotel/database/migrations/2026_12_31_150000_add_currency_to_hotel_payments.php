<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A payment made in USD or EUR. `amount` stays in the hotel's own currency. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hotel_payments', function (Blueprint $table): void {
            $table->string('currency', 3)->nullable(); // null: the hotel's own currency
            $table->decimal('foreign_amount', 14, 2)->nullable(); // below zero when it was given back
            $table->decimal('rate', 18, 6)->nullable(); // own currency for 1 of the foreign one
        });
    }

    public function down(): void
    {
        Schema::table('hotel_payments', fn (Blueprint $table) => $table->dropColumn(['currency', 'foreign_amount', 'rate']));
    }
};
