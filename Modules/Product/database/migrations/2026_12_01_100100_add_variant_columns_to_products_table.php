<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Product variants: a variant ("Polo T-Shirt - Red / M") is a normal products
 * row whose parent_product_id points at the main product ("Polo T-Shirt").
 *
 * Only nullable / defaulted columns are added, so every existing product keeps
 * parent_product_id = null and has_variants = false and behaves exactly as before.
 * restrictOnDelete: a main product can never be deleted while it still has
 * variants (deleting would otherwise cascade into their sales history).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->foreignId('parent_product_id')->nullable()->after('branch_id')
                ->constrained('products')->restrictOnDelete();
            $table->boolean('has_variants')->default(false)->after('is_bundle');
            $table->string('variant_label', 191)->nullable()->after('name');
            $table->json('variant_attribute_ids')->nullable()->after('has_variants');

            $table->index(['business_id', 'has_variants']);
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->dropIndex(['business_id', 'has_variants']);
            $table->dropForeign(['parent_product_id']);
            $table->dropColumn(['parent_product_id', 'has_variants', 'variant_label', 'variant_attribute_ids']);
        });
    }
};
