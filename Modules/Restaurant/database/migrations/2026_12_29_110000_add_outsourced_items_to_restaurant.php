<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Food bought ready made (rolls, cakes) instead of cooked here
        Schema::table('restaurant_menu_items', function (Blueprint $table): void {
            $table->boolean('is_outsourced')->default(false);
            $table->boolean('outsource_track_stock')->default(true);
            $table->boolean('outsource_oversell')->default(true);      // may be sold when none is left
            $table->boolean('send_to_kitchen')->default(true);         // only read when is_outsourced
            $table->unsignedSmallInteger('outsource_expiry_days')->nullable();
            $table->unsignedBigInteger('outsource_supplier_id')->nullable();
            $table->decimal('outsource_low_stock', 12, 3)->nullable();
            $table->decimal('outsource_stock', 12, 3)->default(0);     // below 0: sold before its GRN was entered
            $table->decimal('outsource_cost', 12, 4)->nullable();      // what one cost on the last GRN
        });

        Schema::table('restaurant_order_items', function (Blueprint $table): void {
            $table->boolean('no_kitchen')->default(false);
            $table->json('outsource_batches')->nullable();             // [{batch_id, quantity, unit_cost}]
        });

        // One batch per GRN line: the one that expires first is sold first
        Schema::create('restaurant_outsource_batches', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('business_id');
            $table->unsignedBigInteger('menu_item_id');
            $table->unsignedBigInteger('grn_item_id')->nullable()->index();
            $table->decimal('quantity_received', 12, 3);
            $table->decimal('quantity_remaining', 12, 3);
            $table->decimal('quantity_expired', 12, 3)->default(0);    // moved to Wastage when it expired
            $table->decimal('unit_cost', 12, 4)->nullable();
            $table->date('received_on');
            $table->date('expires_on')->nullable();                    // the last day it can be sold
            $table->timestamps();

            $table->index(['menu_item_id', 'quantity_remaining'], 'rst_out_batches_item_idx');
            $table->index(['business_id', 'expires_on'], 'rst_out_batches_expiry_idx');
        });

        // Everything that changed the stock: grn, sale, restore, waste, expired, return, reset
        Schema::create('restaurant_outsource_moves', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('business_id');
            $table->unsignedBigInteger('menu_item_id')->nullable();
            $table->string('item_name');
            $table->unsignedBigInteger('batch_id')->nullable()->index();
            $table->unsignedBigInteger('order_id')->nullable()->index();
            $table->unsignedBigInteger('grn_id')->nullable();
            $table->string('type', 20);
            $table->decimal('quantity_change', 12, 3);
            $table->decimal('quantity_after', 12, 3);
            $table->decimal('unit_cost', 12, 4)->nullable();
            $table->string('reason')->nullable();
            $table->string('notes', 500)->nullable();
            $table->string('user_name')->nullable();
            $table->string('client_ref', 64)->nullable();
            $table->timestamps();

            $table->index(['business_id', 'type', 'created_at'], 'rst_out_moves_type_idx');
            $table->unique(['business_id', 'client_ref'], 'rst_out_moves_ref_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('restaurant_outsource_moves');
        Schema::dropIfExists('restaurant_outsource_batches');
        Schema::table('restaurant_order_items', function (Blueprint $table): void {
            $table->dropColumn(['no_kitchen', 'outsource_batches']);
        });
        Schema::table('restaurant_menu_items', function (Blueprint $table): void {
            $table->dropColumn([
                'is_outsourced', 'outsource_track_stock', 'outsource_oversell', 'send_to_kitchen', 'outsource_expiry_days',
                'outsource_supplier_id', 'outsource_low_stock', 'outsource_stock', 'outsource_cost',
            ]);
        });
    }
};
