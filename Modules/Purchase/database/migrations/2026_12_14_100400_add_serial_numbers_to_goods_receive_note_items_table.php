<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Serial numbers received on a GRN line. They become product_serials rows (in stock)
 * when the GRN's stock is applied, so a GRN waiting for approval holds them here.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('goods_receive_note_items', function (Blueprint $table) {
            $table->json('serial_numbers')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('goods_receive_note_items', function (Blueprint $table) {
            $table->dropColumn('serial_numbers');
        });
    }
};
