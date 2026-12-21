<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('restaurant_orders', function (Blueprint $table): void {
            // Rate and tax rules are copied onto the order when it is placed, so
            // changing the settings later does not reprice open orders.
            $table->decimal('service_charge_percent', 5, 2)->default(0)->after('discount_amount');
            $table->boolean('service_charge_waived')->default(false)->after('service_charge_percent');
            $table->decimal('service_charge', 12, 2)->default(0)->after('service_charge_waived');
            $table->json('tax_lines')->nullable()->after('service_charge');
            $table->decimal('tax_amount', 12, 2)->default(0)->after('tax_lines');
        });
    }

    public function down(): void
    {
        Schema::table('restaurant_orders', function (Blueprint $table): void {
            $table->dropColumn(['service_charge_percent', 'service_charge_waived', 'service_charge', 'tax_lines', 'tax_amount']);
        });
    }
};
