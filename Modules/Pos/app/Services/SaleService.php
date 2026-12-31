<?php

namespace Modules\Pos\Services;

use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Business\Models\Business;
use Modules\Pos\Models\Customer;
use Modules\Pos\Models\Sale;
use Modules\Pos\Models\SaleCheque;
use Modules\Pos\Models\SaleItem;
use Modules\Product\Models\Product;
use Modules\Product\Models\ProductStockLayer;
use Modules\Product\Services\ProductDiscountService;
use Modules\Product\Services\ProductPricingCandidatesService;
use Modules\Product\Services\ProductSerialService;
use Modules\Product\Services\SaleCampaignService;
use Modules\Product\Support\PricingCandidates;
use Modules\Service\Models\JobOrder;
use Modules\Service\Models\ServiceItem;
use Modules\Service\Services\JobOrderService;
use Modules\Service\Services\ServiceRequestService;

class SaleService
{
    private const MONEY_TOLERANCE = 0.005;

    public function __construct(
        private readonly SaleStockConsumptionService $stockConsumption,
        private readonly SalePaymentSettlementService $payments,
        private readonly ProductDiscountService $discountService,
        private readonly SaleCampaignService $campaignService,
        private readonly PosSettingsService $posSettings,
        private readonly ServiceRequestService $serviceRequests,
        private readonly PosNotificationService $notifications,
        private readonly CustomerSubscriptionService $subscriptions,
        private readonly ProductRentalService $rentals,
        private readonly GiftCardService $giftCards,
        private readonly CouponService $coupons,
        private readonly CustomerCreditService $customerCredit,
        private readonly ProductPricingCandidatesService $pricing,
        private readonly JobOrderService $jobOrders,
        private ?ProductSerialService $serialService = null,
    ) {
    }

    private function serials(): ProductSerialService
    {
        return $this->serialService ??= app(ProductSerialService::class);
    }

    /**
     * @return Collection<int, Sale>
     */
    public function listForBusiness(Business $business, ?string $search = null, ?int $limit = null): Collection
    {
        $query = $business->sales()
            ->with(['user', 'creditAccount', 'branch', 'customer', 'cheque:id,pos_sale_id,status'])
            ->withCount('items')
            // Cost of goods per sale (items with no unit_cost count as zero
            // and are flagged via items_missing_cost) for list-level profit.
            ->addSelect([
                'items_cost' => SaleItem::query()
                    ->selectRaw('COALESCE(SUM(unit_cost * quantity), 0)')
                    ->whereColumn('pos_sale_items.pos_sale_id', 'pos_sales.id'),
                'items_missing_cost' => SaleItem::query()
                    ->selectRaw('COUNT(*)')
                    ->whereColumn('pos_sale_items.pos_sale_id', 'pos_sales.id')
                    ->whereNull('unit_cost'),
            ]);

        $term = trim((string) $search);
        if ($term !== '') {
            $like = '%'.addcslashes($term, '%_\\').'%';
            $query->where(function ($builder) use ($like) {
                $builder->where('sale_number', 'like', $like)
                    ->orWhere('offline_ref', 'like', $like)
                    ->orWhere('notes', 'like', $like);
            });
        }

        $query->orderByDesc('sold_at')->orderByDesc('id');

        if ($limit !== null) {
            $query->limit($limit);
        }

        return $query->get();
    }

    public function businessHasSales(Business $business): bool
    {
        return $business->sales()->exists();
    }

    /**
     * Daily revenue/count buckets for a chart, always based on completed sales.
     *
     * @param  array{channel?: string, date_from?: string, date_to?: string}  $filters
     * @return list<array{date: string, count: int, total: float}>
     */
    public function dailyChartForBusiness(Business $business, array $filters = []): array
    {
        $query = $business->sales()->where('status', Sale::STATUS_COMPLETED);

        if (filled($filters['date_from'] ?? null)) {
            $query->whereDate('sold_at', '>=', $filters['date_from']);
        }
        if (filled($filters['date_to'] ?? null)) {
            $query->whereDate('sold_at', '<=', $filters['date_to']);
        }

        $channel = $filters['channel'] ?? 'all';
        if ($channel === Sale::CHANNEL_RETAIL) {
            $query->where('channel', Sale::CHANNEL_RETAIL);
        } elseif ($channel === Sale::CHANNEL_ONLINE) {
            $query->where('channel', Sale::CHANNEL_ONLINE);
        }

        if (filled($filters['payment_method'] ?? null)) {
            $query->where('payment_method', $filters['payment_method']);
        }

        return $query
            ->selectRaw('DATE(sold_at) as date, COUNT(*) as count, SUM(total) as total')
            ->groupBy('date')
            ->orderBy('date')
            ->get()
            ->map(fn ($r) => [
                'date'  => (string) $r->date,
                'count' => (int)    $r->count,
                'total' => round((float) $r->total, 2),
            ])
            ->all();
    }

    /**
     * Paginated + filtered list for the web index page.
     *
     * @param  array{q?: string, status?: string, date_from?: string, date_to?: string, channel?: string}  $filters
     * @return LengthAwarePaginator<Sale>
     */
    public function indexForBusiness(Business $business, array $filters = []): LengthAwarePaginator
    {
        $query = $business->sales()
            ->with(['user', 'branch', 'customer', 'cheque:id,pos_sale_id,status'])
            ->withCount('items');

        $this->applyIndexFilters($query, $filters);

        return $query->orderByDesc('sold_at')->orderByDesc('id')->paginate(25);
    }

    /**
     * Aggregate stats for the same filter set shown on the index page.
     *
     * @param  array{q?: string, status?: string, date_from?: string, date_to?: string, channel?: string}  $filters
     * @return array{count: int, completed_count: int, completed_total: float, void_count: int}
     */
    public function indexSummary(Business $business, array $filters = []): array
    {
        $query = $business->sales();
        $this->applyIndexFilters($query, $filters);

        $rows = (clone $query)->selectRaw(
            "COUNT(*) as total_count,
             SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as completed_count,
             SUM(CASE WHEN status = ? THEN total ELSE 0 END) as completed_total,
             SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as void_count",
            [Sale::STATUS_COMPLETED, Sale::STATUS_COMPLETED, Sale::STATUS_VOID]
        )->first();

        return [
            'count'           => (int)   ($rows->total_count     ?? 0),
            'completed_count' => (int)   ($rows->completed_count ?? 0),
            'completed_total' => (float) ($rows->completed_total ?? 0),
            'void_count'      => (int)   ($rows->void_count      ?? 0),
        ];
    }

