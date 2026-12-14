<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per serial-numbered unit of a "track_serial" product.
 *
 * A serial is unique per product (two brands may share a serial, one product never).
 * status: in_stock -> sold (POS sale line or paid invoice) -> back to in_stock on a
 * return / revert; in_transit while a branch transfer is on the way.
 *
 * The sale, invoice, transfer and GRN links are plain ids (no foreign keys) so this
 * table does not depend on the POS / Sales / Purchase modules' tables.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_serials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->string('serial_number', 120);
            $table->string('status', 20)->default('in_stock');
            // How it was first recorded: manual, opening, grn, sale (typed at the till), invoice
            $table->string('source', 20)->default('manual');
            $table->unsignedBigInteger('product_stock_layer_id')->nullable();
            $table->unsignedBigInteger('goods_receive_note_item_id')->nullable();
            $table->unsignedBigInteger('stock_transfer_line_id')->nullable();
            $table->unsignedBigInteger('pos_sale_item_id')->nullable();
            $table->unsignedBigInteger('invoice_id')->nullable();
            $table->timestamp('sold_at')->nullable();
            $table->timestamps();

            $table->unique(['product_id', 'serial_number']);
            $table->index(['business_id', 'serial_number']);
            $table->index(['business_id', 'status']);
            $table->index('pos_sale_item_id');
            $table->index('invoice_id');
            $table->index('goods_receive_note_item_id');
            $table->index('stock_transfer_line_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_serials');
    }
};
