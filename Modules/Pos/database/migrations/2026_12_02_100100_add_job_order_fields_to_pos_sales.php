<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A repair job handed back at the POS is a normal sale line (job_order_id).
 * The advance the customer paid when the job was taken in is used up on that
 * sale like a gift card: job_advance_amount is the part of the total it covers,
 * so the payment method (and the cash drawer) only counts the balance.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pos_sales', function (Blueprint $table) {
            $table->decimal('job_advance_amount', 14, 2)->default(0)->after('gift_card_amount');
        });

        Schema::table('pos_sale_items', function (Blueprint $table) {
            $table->foreignId('job_order_id')->nullable()->after('service_item_id')
                ->constrained('job_orders')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('pos_sale_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('job_order_id');
        });

        Schema::table('pos_sales', function (Blueprint $table) {
            $table->dropColumn('job_advance_amount');
        });
    }
};
