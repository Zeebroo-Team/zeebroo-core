<?php

namespace Modules\Pos\Services;

use App\Models\User;
use Illuminate\Support\Collection;
use Modules\Account\Models\Account;
use Modules\Business\Models\Business;
use Modules\Pos\Models\Sale;
use Modules\Product\Models\Product;
use Modules\Product\Models\ProductUnit;
use Modules\Product\Services\ProductCatalogOptionsService;

class PosOnlineApiService
{
    public function __construct(
        private readonly PosCatalogService $catalog,
        private readonly PosSettingsService $posSettings,
        private readonly SaleService $sales,
        private readonly ProductCatalogOptionsService $catalogOptions,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function bootstrap(
        Business $business,
        ?User $user = null,
        ?string $search = null,
        ?int $categoryId = null,
        int $page = 1,
        int $perPage = 40,
        ?int $branchId = null,
        ?string $stockStatus = null,
        ?int $brandId = null,
        string $sort = 'name_asc',
        bool $recentSales = false,
        bool $discountOnly = false,
        bool $rentalOnly = false,
        bool $dynamicOnly = false,
        string $variantMode = PosCatalogService::VARIANTS_FLAT,
    ): array {
        $currency = (string) (get_settings('business.currency', '', $business) ?: '');
        $catalogOptions = $this->catalogOptions->optionsForBusiness($business);

        $branchPosSeparate     = (bool) get_settings('business.branch_pos_separate', false, $business);
        $branchProductSeparate = (bool) get_settings('business.branch_product_separate', false, $business);
        $branchStockSeparate   = (bool) get_settings('business.branch_stock_separate', false, $business);

        $effectiveBranchId = $branchPosSeparate ? $branchId : null;

        $paginated = $this->catalog->productCardsForPos(
            $business,
            filled($search) ? $search : null,
            $categoryId,
            $page,
            $perPage,
            $effectiveBranchId,
            $branchProductSeparate,
            $branchStockSeparate,
            $stockStatus,
            $brandId,
            $sort,
            $recentSales,
            $discountOnly,
            $rentalOnly,
            $dynamicOnly,
            $variantMode,
        );

        $branches = $business->branches()->get()
            ->map(fn ($b) => ['id' => (int) $b->id, 'name' => $b->name])
            ->values()->all();

        $brands = \Modules\Product\Models\ProductBrand::query()
            ->where('business_id', $business->id)
            ->where('is_active', true)
            ->orderBy('name')
            ->get()
            ->map(fn ($b) => ['id' => (int) $b->id, 'name' => $b->name])
            ->values()->all();

        return [
            'business' => $this->formatBusiness($business),
            'currency' => $currency,
            'channel' => Sale::CHANNEL_ONLINE,
            'categories' => $this->formatCategories($this->catalog->posCategories($business, $effectiveBranchId, $branchProductSeparate)),
            'products' => $paginated['data'],
            'products_meta' => $paginated['meta'],
            'accounts' => $this->formatAccounts(
                $this->paymentAccounts($business, $user),
            ),
            'today' => $this->sales->todaySummaryForBusiness($business),
            'settings' => $this->posSettings->forBusiness($business),
            'product_units' => $this->formatProductUnits($catalogOptions['units']),
            'branch_pos_separate' => $branchPosSeparate,
            'branch_product_separate' => $branchProductSeparate,
            'branches' => $branches,
            'selected_branch_id' => $effectiveBranchId,
            'brands' => $brands,
        ];
    }

    /**
     * @return Collection<int, Account>
     */
    public function paymentAccounts(Business $business, ?User $user): Collection
    {
        $query = Account::query()
            ->with(['bankType', 'bank', 'warehouse'])
            ->where('business_id', $business->id)
            ->orderBy('account_name');

        if ($user !== null) {
            $query->where('user_id', $user->id);
        }

        return $query->get();
    }

    /**
     * @return array<string, mixed>
     */
    public function formatBusiness(Business $business): array
    {
        return [
            'id' => (int) $business->id,
            'name' => $business->name,
        ];
    }

    /**
     * @param  Collection<int, \Modules\Product\Models\ProductCategory>  $categories
     * @return list<array<string, mixed>>
     */
    public function formatCategories(Collection $categories): array
    {
        return $categories->map(fn ($cat) => [
            'id' => (int) $cat->id,
            'name' => $cat->name,
        ])->values()->all();
    }

    /**
     * @param  Collection<int, Account>  $accounts
     * @return list<array<string, mixed>>
     */
    public function formatAccounts(Collection $accounts): array
    {
        return $accounts->map(fn (Account $account) => [
            'id' => (int) $account->id,
            'account_name' => $account->account_name,
            'label' => $account->deductOptionLabel(),
            'bank_type' => $account->bankType?->name,
            'bank' => $account->bank?->name,
        ])->values()->all();
    }

    /**
     * @param  Collection<int, ProductUnit>  $units
     * @return list<array<string, mixed>>
     */
    public function formatProductUnits(Collection $units): array
    {
        return $units->map(fn (ProductUnit $unit) => [
            'id' => (int) $unit->id,
            'name' => $unit->name,
            'abbreviation' => $unit->abbreviation,
            'label' => $unit->displayLabel(),
        ])->values()->all();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function formatProductCard(?Product $product): ?array
    {
        if ($product === null) {
            return null;
        }

        return $this->catalog->productCardForProduct($product);
    }

    /**
     * @return array<string, mixed>
     */
    public function formatSale(Sale $sale): array
    {
        $sale->loadMissing(['items.product', 'items.stockLayer', 'items.productRental','creditAccount', 'user', 'branch', 'customer', 'returns.items', 'giftCard', 'coupon', 'revert.user', 'cheque']);

        // Build returned-quantity map keyed by sale item id
        $returnedQtys = [];
        foreach ($sale->returns as $ret) {
            foreach ($ret->items as $ri) {
                $key = (int) $ri->pos_sale_item_id;
                $returnedQtys[$key] = round(($returnedQtys[$key] ?? 0.0) + (float) $ri->quantity, 3);
            }
        }

        return [
            'id' => (int) $sale->id,
            'sale_number' => $sale->sale_number,
            // Receipt number printed while the till was offline (e.g. OFF-0A63-261102-0005), if any
            'offline_ref' => $sale->offline_ref,
            'status' => $sale->status,
            'payment_method' => $sale->payment_method,
            'payment_method_label' => $sale->paymentMethodLabel(),
            'channel' => $sale->channel,
            'channel_label' => $sale->channelLabel(),
            'branch' => $sale->branch ? ['id' => (int) $sale->branch->id, 'name' => $sale->branch->name] : null,
            'subtotal' => round((float) $sale->subtotal, 2),
            'discount_percent' => $sale->discount_percent !== null ? round((float) $sale->discount_percent, 2) : null,
            'discount_amount' => round((float) $sale->discount_amount, 2),
            'total' => round((float) $sale->total, 2),
            'amount_paid' => round((float) $sale->amount_paid, 2),
            'gift_card_amount' => round((float) $sale->gift_card_amount, 2),
            // Part of the total covered by repair-job advances paid when the jobs were taken in
            'job_advance_amount' => round((float) $sale->job_advance_amount, 2),
            'gift_card' => $sale->giftCard ? [
                'id' => (int) $sale->giftCard->id,
                'code' => $sale->giftCard->code,
                'name' => $sale->giftCard->name,
                'balance' => round((float) $sale->giftCard->balance, 2),
            ] : null,
            'coupon_discount' => round((float) $sale->coupon_discount, 2),
            'coupon' => $sale->coupon ? [
                'id' => (int) $sale->coupon->id,
                'code' => $sale->coupon->code,
                'name' => $sale->coupon->name,
                'discount_type' => $sale->coupon->discount_type,
                'discount_value' => round((float) $sale->coupon->discount_value, 2),
            ] : null,
            'amount_tendered' => $sale->amount_tendered !== null ? round((float) $sale->amount_tendered, 2) : null,
            'change_amount' => $sale->change_amount !== null ? round((float) $sale->change_amount, 2) : null,
            'notes' => $sale->notes,
            'customer_name' => $sale->customer?->name,
            'pos_customer_id' => $sale->pos_customer_id !== null ? (int) $sale->pos_customer_id : null,
            'due_amount' => $sale->status === Sale::STATUS_COMPLETED ? $sale->creditDue() : 0.0,
            'credit_due_date' => $sale->credit_due_date?->format('Y-m-d'),
            'is_overdue' => $sale->isCreditOverdue(),
            'credit_payments' => $sale->payment_method === Sale::PAYMENT_CREDIT
                ? $sale->creditPayments()->with('user:id,name')->orderBy('paid_at')->get()->map(fn ($p) => [
                    'reference' => $p->reference,
                    'amount' => round((float) $p->amount, 2),
                    'payment_method' => $p->payment_method,
                    'paid_at' => $p->paid_at?->toIso8601String(),
                    'received_by' => $p->user?->name,
                ])->values()->all()
                : [],
            'sold_at' => $sale->sold_at?->toIso8601String(),
            'revert' => $sale->revert ? [
                'id' => (int) $sale->revert->id,
                'revert_number' => $sale->revert->revert_number,
                'reason_label' => $sale->revert->reasonLabel(),
                'notes' => $sale->revert->notes,
                'amount_refunded' => round((float) $sale->revert->amount_refunded, 2),
                'reverted_at' => $sale->revert->reverted_at?->toIso8601String(),
                'reverted_by' => $sale->revert->user?->name,
            ] : null,
            'cheque' => $sale->cheque ? $this->formatSaleCheque($sale->cheque, false) : null,
            'credit_account' => $sale->creditAccount ? [
                'id' => (int) $sale->creditAccount->id,
                'label' => $sale->creditAccount->deductOptionLabel(),
            ] : null,
            'cashier' => $sale->user ? [
                'id' => (int) $sale->user->id,
                'name' => $sale->user->name,
            ] : null,
            'items' => $sale->items->map(fn ($item) => [
                'id' => (int) $item->id,
                'product_id' => (int) $item->product_id,
                'job_order_id' => $item->job_order_id !== null ? (int) $item->job_order_id : null,
                'product_stock_layer_id' => $item->product_stock_layer_id !== null
                    ? (int) $item->product_stock_layer_id
                    : null,
                'product_name' => $item->product_name,
                'sku' => $item->sku,
                // Barcode of the exact product sold (a variant has its own SKU),
                // falling back to the product's current SKU for older rows.
                'barcode' => $item->sku ?: $item->product?->sku,
                // Barcode of the stock batch the unit came from, when it has one
                'batch_barcode' => $item->stockLayer?->batch_sku,
                'quantity' => round((float) $item->quantity, 3),
                'unit_cost' => $item->unit_cost !== null ? round((float) $item->unit_cost, 2) : null,
                'discount_amount' => round((float) ($item->discount_amount ?? 0), 2),
                'unit_sell_price' => round((float) $item->unit_sell_price, 2),
                'line_total' => round((float) $item->line_total, 2),
                'returned_quantity'   => round($returnedQtys[(int) $item->id] ?? 0.0, 3),
                'warranty_type'       => $item->warranty_type,
                'warranty_days'       => $item->warranty_days,
                'warranty_expires_at' => $item->warranty_expires_at?->toDateString(),
                'serial_number'       => $item->serial_number,
                'serial_conflict'     => (bool) $item->serial_conflict,
                'custom_requirement_values' => $item->custom_requirement_values ?? [],
                'rental_return_date'          => $item->productRental?->due_at?->toDateString(),
                'rental_daily_rate'           => $item->productRental !== null ? round((float) $item->productRental->daily_rate, 2) : null,
                'rental_late_fee_multiplier'  => $item->productRental !== null ? round((float) $item->productRental->late_fee_multiplier, 2) : null,
                'rental_late_fee'             => $item->productRental !== null ? round((float) $item->productRental->late_fee, 2) : null,
                'rental_status'               => $item->productRental?->status,
            ])->values()->all(),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function formatSaleList(Collection $sales): array
    {
        return $sales->map(fn (Sale $sale) => [
            'id' => (int) $sale->id,
            'sale_number' => $sale->sale_number,
            // Receipt number printed while the till was offline (e.g. OFF-0A63-261102-0005), if any
            'offline_ref' => $sale->offline_ref,
            'status' => $sale->status,
            'payment_method' => $sale->payment_method,
            'channel' => $sale->channel,
            'total' => round((float) $sale->total, 2),
            'cost' => $sale->items_cost !== null ? round((float) $sale->items_cost, 2) : null,
            'profit' => $sale->items_cost !== null ? round((float) $sale->total - (float) $sale->items_cost, 2) : null,
            'missing_cost' => (int) ($sale->items_missing_cost ?? 0) > 0,
            'items_count' => (int) ($sale->items_count ?? $sale->items()->count()),
            'sold_at' => $sale->sold_at?->toIso8601String(),
            'customer_name' => $sale->customer?->name,
            'pos_customer_id' => $sale->pos_customer_id !== null ? (int) $sale->pos_customer_id : null,
            'amount_paid' => round((float) $sale->amount_paid, 2),
            'due_amount' => $sale->status === Sale::STATUS_COMPLETED ? $sale->creditDue() : 0.0,
            'credit_due_date' => $sale->credit_due_date?->format('Y-m-d'),
            'is_overdue' => $sale->isCreditOverdue(),
            // Cheque sales: pending / cleared / bounced / cancelled (null for other methods)
            'cheque_status' => $sale->payment_method === Sale::PAYMENT_CHEQUE ? $sale->cheque?->status : null,
        ])->values()->all();
    }

    /**
     * Read-only list of processed sale returns (Sales Management → Returns tab).
     *
     * @return list<array<string, mixed>>
     */
    public function formatSaleReturnList(Collection $returns): array
    {
        return $returns->map(fn (\Modules\Pos\Models\SaleReturn $ret) => [
            'id' => (int) $ret->id,
            'return_number' => $ret->return_number,
            'sale_id' => $ret->pos_sale_id !== null ? (int) $ret->pos_sale_id : null,
            'sale_number' => $ret->sale?->sale_number,
            'customer_name' => $ret->sale?->customer?->name,
            'refund_method' => $ret->refund_method,
            'refund_method_label' => $ret->refundMethodLabel(),
            'refund_reason' => $ret->refund_reason,
            'refund_reason_label' => $ret->reasonLabel(),
            'total' => round((float) $ret->total, 2),
            'items_count' => (int) ($ret->items_count ?? $ret->items()->count()),
            'notes' => $ret->notes,
            'returned_at' => $ret->returned_at?->toIso8601String(),
            'cashier' => $ret->user ? [
                'id' => (int) $ret->user->id,
                'name' => $ret->user->name,
            ] : null,
        ])->values()->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function formatSaleReturn(\Modules\Pos\Models\SaleReturn $ret): array
    {
        $ret->loadMissing(['sale.customer', 'user', 'items']);

        return [
            'id' => (int) $ret->id,
            'return_number' => $ret->return_number,
            'sale_id' => $ret->pos_sale_id !== null ? (int) $ret->pos_sale_id : null,
            'sale_number' => $ret->sale?->sale_number,
            'customer_name' => $ret->sale?->customer?->name,
            'refund_method' => $ret->refund_method,
            'refund_method_label' => $ret->refundMethodLabel(),
            'refund_reason' => $ret->refund_reason,
            'refund_reason_label' => $ret->reasonLabel(),
            'total' => round((float) $ret->total, 2),
            'notes' => $ret->notes,
            'returned_at' => $ret->returned_at?->toIso8601String(),
            'cashier' => $ret->user ? [
                'id' => (int) $ret->user->id,
                'name' => $ret->user->name,
            ] : null,
            'items' => $ret->items->map(fn (\Modules\Pos\Models\SaleReturnItem $item) => [
                'id' => (int) $item->id,
                'product_name' => $item->product_name,
                'sku' => $item->sku,
                'quantity' => round((float) $item->quantity, 3),
                'unit_sell_price' => round((float) $item->unit_sell_price, 2),
                'line_total' => round((float) $item->line_total, 2),
            ])->values()->all(),
        ];
    }

    /**
     * A reverted bill (Sales → Reverted Bills). The list omits the item snapshot.
     *
     * @return array<string, mixed>
     */
    public function formatSaleRevert(\Modules\Pos\Models\SaleRevert $rev, bool $withItems = true): array
    {
        $rev->loadMissing('user:id,name');

        $data = [
            'id'                 => (int) $rev->id,
            'revert_number'      => $rev->revert_number,
            'sale_id'            => (int) $rev->pos_sale_id,
            'sale_number'        => $rev->sale_number,
            'customer_name'      => $rev->customer_name,
            'payment_method'     => $rev->payment_method,
            'reason'             => $rev->reason,
            'reason_label'       => $rev->reasonLabel(),
            'notes'              => $rev->notes,
            'sale_sold_at'       => $rev->sale_sold_at?->toIso8601String(),
            'sale_total'         => round((float) $rev->sale_total, 2),
            'sale_cost'          => round((float) $rev->sale_cost, 2),
            'amount_paid'        => round((float) $rev->amount_paid, 2),
            'gift_card_refunded' => round((float) $rev->gift_card_refunded, 2),
            'returned_total'     => round((float) $rev->returned_total, 2),
            'amount_refunded'    => round((float) $rev->amount_refunded, 2),
            'account_reversed'   => round((float) $rev->account_reversed, 2),
            'stock_restored_qty' => round((float) $rev->stock_restored_qty, 3),
            'items_count'        => count($rev->items ?? []),
            'reverted_at'        => $rev->reverted_at?->toIso8601String(),
            'reverted_by'        => $rev->user ? ['id' => (int) $rev->user->id, 'name' => $rev->user->name] : null,
        ];

        if ($withItems) {
            $data['items'] = array_values($rev->items ?? []);
        }

        return $data;
    }

    /**
     * A customer cheque (Sales → Cheques, Customers → Cheques). Inside a sale payload
     * the bill and customer are already known, so they are left out.
     *
     * @return array<string, mixed>
     */
    public function formatSaleCheque(\Modules\Pos\Models\SaleCheque $chq, bool $withSale = true): array
    {
        $chq->loadMissing(['depositAccount', 'claimedBy:id,name', 'user:id,name']);

        $data = [
            'id'             => (int) $chq->id,
            'sale_id'        => (int) $chq->pos_sale_id,
            'cheque_number'  => $chq->cheque_number,
            'bank_name'      => $chq->bank_name,
            'cheque_date'    => $chq->cheque_date?->format('Y-m-d'),
            'amount'         => round((float) $chq->amount, 2),
            'status'         => $chq->status,
            'status_label'   => $chq->statusLabel(),
            'is_due'         => $chq->isDue(),
            'is_claimable'   => $chq->isClaimable(),
            'deposit_account' => $chq->depositAccount ? [
                'id'    => (int) $chq->depositAccount->id,
                'label' => $chq->depositAccount->account_name.($chq->depositAccount->bank_name ? ' · '.$chq->depositAccount->bank_name : ''),
            ] : null,
            'claimed_at'     => $chq->claimed_at?->toIso8601String(),
            'claimed_by'     => $chq->claimedBy?->name,
            'bounced_at'     => $chq->bounced_at?->toIso8601String(),
            'bounce_reason'  => $chq->bounce_reason,
            'notes'          => $chq->notes,
            // Who took the cheque at the till, and when
            'received_by'    => $chq->user?->name,
            'created_at'     => $chq->created_at?->toIso8601String(),
        ];

        if ($withSale) {
            $chq->loadMissing(['sale:id,sale_number,status,total,sold_at', 'customer:id,name,phone']);
            $data['sale_number']   = $chq->sale?->sale_number;
            $data['sale_status']   = $chq->sale?->status;
            $data['sale_total']    = $chq->sale ? round((float) $chq->sale->total, 2) : null;
            $data['sold_at']       = $chq->sale?->sold_at?->toIso8601String();
            $data['customer']      = $chq->customer ? [
                'id'    => (int) $chq->customer->id,
                'name'  => $chq->customer->name,
                'phone' => $chq->customer->phone,
            ] : null;
        }

        return $data;
    }
}