    /** @param  array{q?: string, status?: string, date_from?: string, date_to?: string, channel?: string}  $filters */
    public function applyIndexFilters(\Illuminate\Database\Eloquent\Builder|\Illuminate\Database\Eloquent\Relations\Relation $query, array $filters): void
    {
        $term = trim((string) ($filters['q'] ?? ''));
        if ($term !== '') {
            $like = '%'.addcslashes($term, '%_\\').'%';
            $query->where(function ($b) use ($like) {
                $b->where('sale_number', 'like', $like)
                  ->orWhere('offline_ref', 'like', $like)
                  ->orWhere('notes', 'like', $like)
                  ->orWhereHas('customer', fn ($q) => $q->where('name', 'like', $like));
            });
        }

        $status = $filters['status'] ?? 'all';
        if ($status === Sale::STATUS_COMPLETED) {
            $query->where('status', Sale::STATUS_COMPLETED);
        } elseif ($status === Sale::STATUS_VOID) {
            $query->where('status', Sale::STATUS_VOID);
        }

        if (filled($filters['date_from'] ?? null)) {
            $query->whereDate('sold_at', '>=', $filters['date_from']);
        }
        if (filled($filters['date_to'] ?? null)) {
            $query->whereDate('sold_at', '<=', $filters['date_to']);
        }

        $channel = $filters['channel'] ?? 'all';
        if ($channel === Sale::CHANNEL_RETAIL) {
            $query->where('channel', Sale::CHANNEL_RETAIL);
        } elseif ($channel === Sale::CHANNEL_ONLINE) {
            $query->where('channel', Sale::CHANNEL_ONLINE);
        }

        if (filled($filters['payment_method'] ?? null)) {
            $query->where('payment_method', $filters['payment_method']);
        }
    }

    /**
     * @return array{count: int, total: float, online_count: int, online_total: float, gross_profit: float, items_sold: int}
     */
    public function todaySummaryForBusiness(Business $business): array
    {
        $start = now()->startOfDay();

        $base = $business->sales()
            ->where('status', Sale::STATUS_COMPLETED)
            ->where('sold_at', '>=', $start);

        $online = (clone $base)->where('channel', Sale::CHANNEL_ONLINE);

        $total = round((float) (clone $base)->sum('total'), 2);
        $items = (clone $base)->with('items')->get()->flatMap->items;
        $cogs = round((float) $items->sum(fn ($i) => (float) $i->unit_cost * (float) $i->quantity), 2);

        return [
            'count' => (int) (clone $base)->count(),
            'total' => $total,
            'online_count' => (int) $online->count(),
            'online_total' => round((float) $online->sum('total'), 2),
            'gross_profit' => round($total - $cogs, 2),
            'items_sold' => (int) $items->sum('quantity'),
        ];
    }

