<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * products.unit holds a copy of the product unit's name (or abbreviation),
     * but was only 40 chars while product_units.name is 255. Picking a unit with
     * a long name made the product insert fail with "Data too long for column 'unit'".
     */
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->string('unit', 255)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->string('unit', 40)->nullable()->change();
        });
    }
};
