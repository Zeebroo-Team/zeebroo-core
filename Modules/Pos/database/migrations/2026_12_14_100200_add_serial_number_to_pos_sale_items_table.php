<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The serial number sold on a POS line (one unit per line), kept on the line so
 * receipts and reprints show it. serial_conflict marks an offline sale whose
 * serial had already been sold elsewhere when it synced; a manager fixes it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pos_sale_items', function (Blueprint $table) {
            $table->string('serial_number', 120)->nullable()->after('warranty_expires_at');
            $table->boolean('serial_conflict')->default(false)->after('serial_number');
            $table->index('serial_number');
        });
    }

    public function down(): void
    {
        Schema::table('pos_sale_items', function (Blueprint $table) {
            $table->dropIndex(['serial_number']);
            $table->dropColumn(['serial_number', 'serial_conflict']);
        });
    }
};
