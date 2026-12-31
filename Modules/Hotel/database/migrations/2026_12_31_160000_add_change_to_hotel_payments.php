<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A guest hands over a bigger USD or EUR note and gets change in own currency. For the cash drawer only: `amount` is what was paid. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hotel_payments', function (Blueprint $table): void {
            $table->decimal('foreign_given', 14, 2)->nullable(); // the notes; null: exactly foreign_amount
            $table->decimal('change_amount', 14, 2)->nullable(); // in own currency
        });
    }

    public function down(): void
    {
        Schema::table('hotel_payments', fn (Blueprint $table) => $table->dropColumn(['foreign_given', 'change_amount']));
    }
};
