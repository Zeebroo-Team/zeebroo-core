<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The POS tables that a hotel bill touches, with only the columns it needs. Call before the hotel payments migration. */
function hotelPosTables(): void
{
    $table = fn (string $name, array $ids = [], array $strings = [], array $amounts = [], array $dates = []) => Schema::create($name, function (Blueprint $t) use ($ids, $strings, $amounts, $dates) {
        $t->id();
        foreach ($ids as $c) {
            $t->unsignedBigInteger($c)->nullable();
        }
        foreach ($strings as $c) {
            $t->text($c)->nullable();
        }
        foreach ($amounts as $c) {
            $t->decimal($c, 14, 3)->nullable()->default(0);
        }
        foreach ($dates as $c) {
            $t->dateTime($c)->nullable();
        }
        $t->timestamps();
    });
    $table('settings', ['scope_id'], ['scope_type', 'key', 'value', 'value_type']);
    $table('business_public_pages', ['business_id'], ['slug']); // the business name in the address of the guest page
    $table('accounts', ['business_id'], ['name'], ['current_balance']);
    $table('ledger_transactions', ['business_id', 'user_id', 'transactionable_id', 'deduct_account_id', 'period_number', 'periods_total_snapshot'],
        ['transactionable_type', 'occurrence_date', 'currency', 'cadence_snapshot', 'meta'], ['amount']);
    $table('pos_sales', ['business_id', 'branch_id', 'pos_counter_id', 'user_id', 'pos_customer_id', 'credit_account_id', 'pos_gift_card_id', 'pos_coupon_id', 'is_settled'],
        ['sale_number', 'status', 'payment_method', 'channel', 'notes'],
        ['subtotal', 'discount_percent', 'discount_amount', 'coupon_discount', 'total', 'amount_paid', 'gift_card_amount', 'job_advance_amount', 'amount_tendered', 'change_amount'],
        ['sold_at', 'settled_at', 'credit_due_date']);
    $table('pos_sale_items', ['pos_sale_id', 'product_id', 'service_item_id', 'job_order_id', 'product_stock_layer_id', 'sort_order'],
        ['product_name', 'sku', 'serial_number'], ['quantity', 'unit_cost', 'unit_sell_price', 'discount_amount', 'line_total']);
    $table('pos_sale_reverts', ['business_id', 'pos_sale_id', 'user_id'], ['revert_number', 'reason', 'notes', 'sale_number', 'customer_name', 'payment_method', 'items'],
        ['sale_total', 'sale_cost', 'amount_paid', 'gift_card_refunded', 'returned_total', 'amount_refunded', 'account_reversed', 'stock_restored_qty'], ['sale_sold_at', 'reverted_at']);
    // Looked up by the POS when a sale is taken back; empty here
    foreach (['pos_sale_returns' => ['pos_sale_id'], 'pos_sale_return_items' => ['pos_sale_return_id'], 'pos_credit_payments' => ['pos_sale_id', 'business_id', 'pos_customer_id', 'user_id'], 'job_orders' => ['pos_sale_id'],
        'job_order_payments' => ['business_id'], 'pos_gift_card_transactions' => ['pos_sale_id'], 'customer_subscriptions' => ['pos_sale_id'],
        'pos_installment_plans' => ['pos_sale_id'], 'pos_sale_cheques' => ['pos_sale_id'], 'pos_coupons' => []] as $name => $ids) {
        $table($name, $ids, ['status', 'type', 'payment_method', 'reference'], ['amount'], ['returned_at', 'paid_at', 'cancelled_at']);
    }
    // Unpaid room service stops a check-out; the restaurant tests replace this with the real table
    $table('restaurant_orders', ['business_id', 'hotel_stay_id'], ['order_number', 'room_name', 'status']);
    $table('pos_cash_openings', ['business_id', 'user_id'], ['register_date'], ['opening_float']);
    $table('pos_cash_withdrawals', ['business_id', 'user_id'], ['register_date', 'note'], ['amount']);
}
