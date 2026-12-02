<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Which attribute value a variant row has for each attribute
 * (variant "Polo - Red / M" -> Color = Red, Size = M).
 * restrictOnDelete on the attribute / value: a value used by a variant
 * cannot be deleted from the library.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_variant_values', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->foreignId('product_attribute_id')->constrained('product_attributes')->restrictOnDelete();
            $table->foreignId('product_attribute_value_id')->constrained('product_attribute_values')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['product_id', 'product_attribute_id']);
            $table->index('product_attribute_value_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_variant_values');
    }
};