    /**
     * @param  list<array{product_id?: int, service_item_id?: int, item_type?: string, quantity: float|string}>  $items
     */
    public function checkout(
        Business $business,
        User $user,
        array $items,
        string $paymentMethod,
        ?int $creditAccountId,
        ?float $amountPaid,
        ?string $notes,
        string $channel = Sale::CHANNEL_RETAIL,
        ?float $discountPercent = null,
        ?float $amountTendered = null,
        ?int $customerId = null,
        bool $deferSettlement = false,
        ?int $branchId = null,
        ?string $scheduledAt = null,
        ?int $posCounterId = null,
        ?string $creditDueDate = null,
        ?float $discountFlat = null,
        ?string $giftCardCode = null,
        ?float $giftCardAmount = null,
        ?string $couponCode = null,
        // Mobile offline sales only (POST sales/offline). Left at their defaults
        // every other caller behaves exactly as before.
        ?\Carbon\CarbonInterface $soldAt = null,
        bool $honourClientPrices = false,
        ?string $clientUuid = null,
        ?string $offlineRef = null,
        // Cheque sales only: {cheque_number, cheque_date, bank_name?}
        ?array $cheque = null,
    ): Sale {
        $rawProductItems = array_values(array_filter(
            $items,
            fn ($i) => !in_array($i['item_type'] ?? 'product', ['service', 'job'], true) && !empty($i['product_id']),
        ));
        $rawServiceItems = array_values(array_filter(
            $items,
            fn ($i) => ($i['item_type'] ?? '') === 'service' && !empty($i['service_item_id']),
        ));
        // Repair jobs handed back: priced from the job itself (locked and checked inside the transaction).
        $jobLines = array_values(array_filter(
            $items,
            fn ($i) => ($i['item_type'] ?? '') === 'job' && !empty($i['job_order_id']),
        ));
        $jobIds = array_map(fn ($i) => (int) $i['job_order_id'], $jobLines);
        if (count($jobIds) !== count(array_unique($jobIds))) {
            throw ValidationException::withMessages(['items' => 'The same job is in the cart twice.']);
        }

        $productLines = $rawProductItems !== [] ? $this->normalizeCartItems($business, $rawProductItems, $honourClientPrices, $soldAt) : [];
        $serviceLines = $this->normalizeServiceCartItems($business, $rawServiceItems);

        if ($productLines === [] && $serviceLines === [] && $jobLines === []) {
            throw ValidationException::withMessages(['items' => 'Add at least one item to the cart.']);
        }

        $paymentMethod = $this->normalizePaymentMethod($paymentMethod);
        $channel       = $this->normalizeChannel($channel);

        if ($paymentMethod === Sale::PAYMENT_CHEQUE) {
            $cheque = $this->normalizeCheque($business, $customerId, $cheque);
            // The money only lands in an account when the cheque is claimed
            $deferSettlement = true;
        }

        $posSettings = $this->posSettings->forBusiness($business);
        $branchStockSeparate = (bool) ($posSettings['branch_stock_separate'] ?? false);

        // Deposit account switched off: ignore any account the client still sends
        if (empty($posSettings['use_deposit_account'])) {
            $creditAccountId = null;
        }

        // Auto-resolve deposit account from POS settings when none provided
        if ($creditAccountId === null && in_array($paymentMethod, [Sale::PAYMENT_CASH, Sale::PAYMENT_CARD], true)) {
            $creditAccountId = $posSettings['default_deposit_account_id'];
        }

        // Load active discounts for all products in the cart in one query. Same
        // resolver as the POS card, so a variant is charged its main product's
        // discount exactly as the card showed it.
        $cartProductIds = array_map(fn ($l) => (int) $l['product']->id, $productLines);
        $activeDiscounts = $this->pricing->activeForProducts($business, $cartProductIds);

        // Loyalty customer pricing: a sale with a customer pays the loyalty price /
        // offer on loyalty-redeemable products (walk-in sales keep the normal price).
        $loyaltyPricing = app(\Modules\Product\Services\ProductLoyaltyPricingService::class);
        $loyaltyCustomerType = $customerId !== null
            ? Customer::query()->whereKey($customerId)->where('business_id', $business->id)->value('customer_type') ?? 'retail'
            : null;

        $sale = DB::transaction(function () use ($business, $user, $productLines, $serviceLines, $jobLines, $paymentMethod, $creditAccountId, $amountPaid, $notes, $channel, $discountPercent, $discountFlat, $amountTendered, $customerId, $deferSettlement, $branchId, $branchStockSeparate, $activeDiscounts, $scheduledAt, $posCounterId, $creditDueDate, $giftCardCode, $giftCardAmount, $couponCode, $soldAt, $clientUuid, $offlineRef, $cheque, $loyaltyPricing, $loyaltyCustomerType) {
            $sale = $business->sales()->create([
                'branch_id'       => $branchId,
                'pos_counter_id'  => $posCounterId,
                'user_id' => $user->id,
                'sale_number' => $this->nextSaleNumber($business),
                'client_uuid' => $clientUuid,
                'offline_ref' => $offlineRef,
                'status' => Sale::STATUS_COMPLETED,
                'payment_method' => $paymentMethod,
                'channel' => $channel,
                'credit_account_id' => in_array($paymentMethod, [Sale::PAYMENT_CASH, Sale::PAYMENT_CARD], true)
                    ? $creditAccountId
                    : null,
                'pos_customer_id' => $customerId,
                'credit_due_date' => $paymentMethod === Sale::PAYMENT_CREDIT ? $creditDueDate : null,
                'subtotal' => 0,
                'total' => 0,
                'amount_paid' => 0,
                'notes' => filled($notes) ? trim((string) $notes) : null,
                'sold_at' => $soldAt ?? now(),
                'is_settled' => !$deferSettlement,
                'settled_at' => $deferSettlement ? null : now(),
            ]);

            $subtotal = 0.0;
            $sortOrder = 0;

            foreach ($productLines as $line) {
                /** @var Product $product */
                $product = $line['product'];
                $layerId = $line['product_stock_layer_id'] ?? null;
                $allocations = $layerId !== null
                    ? $this->stockConsumption->consumeFromLayer($product, (int) $layerId, $line['quantity'], $branchId, $branchStockSeparate)
                    : $this->stockConsumption->consumeFifo($product, $line['quantity'], $branchId, $branchStockSeparate);

                $isRentalLine = (bool) $product->is_rental;
                // An offline sale replayed later rents from the day it was sold.
                $rentFrom = \Carbon\Carbon::instance($soldAt ?? now())->startOfDay();
                $rentalReturnDate = $isRentalLine
                    ? ($line['rental_return_date'] ?? $rentFrom->copy()->addDays((int) $product->rental_max_days)->toDateString())
                    : null;
                // Rentals are billed as daily_rate × days, never for less than one day.
                $rentalDays = $isRentalLine
                    ? max(1, (int) $rentFrom->diffInDays(\Carbon\Carbon::parse($rentalReturnDate)->startOfDay()))
                    : null;

                // Resolve the applicable discount for this line — when multiple
                // sources (a manual per-product Discount and/or an active Sale
                // Campaign) apply, pick whichever gives the customer the best price.
                // Rentals are priced from the daily rate, not catalog discounts.
                $customUnitPrice = $line['custom_unit_price'] ?? null;
                if ($isRentalLine || $customUnitPrice !== null) {
                    $discount = null;
                } else {
                    $productDiscounts = $activeDiscounts->where('product_id', $product->id);
                    $suId = $line['product_selling_unit_id'] ?? null;
                    $representativePrice = (float) ($allocations[0]['unit_sell_price'] ?? 0);
                    $suCandidates   = $suId !== null ? $productDiscounts->where('product_selling_unit_id', $suId) : collect();
                    $baseCandidates = $productDiscounts->where('product_selling_unit_id', null);
                    $discount = $suCandidates->isNotEmpty()
                        ? PricingCandidates::pickBest($suCandidates, $representativePrice)
                        : PricingCandidates::pickBest($baseCandidates, $representativePrice);
                }

                $subscriptionSaleItemId = null;
                $subscriptionQty        = 0.0;
                $subscriptionUnitPrice  = null;
                $rentalSaleItemId       = null;
                $rentalQty              = 0.0;
                // The serial goes on the line's first sale item (a serial line is one unit)
                $serialNumber           = $line['serial_number'] ?? null;
                $serialSaleItem         = null;

                foreach ($allocations as $allocation) {
                    $rawPrice = $isRentalLine
                        ? round((float) $product->rental_daily_rate * $rentalDays, 2)
                        : ($customUnitPrice ?? (float) $allocation['unit_sell_price']);

                    // Apply product discount server-side
                    $discountPerUnit = 0.0;
                    if ($discount !== null) {
                        $discountPerUnit = $discount->discount_type === 'percentage'
                            ? round($rawPrice * ((float) $discount->discount_value / 100), 2)
                            : min((float) $discount->discount_value, $rawPrice);
                    }
                    $finalSellPrice = round(max(0.0, $rawPrice - $discountPerUnit), 2);

                    // Loyalty customer price replaces the catalog price; the saving
                    // is recorded as the line's discount. Cashier-set prices win.
                    if ($loyaltyCustomerType !== null && ! $isRentalLine && $customUnitPrice === null) {
                        $loyaltyPrice = $loyaltyPricing->unitPriceFor($product, $loyaltyCustomerType, $finalSellPrice);
                        if ($loyaltyPrice !== null) {
                            $finalSellPrice  = $loyaltyPrice;
                            $discountPerUnit = round(max(0.0, $rawPrice - $loyaltyPrice), 2);
                        }
                    }

                    // Apply optional cashier-entered per-item discount on top of catalog price
                    $itemDiscPct = isset($line['item_discount_percent']) ? (float) $line['item_discount_percent'] : 0.0;
                    if ($itemDiscPct > 0.0) {
                        $additionalDiscount = round($finalSellPrice * ($itemDiscPct / 100), 2);
                        $discountPerUnit    = round($discountPerUnit + $additionalDiscount, 2);
                        $finalSellPrice     = round(max(0.0, $finalSellPrice - $additionalDiscount), 2);
                    }

                    $lineTotal = round($allocation['quantity'] * $finalSellPrice, 2);
                    $subtotal = round($subtotal + $lineTotal, 2);

                    $warrantyType = $line['warranty_type'] ?? null;
                    $warrantyDate = isset($line['warranty_date']) ? $line['warranty_date'] : null;
                    $warrantyExpiresAt = ($warrantyType === 'date' && $warrantyDate)
                        ? $warrantyDate
                        : null;
                    $warrantyDays = $warrantyExpiresAt
                        ? max(0, $sale->sold_at->copy()->startOfDay()->diffInDays(\Carbon\Carbon::parse($warrantyExpiresAt)->startOfDay()))
                        : null;

                    $saleItem = SaleItem::query()->create([
                        'pos_sale_id' => $sale->id,
                        'product_id' => $product->id,
                        'product_stock_layer_id' => $allocation['product_stock_layer_id'],
                        'product_name' => $product->name,
                        'sku' => $product->sku,
                        'selling_unit_label'  => $line['selling_unit_label'] ?? null,
                        'selling_unit_factor' => isset($line['selling_unit_factor']) ? round((float) $line['selling_unit_factor'], 6) : null,
                        'quantity' => $allocation['quantity'],
                        'unit_cost' => $allocation['unit_cost'],
                        'discount_amount' => $discountPerUnit,
                        'unit_sell_price' => $finalSellPrice,
                        'line_total' => $lineTotal,
                        'sort_order' => $sortOrder++,
                        'warranty_type'       => $warrantyType,
                        'warranty_days'       => $warrantyDays,
                        'warranty_expires_at' => $warrantyExpiresAt,
                        ...($serialNumber !== null && $serialSaleItem === null ? ['serial_number' => $serialNumber] : []),
                    ]);
                    if ($serialNumber !== null && $serialSaleItem === null) {
                        $serialSaleItem = $saleItem;
                    }

                    if ($product->is_subscription) {
                        $subscriptionSaleItemId ??= $saleItem->id;
                        $subscriptionQty       += (float) $allocation['quantity'];
                        $subscriptionUnitPrice  = $finalSellPrice;
                    }

                    if ($product->is_rental) {
                        $rentalSaleItemId ??= $saleItem->id;
                        $rentalQty        += (float) $allocation['quantity'];
                    }
                }

                if ($serialSaleItem !== null && $product->track_serial) {
                    $serialSaleItem->setRelation('sale', $sale);
                    $this->serials()->claimForSaleItem($serialSaleItem, $product, $serialNumber, $branchId, offline: $soldAt !== null);
                }

                if ($product->is_subscription && $subscriptionQty > 0) {
                    $this->subscriptions->createForSaleLine(
                        $business,
                        $product,
                        $sale->id,
                        $subscriptionSaleItemId,
                        $customerId,
                        (float) $subscriptionUnitPrice,
                        $subscriptionQty,
                    );
                }

                if ($isRentalLine && $rentalQty > 0) {
                    $this->rentals->createForSaleLine(
                        $business,
                        $product,
                        $sale->id,
                        $rentalSaleItemId,
                        $customerId,
                        $branchId,
                        (float) $product->rental_daily_rate,
                        $rentalQty,
                        $rentalReturnDate,
                        $rentFrom->toDateString(),
                    );
                }
            }

            foreach ($serviceLines as $svcLine) {
                /** @var ServiceItem $service */
                $service  = $svcLine['service'];
                $qty      = (float) $svcLine['quantity'];
                $price    = round((float) $service->price, 2);
                $svcDiscPct = isset($svcLine['item_discount_percent']) ? (float) $svcLine['item_discount_percent'] : 0.0;
                if ($svcDiscPct > 0.0) {
                    $price = round(max(0.0, $price * (1 - $svcDiscPct / 100)), 2);
                }
                $lineTotal = round($qty * $price, 2);
                $subtotal  = round($subtotal + $lineTotal, 2);

                $svcWarrantyType = $svcLine['warranty_type'] ?? null;
                $svcWarrantyDate = $svcLine['warranty_date'] ?? null;
                $svcWarrantyExpiresAt = ($svcWarrantyType === 'date' && $svcWarrantyDate)
                    ? $svcWarrantyDate
                    : null;
                $svcWarrantyDays = $svcWarrantyExpiresAt
                    ? max(0, $sale->sold_at->copy()->startOfDay()->diffInDays(\Carbon\Carbon::parse($svcWarrantyExpiresAt)->startOfDay()))
                    : null;

                SaleItem::query()->create([
                    'pos_sale_id'         => $sale->id,
                    'service_item_id'     => $service->id,
                    'product_id'          => null,
                    'product_name'        => $service->name,
                    'sku'                 => null,
                    'quantity'            => $qty,
                    'unit_cost'           => 0,
                    'discount_amount'     => 0,
                    'unit_sell_price'     => $price,
                    'line_total'          => $lineTotal,
                    'sort_order'          => $sortOrder++,
                    'warranty_type'       => $svcWarrantyType,
                    'warranty_days'       => $svcWarrantyDays,
                    'warranty_expires_at' => $svcWarrantyExpiresAt,
                    'custom_requirement_values' => $svcLine['custom_requirement_values'] ?? null,
                ]);

                // One ServiceRequest per unit so each appointment is tracked individually
                $units = max(1, (int) round($qty));
                for ($u = 0; $u < $units; $u++) {
                    $this->serviceRequests->create($business, [
                        'service_item_id' => $service->id,
                        'customer_id'     => $customerId,
                        'title'           => $service->name,
                        'notes'           => $notes,
                        'scheduled_at'    => $scheduledAt,
                        'total_price'     => $price,
                    ]);
                }

                // Deduct bound products from stock (FIFO) scaled by service quantity
                $service->loadMissing('products');
                foreach ($service->products as $boundProduct) {
                    $deductQty = round((float) $boundProduct->pivot->qty * $qty, 3);
                    if ($deductQty <= 0) {
                        continue;
                    }
                    $this->stockConsumption->consumeFifo($boundProduct, $deductQty, $branchId, $branchStockSeparate);
                }
            }

            // Repair jobs handed back: one line each at the job's selling price
            // (the job cost is the line's cost, so profit reports include it).
            // The advance they hold is used up below, like a gift card.
            /** @var list<JobOrder> $jobs */
            $jobs = [];
            $jobAdvanceHeld = 0.0;
            foreach ($jobLines as $jobLine) {
                $job   = $this->jobOrders->lockForIssue($business, (int) $jobLine['job_order_id']);
                $price = round((float) $job->selling_price, 2);
                $jobDiscPct = isset($jobLine['item_discount_percent']) ? min(100.0, max(0.0, (float) $jobLine['item_discount_percent'])) : 0.0;

                // A job with a bill: one sale line per job line, so parts show with
                // their own warranty and product sales reports count them. Parts
                // taken from stock on the job are not taken again; parts left
                // to be taken at the sale come out of stock here.
                if ($job->lines->isNotEmpty()) {
                    $jobWarranty = $job->warranty_days ? $job->warranty_days.' days' : null;
                    $tookStock   = false;
                    foreach ($job->lines as $jl) {
                        $qty       = max(0.001, (float) $jl->quantity);
                        if ($jl->isProduct() && ! $jl->holdsStock() && $jl->product !== null) {
                            $this->jobOrders->takeLineStock($jl, $jl->product, $qty, $branchId, $branchStockSeparate);
                            $jl->take_stock_now = true;
                            $jl->save();
                            $tookStock = true;
                        }
                        $listTotal = round($qty * (float) $jl->unit_price, 2);
                        $lineTotal = round((float) $jl->line_total, 2);
                        if ($jobDiscPct > 0.0) {
                            $lineTotal = round(max(0.0, $lineTotal - round($lineTotal * $jobDiscPct / 100, 2)), 2);
                        }
                        $subtotal = round($subtotal + $lineTotal, 2);
                        $wty = $this->jobOrders->warrantyFrom(
                            $jl->warranty ?? ($jl->isProduct() ? null : $jobWarranty),
                            $sale->sold_at,
                        );
                        $allocations = (array) ($jl->stock_allocations ?? []);

                        SaleItem::query()->create([
                            'pos_sale_id'            => $sale->id,
                            'job_order_id'           => $job->id,
                            'product_id'             => $jl->isProduct() ? $jl->product_id : null,
                            'product_stock_layer_id' => count($allocations) === 1 ? ($allocations[0]['product_stock_layer_id'] ?? null) : null,
                            'service_item_id'        => null,
                            'product_name'           => mb_substr($jl->description.($jl->is_free ? ' (Free)' : ''), 0, 255),
                            'sku'                    => $jl->isProduct() && $jl->product?->sku ? $jl->product->sku : $job->job_number,
                            'quantity'               => $qty,
                            'unit_cost'              => $jl->unit_cost !== null ? round((float) $jl->unit_cost, 2) : null,
                            'discount_amount'        => round(max(0.0, $listTotal - $lineTotal) / $qty, 2),
                            'unit_sell_price'        => round($lineTotal / $qty, 2),
                            'line_total'             => $lineTotal,
                            'sort_order'             => $sortOrder++,
                            'warranty_type'          => $wty['type'],
                            'warranty_days'          => $wty['days'],
                            'warranty_expires_at'    => $wty['expires_at'],
                            // The job's intake details (serial no, model…) ride on its first line
                            'custom_requirement_values' => $jl->is($job->lines->first()) ? ($job->field_values ?: null) : null,
                        ]);
                    }

                    // The job's cost follows what the stock taken at the sale cost
                    if ($tookStock) {
                        $costed = $job->lines->filter(fn ($l) => $l->unit_cost !== null);
                        if ($costed->isNotEmpty()) {
                            $job->forceFill(['cost_amount' => round((float) $costed->sum(fn ($l) => (float) $l->unit_cost * (float) $l->quantity), 2)])->save();
                        }
                    }

                    $jobs[] = $job;
                    $jobAdvanceHeld = round($jobAdvanceHeld + (float) $job->advance_amount, 2);

                    continue;
                }

                $jobDisc    = $jobDiscPct > 0.0 ? round($price * $jobDiscPct / 100, 2) : 0.0;
                $sellPrice  = round(max(0.0, $price - $jobDisc), 2);
                $subtotal   = round($subtotal + $sellPrice, 2);

                $warrantyExpiresAt = $job->warranty_days
                    ? $sale->sold_at->copy()->startOfDay()->addDays((int) $job->warranty_days)->toDateString()
                    : null;

                SaleItem::query()->create([
                    'pos_sale_id'         => $sale->id,
                    'job_order_id'        => $job->id,
                    'product_id'          => null,
                    'service_item_id'     => null,
                    'product_name'        => mb_substr($job->job_number.' - '.$job->title, 0, 255),
                    'sku'                 => $job->job_number,
                    'quantity'            => 1,
                    'unit_cost'           => $job->cost_amount !== null ? round((float) $job->cost_amount, 2) : null,
                    'discount_amount'     => $jobDisc,
                    'unit_sell_price'     => $sellPrice,
                    'line_total'          => $sellPrice,
                    'sort_order'          => $sortOrder++,
                    'warranty_type'       => $warrantyExpiresAt ? 'date' : null,
                    'warranty_days'       => $job->warranty_days ?: null,
                    'warranty_expires_at' => $warrantyExpiresAt,
                    'custom_requirement_values' => $job->field_values ?: null,
                ]);

                $jobs[] = $job;
                $jobAdvanceHeld = round($jobAdvanceHeld + (float) $job->advance_amount, 2);
            }

            if ($discountFlat !== null && $discountFlat > 0) {
                $discountAmount       = round(min($discountFlat, $subtotal), 2);
                $discountPercentValue = null; // flat discount — don't store a derived percent
            } else {
                $discountPercentValue = $discountPercent !== null
                    ? round(max(0, min(100, $discountPercent)), 2)
                    : null;
                $discountAmount = $discountPercentValue !== null && $discountPercentValue > 0
                    ? round($subtotal * ($discountPercentValue / 100), 2)
                    : 0.0;
            }
            // Coupon is taken off what's left after the order discount; the server
            // works the amount out itself so the client can't inflate it.
            $coupon = null;
            $couponDiscount = 0.0;
            if (filled($couponCode)) {
                [$coupon, $couponDiscount] = $this->coupons->redeemForSale(
                    $business,
                    (string) $couponCode,
                    max(0, $subtotal - $discountAmount),
                    $sale,
                    $user,
                    $soldAt,
                );
            }

            $total = round(max(0, $subtotal - $discountAmount - $couponDiscount), 2);
            $tendered = null;
            $change = null;

            // Job advances already paid come off first. An advance bigger than the
            // bill is handed back (cash) so each job ends up holding what it used.
            $advanceApplied = round(min($jobAdvanceHeld, $total), 2);
            $advanceExcess  = round($jobAdvanceHeld - $advanceApplied, 2);
            if ($advanceExcess > self::MONEY_TOLERANCE) {
                $refundAt = $soldAt ?? now();
                foreach (array_reverse($jobs) as $job) {
                    if ($advanceExcess <= self::MONEY_TOLERANCE) {
                        break;
                    }
                    $back = round(min((float) $job->advance_amount, $advanceExcess), 2);
                    $this->jobOrders->refundExcess($business, $job, $user, $back, $sale, $refundAt);
                    $advanceExcess = round($advanceExcess - $back, 2);
                }
            }

            // Gift card covers part (or all) of the total; payment_method pays the rest.
            // Clamped to the total so a card is never charged more than the sale costs.
            $giftApplied = 0.0;
            $giftCard = null;
            if (filled($giftCardCode) && $giftCardAmount !== null && $giftCardAmount > self::MONEY_TOLERANCE) {
                $giftApplied = round(min($giftCardAmount, $total - $advanceApplied), 2);
                if ($giftApplied > self::MONEY_TOLERANCE) {
                    $giftCard = $this->giftCards->redeemForSale($business, (string) $giftCardCode, $giftApplied, $sale, $user, $soldAt);
                } else {
                    $giftApplied = 0.0;
                }
            }
            $due = round(max(0, $total - $advanceApplied - $giftApplied), 2);

            // The unpaid part of a credit sale counts against the customer's credit limit.
            // Offline sales being replayed ($soldAt set) already happened, so they're not blocked.
            if ($paymentMethod === Sale::PAYMENT_CREDIT && $customerId !== null && $soldAt === null && $due > self::MONEY_TOLERANCE) {
                $this->customerCredit->assertWithinLimit($business, $customerId, $due);
            }

            if ($paymentMethod === Sale::PAYMENT_CASH) {
                $tendered = $amountTendered !== null
                    ? round((float) $amountTendered, 2)
                    : ($amountPaid !== null ? round((float) $amountPaid, 2) : $due);

                if ($tendered + self::MONEY_TOLERANCE < $due) {
                    throw ValidationException::withMessages([
                        'amount_tendered' => 'Amount received must be at least the amount due.',
                    ]);
                }

                $change = round(max(0, $tendered - $due), 2);
            }

            $paid = match ($paymentMethod) {
                Sale::PAYMENT_CASH, Sale::PAYMENT_CARD, Sale::PAYMENT_CHEQUE => $total,
                default => round($giftApplied + $advanceApplied, 2),
            };

            $sale->update([
                'subtotal' => $subtotal,
                'discount_percent' => $discountPercentValue,
                'discount_amount' => $discountAmount,
                'coupon_discount' => $couponDiscount,
                'pos_coupon_id' => $coupon?->id,
                'total' => $total,
                'amount_paid' => $paid,
                'gift_card_amount' => $giftApplied,
                'job_advance_amount' => $advanceApplied,
                'pos_gift_card_id' => $giftCard?->id,
                'amount_tendered' => $tendered,
                'change_amount' => $change,
            ]);

            foreach ($jobs as $job) {
                $this->jobOrders->markIssued($job, $sale, $user, $soldAt ?? now());
            }

            // Only the non-gift-card portion is new money into the deposit account.
            if (!$deferSettlement && $due > self::MONEY_TOLERANCE && in_array($paymentMethod, [Sale::PAYMENT_CASH, Sale::PAYMENT_CARD], true)) {
                $this->payments->settle($sale, $business, $user, $creditAccountId ? (int) $creditAccountId : null, $due, $paymentMethod);
            }

            // The cheque covers what the gift card didn't
            if ($paymentMethod === Sale::PAYMENT_CHEQUE && $due > self::MONEY_TOLERANCE) {
                $sale->cheque()->create([
                    'business_id'     => $business->id,
                    'pos_customer_id' => $customerId,
                    'user_id'         => $user->id,
                    'cheque_number'   => $cheque['cheque_number'],
                    'bank_name'       => $cheque['bank_name'],
                    'cheque_date'     => $cheque['cheque_date'],
                    'amount'          => $due,
                    'status'          => SaleCheque::STATUS_PENDING,
                ]);
            }

            return $sale->refresh()->load(['items.product', 'items.serviceItem.products', 'creditAccount', 'user']);
        });

        try {
            $sale->loadMissing('customer');
            app(\Modules\AutomationEditor\Services\AutomationRunnerService::class)
                ->dispatch('sale.created', $business, $this->salePayload($sale));
        } catch (\Throwable) {
            // Automation errors must never break the checkout
        }

        try {
            $this->notifications->notifyLargeSale($business, $sale);
        } catch (\Throwable) {
            // Notification errors must never break the checkout
        }

        return $sale;
    }

