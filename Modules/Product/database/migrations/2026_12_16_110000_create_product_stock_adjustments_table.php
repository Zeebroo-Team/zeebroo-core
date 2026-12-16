<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A stock count changed by hand (Edit Product or a finalized Stock Audit), not by
 * a sale, GRN or transfer. Lowering a count draws from batches oldest first, so
 * a GRN batch can show 1 / 100 without 99 being sold: this log is what explains it.
 *
 * layer_changes: [{layer_id, before, after}] for every batch the change touched.
 * stock_audit_id is a plain id so this table does not depend on the POS module.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_stock_adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            // product_edit | stock_audit
            $table->string('source', 20)->default('product_edit');
            $table->unsignedBigInteger('stock_audit_id')->nullable();
            $table->decimal('quantity_before', 14, 3);
            $table->decimal('quantity_after', 14, 3);
            $table->decimal('quantity_change', 14, 3);
            $table->string('reason', 255)->nullable();
            $table->json('layer_changes')->nullable();
            $table->timestamps();

            $table->index(['product_id', 'created_at']);
            $table->index(['business_id', 'created_at']);
            $table->index('stock_audit_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_stock_adjustments');
    }
};
