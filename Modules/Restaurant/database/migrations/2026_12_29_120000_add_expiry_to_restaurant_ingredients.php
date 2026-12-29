<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('restaurant_ingredients', function (Blueprint $table): void {
            $table->unsignedSmallInteger('expiry_days')->nullable();       // fills in the date when stock comes in
            $table->boolean('auto_waste_expired')->default(true);          // off: only a notification, the stock stays
        });

        // Stock with an expiry date, one row per delivery. The rest of
        // restaurant_ingredients.quantity has no date.
        Schema::create('restaurant_ingredient_batches', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('business_id');
            $table->foreignId('ingredient_id')->constrained('restaurant_ingredients')->cascadeOnDelete();
            $table->unsignedBigInteger('grn_item_id')->nullable()->index();
            $table->decimal('quantity_received', 12, 3);
            $table->decimal('quantity_remaining', 12, 3);
            $table->decimal('quantity_expired', 12, 3)->default(0);        // moved to Wastage
            $table->date('received_on');
            $table->date('expires_on');                                    // the last day it can be used
            $table->timestamps();

            $table->index(['ingredient_id', 'expires_on'], 'rst_ingr_batches_item_idx');
            $table->index(['business_id', 'expires_on'], 'rst_ingr_batches_expiry_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('restaurant_ingredient_batches');
        Schema::table('restaurant_ingredients', function (Blueprint $table): void {
            $table->dropColumn(['expiry_days', 'auto_waste_expired']);
        });
    }
};