    public function void(Sale $sale, Business $business): Sale
    {
        if ((int) $sale->business_id !== (int) $business->id) {
            abort(403);
        }

        if ($sale->isVoid()) {
            throw ValidationException::withMessages([
                'sale' => 'This sale is already void.',
            ]);
        }

        \Modules\Hotel\Services\HotelPaymentService::ensureNotHotelSale($sale);

        $sale = DB::transaction(function () use ($sale) {
            $sale->load(['items.product', 'items.serviceItem.products']);

            foreach ($sale->items as $item) {
                // Product line — restore directly
                if ($item->product instanceof Product) {
                    // A repair job's part stays with the job (it was taken from stock on the job)
                    if ($item->job_order_id !== null) {
                        continue;
                    }
                    $this->stockConsumption->restoreSaleItem(
                        $item->product_stock_layer_id !== null ? (int) $item->product_stock_layer_id : null,
                        (float) $item->quantity,
                        $item->product,
                    );
                    if ($item->product->is_rental) {
                        $this->rentals->cancelForSaleItem($item->id);
                    }
                    continue;
                }

                // Service line — restore bound products
                if ($item->serviceItem !== null) {
                    foreach ($item->serviceItem->products as $boundProduct) {
                        $restoreQty = round((float) $boundProduct->pivot->qty * (float) $item->quantity, 3);
                        if ($restoreQty <= 0) {
                            continue;
                        }
                        $this->stockConsumption->restoreSaleItem(null, $restoreQty, $boundProduct);
                    }
                }
            }

            // Serial-numbered units sold on it are back in stock
            if ($sale->items->contains(fn ($i) => filled($i->serial_number))) {
                $this->serials()->releaseForSale($sale);
            }

            $this->giftCards->refundForSale($sale);
            $this->coupons->reverseForSale($sale);
            // Repair jobs on it go back to the shop, ready to hand over again (their advance stays held).
            $this->jobOrders->releaseFromSale($sale);

            // An unclaimed cheque is simply handed back
            $sale->cheque()
                ->whereIn('status', [SaleCheque::STATUS_PENDING, SaleCheque::STATUS_BOUNCED])
                ->update(['status' => SaleCheque::STATUS_CANCELLED]);

            $sale->update(['status' => Sale::STATUS_VOID]);

            return $sale->refresh();
        });

        try {
            $sale->loadMissing('customer');
            app(\Modules\AutomationEditor\Services\AutomationRunnerService::class)
                ->dispatch('sale.voided', $business, array_merge($this->salePayload($sale), ['event' => 'sale.voided']));
        } catch (\Throwable) {}

        return $sale;
    }

