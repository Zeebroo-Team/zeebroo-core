<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A line can be a hotel item, such as an umbrella. Its name is kept in item_name, so it stays readable when the item is deleted. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('goods_receive_note_items', function (Blueprint $table): void {
            $table->unsignedBigInteger('hotel_item_id')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('goods_receive_note_items', function (Blueprint $table): void {
            $table->dropIndex(['hotel_item_id']);
            $table->dropColumn('hotel_item_id');
        });
    }
};
