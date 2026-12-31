<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What guests can ask for: a paid service (laundry), a free item (towel) or something they give back (iron). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hotel_charge_items', function (Blueprint $table): void {
            $table->string('kind', 10)->default('paid'); // paid | free | lend
        });
    }

    public function down(): void
    {
        Schema::table('hotel_charge_items', fn (Blueprint $table) => $table->dropColumn('kind'));
    }
};