    public function nextSaleNumber(Business $business): string
    {
        $maxSeq = 0;
        $numbers = $business->sales()->whereNotNull('sale_number')->pluck('sale_number');

        foreach ($numbers as $saleNumber) {
            if (preg_match('/^POS-(\d+)$/', (string) $saleNumber, $matches)) {
                $maxSeq = max($maxSeq, (int) $matches[1]);
            }
        }

        return 'POS-'.str_pad((string) ($maxSeq + 1), 4, '0', STR_PAD_LEFT);
    }

    /**
     * @param  list<array{product_id: int, quantity: float|string, product_stock_layer_id?: int|null, product_selling_unit_id?: int|null, selling_unit_label?: ?string, selling_unit_factor?: float|null, warranty_type?: ?string, warranty_days?: ?int}>  $items
     * @return list<array{product: Product, quantity: float, product_stock_layer_id: ?int, product_selling_unit_id: ?int, selling_unit_label: ?string, selling_unit_factor: ?float, warranty_type: ?string, warranty_days: ?int}>
     */
    private function normalizeCartItems(Business $business, array $items, bool $honourClientPrices = false, ?\Carbon\CarbonInterface $soldAt = null): array
    {
        if ($items === []) {
            throw ValidationException::withMessages([
                'items' => 'Add at least one product to the cart.',
            ]);
        }

        /** @var array<string, array{product_id: int, quantity: float, product_stock_layer_id: ?int, product_selling_unit_id: ?int, selling_unit_label: ?string, selling_unit_factor: ?float}> $merged */
        $merged = [];
        foreach ($items as $row) {
            $productId = (int) ($row['product_id'] ?? 0);
            $quantity = (float) ($row['quantity'] ?? 0);
            $layerId = isset($row['product_stock_layer_id']) && $row['product_stock_layer_id'] !== ''
                ? (int) $row['product_stock_layer_id']
                : null;
            $suId = isset($row['product_selling_unit_id']) && (int) $row['product_selling_unit_id'] > 0
                ? (int) $row['product_selling_unit_id']
                : null;
            $sellingUnitLabel  = isset($row['selling_unit_label']) && $row['selling_unit_label'] !== '' ? trim((string) $row['selling_unit_label']) : null;
            $sellingUnitFactor = isset($row['selling_unit_factor']) && (float) $row['selling_unit_factor'] > 0 ? (float) $row['selling_unit_factor'] : null;
            if ($productId <= 0 || $quantity <= 0) {
                continue;
            }
            $warrantyType = isset($row['warranty_type']) && in_array($row['warranty_type'], ['lifetime', 'date'], true)
                ? $row['warranty_type'] : null;
            $warrantyDate = ($warrantyType === 'date' && !empty($row['warranty_date']))
                ? $row['warranty_date'] : null;
            $rentalReturnDate = !empty($row['rental_return_date']) ? $row['rental_return_date'] : null;
            $customUnitPrice  = isset($row['custom_unit_price']) && (float) $row['custom_unit_price'] > 0
                ? round((float) $row['custom_unit_price'], 2) : null;
            // Set only by PosInstallmentService (the checkout endpoint drops unknown keys):
            // the plan's price, with no discount, campaign or loyalty price applied.
            $installmentUnitPrice = isset($row['installment_unit_price']) && (float) $row['installment_unit_price'] > 0
                ? round((float) $row['installment_unit_price'], 2) : null;

            // Serial-numbered unit: one line per serial, never merged with another line
            $serialNumber = $this->serials()->normalize(isset($row['serial_number']) && is_scalar($row['serial_number']) ? (string) $row['serial_number'] : '');
            $serialNumber = $serialNumber !== '' ? $serialNumber : null;

            $key = $productId.':'.($layerId ?? 'fifo').':'.($suId ?? '0').':'.($rentalReturnDate ?? '').':'.($customUnitPrice ?? '').':'.($installmentUnitPrice ?? '');
            if ($serialNumber !== null) {
                $key = $productId.':sn:'.$serialNumber;
                if (isset($merged[$key])) {
                    throw ValidationException::withMessages([
                        'items' => "Serial number {$serialNumber} is in the cart twice.",
                    ]);
                }
            }
            if (! isset($merged[$key])) {
                $merged[$key] = [
                    'product_id' => $productId,
                    'quantity' => 0.0,
                    'product_stock_layer_id' => $layerId,
                    'product_selling_unit_id' => $suId,
                    'selling_unit_label' => $sellingUnitLabel,
                    'selling_unit_factor' => $sellingUnitFactor,
                    'warranty_type' => $warrantyType,
                    'warranty_date' => $warrantyDate,
                    'rental_return_date' => $rentalReturnDate,
                    'custom_unit_price' => $customUnitPrice,
                    'installment_unit_price' => $installmentUnitPrice,
                    'item_discount_percent' => isset($row['item_discount_percent']) && (float) $row['item_discount_percent'] > 0
                        ? (float) $row['item_discount_percent'] : null,
                    'serial_number' => $serialNumber,
                ];
            }
            $merged[$key]['quantity'] = round($merged[$key]['quantity'] + $quantity, 3);
            // carry the last-seen selling unit metadata
            $merged[$key]['product_selling_unit_id'] = $suId;
            $merged[$key]['selling_unit_label'] = $sellingUnitLabel;
            $merged[$key]['selling_unit_factor'] = $sellingUnitFactor;
            // carry warranty (first non-null value wins)
            if ($merged[$key]['warranty_type'] === null && $warrantyType !== null) {
                $merged[$key]['warranty_type'] = $warrantyType;
                $merged[$key]['warranty_date'] = $warrantyDate;
            }
        }

        if ($merged === []) {
            throw ValidationException::withMessages([
                'items' => 'Add at least one product with quantity greater than zero.',
            ]);
        }

        $normalized = [];
        foreach ($merged as $row) {
            $product = Product::query()
                ->whereKey($row['product_id'])
                ->where('business_id', $business->id)
                ->where('is_active', true)
                ->where('is_bundle', false)
                ->first();

            if ($product === null) {
                throw ValidationException::withMessages([
                    'items' => 'One or more products are invalid or unavailable for POS.',
                ]);
            }

            if ($product->is_rental && !empty($row['rental_return_date'])) {
                $maxDate = \Carbon\Carbon::instance($soldAt ?? now())->addDays((int) $product->rental_max_days)->toDateString();
                if ($row['rental_return_date'] > $maxDate) {
                    throw ValidationException::withMessages([
                        'items' => 'Return date for '.$product->name.' exceeds the maximum rental period.',
                    ]);
                }
            }

            // Dynamic-pricing products: when price and quantity are linked, 1 unit is
            // always sold at 1.00 (so Rs 100 = qty 100); otherwise the cashier-entered
            // price is used. Everything else is priced from stock (the batch price).
            $customUnitPrice = null;
            if (($row['installment_unit_price'] ?? null) !== null) {
                $customUnitPrice = $row['installment_unit_price'];
            } elseif ($product->is_dynamic_pricing) {
                $customUnitPrice = $product->dynamic_price_qty_linked
                    ? 1.0
                    : ($row['custom_unit_price'] ?? null);
            } elseif ($product->is_changeable_price && ! $product->is_rental && $row['custom_unit_price'] !== null) {
                // Changeable-price products: the cashier confirmed / edited the
                // selling price at the POS before adding the item to the cart.
                $customUnitPrice = $row['custom_unit_price'];
            } elseif ($honourClientPrices && ! $product->is_rental && $row['custom_unit_price'] !== null) {
                // Offline sale: keep the (already discounted) price the customer
                // paid on the phone, even if the catalog price changed since.
                $customUnitPrice = $row['custom_unit_price'];
            }

            $layerId = $row['product_stock_layer_id'];
            if ($layerId !== null) {
                $layer = ProductStockLayer::query()
                    ->whereKey($layerId)
                    ->where('product_id', $product->id)
                    ->where('business_id', $business->id)
                    ->first(['id', 'quantity_remaining']);

                if ($layer === null) {
                    // Layer doesn't belong to this product/business — hard error
                    throw ValidationException::withMessages([
                        'items' => 'One or more stock batches are invalid for '.$product->name.'.',
                    ]);
                }

                if ((float) $layer->quantity_remaining <= 0) {
                    // Layer is depleted — fall back to FIFO so a stale client layer ID
                    // doesn't block checkout when other batches still have stock
                    $layerId = null;
                }
            }

            $serialNumber = $row['serial_number'] ?? null;
            if ($serialNumber !== null && $product->track_serial) {
                if (abs((float) $row['quantity'] - 1.0) > 0.0005) {
                    throw ValidationException::withMessages([
                        'items' => "The line for {$product->name} with serial number {$serialNumber} must have quantity 1.",
                    ]);
                }
                // Checked again (locked) when the sale is saved; an offline sale is
                // never refused for its serial, its line is flagged instead.
                if ($soldAt === null) {
                    $this->serials()->assertSellable($product, $serialNumber);
                }
                // Take the unit from the batch the serial came in on
                if ($layerId === null) {
                    $layerId = $this->serials()->layerFor($product, $serialNumber);
                }
            }

            $normalized[] = [
                'serial_number' => $serialNumber,
                'product' => $product,
                'quantity' => round((float) $row['quantity'], 3),
                'product_stock_layer_id' => $layerId,
                'product_selling_unit_id' => $row['product_selling_unit_id'] ?? null,
                'selling_unit_label' => $row['selling_unit_label'] ?? null,
                'selling_unit_factor' => $row['selling_unit_factor'] ?? null,
                'warranty_type' => $row['warranty_type'] ?? null,
                'warranty_date' => $row['warranty_date'] ?? null,
                'rental_return_date' => $row['rental_return_date'] ?? null,
                'custom_unit_price' => $customUnitPrice,
                'item_discount_percent' => $row['item_discount_percent'] ?? null,
            ];
        }

        return $normalized;
    }

