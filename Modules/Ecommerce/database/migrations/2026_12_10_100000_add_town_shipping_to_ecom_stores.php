<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ecom_stores', function (Blueprint $table) {
            // Town(s) the shop is in, comma separated. Orders to these towns pay
            // local_shipping_rate; every other town pays shipping_flat_rate (island-wide).
            // Null = one delivery fee for everyone.
            $table->string('shop_town', 255)->nullable()->after('shipping_flat_rate');
            $table->decimal('local_shipping_rate', 14, 2)->default(0)->after('shop_town');
        });
    }

    public function down(): void
    {
        Schema::table('ecom_stores', function (Blueprint $table) {
            $table->dropColumn(['shop_town', 'local_shipping_rate']);
        });
    }
};
