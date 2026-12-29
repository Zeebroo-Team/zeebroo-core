<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('goods_receive_notes', function (Blueprint $table): void {
            $table->string('kind', 20)->nullable();              // outsource = ready-made restaurant dishes, null = products
            $table->decimal('returned_total', 14, 2)->default(0); // sent back to the supplier, already taken off the total
        });

        // An outsourced line is a menu item, not a product
        Schema::table('goods_receive_note_items', function (Blueprint $table): void {
            $table->dropForeign(['product_id']);
            $table->unsignedBigInteger('product_id')->nullable()->change();
            $table->foreign('product_id')->references('id')->on('products')->cascadeOnDelete();
        });
        Schema::table('goods_receive_note_items', function (Blueprint $table): void {
            $table->unsignedBigInteger('menu_item_id')->nullable()->index();
            $table->string('item_name')->nullable();              // still reads right after the dish is renamed or deleted
            $table->date('expires_on')->nullable();
            $table->decimal('quantity_returned', 14, 3)->default(0);
        });
    }

    public function down(): void
    {
        // product_id stays nullable: outsourced lines have none
        Schema::table('goods_receive_note_items', function (Blueprint $table): void {
            $table->dropIndex(['menu_item_id']);
            $table->dropColumn(['menu_item_id', 'item_name', 'expires_on', 'quantity_returned']);
        });
        Schema::table('goods_receive_notes', function (Blueprint $table): void {
            $table->dropColumn(['kind', 'returned_total']);
        });
    }
};