    /**
     * @param  list<array{service_item_id: int, quantity: float|string, warranty_type?: ?string, warranty_date?: ?string}>  $items
     * @return list<array{service: ServiceItem, quantity: float, warranty_type: ?string, warranty_date: ?string}>
     */
    private function normalizeServiceCartItems(Business $business, array $items): array
    {
        $merged = [];
        foreach ($items as $row) {
            $svcId   = (int) ($row['service_item_id'] ?? 0);
            $qty     = (float) ($row['quantity'] ?? 0);
            if ($svcId <= 0 || $qty <= 0) {
                continue;
            }
            if (!isset($merged[$svcId])) {
                $warrantyType = isset($row['warranty_type']) && in_array($row['warranty_type'], ['lifetime', 'date'], true)
                    ? $row['warranty_type'] : null;
                $warrantyDate = ($warrantyType === 'date' && !empty($row['warranty_date']))
                    ? $row['warranty_date'] : null;
                $merged[$svcId] = [
                    'service_item_id'      => $svcId,
                    'quantity'             => 0.0,
                    'warranty_type'        => $warrantyType,
                    'warranty_date'        => $warrantyDate,
                    'item_discount_percent' => isset($row['item_discount_percent']) && (float) $row['item_discount_percent'] > 0
                        ? (float) $row['item_discount_percent'] : null,
                    'custom_requirement_values' => $this->sanitizeCustomRequirementValues($row['custom_requirement_values'] ?? null),
                ];
            }
            $merged[$svcId]['quantity'] = round($merged[$svcId]['quantity'] + $qty, 3);
        }

        $normalized = [];
        foreach ($merged as $row) {
            $service = ServiceItem::query()
                ->whereKey($row['service_item_id'])
                ->where('business_id', $business->id)
                ->where('is_active', true)
                ->first();

            if ($service === null) {
                throw ValidationException::withMessages([
                    'items' => 'One or more services are invalid or unavailable for POS.',
                ]);
            }

            $normalized[] = [
                'service'              => $service,
                'quantity'             => $row['quantity'],
                'warranty_type'        => $row['warranty_type'],
                'warranty_date'        => $row['warranty_date'],
                'item_discount_percent' => $row['item_discount_percent'] ?? null,
                'custom_requirement_values' => $row['custom_requirement_values'],
            ];
        }

        return $normalized;
    }

