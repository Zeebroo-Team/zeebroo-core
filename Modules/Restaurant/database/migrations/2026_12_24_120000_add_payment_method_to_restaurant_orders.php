<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * How the guest really paid: cash, card or transfer. The POS sale keeps
     * transfers as "card", which is what End of Day and the POS reports count.
     * Null = paid before this was recorded.
     */
    public function up(): void
    {
        foreach (['restaurant_orders', 'restaurant_order_payments'] as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->string('payment_method', 20)->nullable()->after('sale_id');
            });
        }
    }

    public function down(): void
    {
        foreach (['restaurant_orders', 'restaurant_order_payments'] as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->dropColumn('payment_method');
            });
        }
    }
};