    /**
     * @return list<array{key: string, label: string, type: string, value: string}>|null
     */
    private function sanitizeCustomRequirementValues(mixed $values): ?array
    {
        if (!is_array($values) || $values === []) {
            return null;
        }

        $sanitized = [];
        foreach (array_slice($values, 0, 20) as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $label = trim((string) ($entry['label'] ?? ''));
            if ($label === '') {
                continue;
            }
            $sanitized[] = [
                'key'   => mb_substr(trim((string) ($entry['key'] ?? '')), 0, 100),
                'label' => mb_substr($label, 0, 255),
                'type'  => in_array($entry['type'] ?? null, ['text', 'textarea', 'select', 'number', 'date', 'checkbox', 'radio'], true) ? $entry['type'] : 'text',
                'value' => mb_substr(trim((string) ($entry['value'] ?? '')), 0, 1000),
            ];
        }

        return $sanitized !== [] ? $sanitized : null;
    }

    private function normalizePaymentMethod(string $method): string
    {
        $method = strtolower(trim($method));
        // "installment" only comes from PosInstallmentService: the checkout endpoint's validation never lets it through
        if (! in_array($method, [Sale::PAYMENT_CASH, Sale::PAYMENT_CARD, Sale::PAYMENT_CREDIT, Sale::PAYMENT_CHEQUE, Sale::PAYMENT_INSTALLMENT], true)) {
            throw ValidationException::withMessages([
                'payment_method' => 'Choose a valid payment method.',
            ]);
        }

        return $method;
    }

    /**
     * A cheque sale needs a customer (so the cheque can be chased if it bounces),
     * a cheque number and the date written on the cheque.
     *
     * @return array{cheque_number: string, cheque_date: string, bank_name: ?string}
     */
    private function normalizeCheque(Business $business, ?int $customerId, ?array $cheque): array
    {
        if ($customerId === null) {
            throw ValidationException::withMessages([
                'pos_customer_id' => 'A customer must be assigned for cheque payment.',
            ]);
        }

        if (! Customer::query()->whereKey($customerId)->where('business_id', $business->id)->exists()) {
            throw ValidationException::withMessages([
                'pos_customer_id' => 'Choose a valid customer for this cheque.',
            ]);
        }

        $number = trim((string) ($cheque['cheque_number'] ?? ''));
        if ($number === '') {
            throw ValidationException::withMessages(['cheque_number' => 'Enter the cheque number.']);
        }

        $date = trim((string) ($cheque['cheque_date'] ?? ''));
        if ($date === '' || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || strtotime($date) === false) {
            throw ValidationException::withMessages(['cheque_date' => 'Enter the date written on the cheque.']);
        }

        $bank = trim((string) ($cheque['bank_name'] ?? ''));

        return [
            'cheque_number' => mb_substr($number, 0, 60),
            'cheque_date'   => $date,
            'bank_name'     => $bank !== '' ? mb_substr($bank, 0, 120) : null,
        ];
    }

    private function normalizeChannel(string $channel): string
    {
        $channel = strtolower(trim($channel));
        if (! in_array($channel, [Sale::CHANNEL_RETAIL, Sale::CHANNEL_ONLINE], true)) {
            return Sale::CHANNEL_RETAIL;
        }

        return $channel;
    }

    private function salePayload(Sale $sale): array
    {
        $customer = $sale->customer;
        return [
            'event' => 'sale.created',
            'sale'  => [
                'id'             => $sale->id,
                'reference'      => $sale->sale_number,
                'total'          => (float) $sale->total,
                'subtotal'       => (float) $sale->subtotal,
                'payment_method' => $sale->payment_method,
                'status'         => $sale->status,
                'created_at'     => $sale->created_at?->toIso8601String(),
                'items'          => $sale->items->map(fn ($i) => [
                    'product_id' => $i->product_id,
                    'name'       => $i->product_name,
                    'qty'        => (float) $i->quantity,
                    'unit_price' => (float) $i->unit_sell_price,
                    'total'      => (float) $i->line_total,
                ])->values()->all(),
            ],
            'customer' => $customer ? [
                'id'    => $customer->id,
                'name'  => $customer->name,
                'email' => $customer->email,
                'phone' => $customer->phone ?? null,
            ] : [],
        ];
    }
}
