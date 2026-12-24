<?php

namespace Modules\Pos\Services;

use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Business\Models\Business;
use Modules\Developers\Support\BusinessEvent;
use Modules\Pos\Models\Customer;
use Modules\Pos\Models\CustomForm;
use Modules\Pos\Models\InstallmentPayment;
use Modules\Pos\Models\InstallmentPlan;
use Modules\Pos\Models\InstallmentScheduleRow;
use Modules\Pos\Models\Sale;
use Modules\Pos\Models\SaleItem;
use Modules\Product\Models\Product;
use Modules\Product\Services\ProductInstallmentService;

/**
 * Selling "Pay as Installment" products at the POS and taking the payments.
 *
 * Selling (sell): the product goes out of stock on a normal sale with
 * payment_method "installment". The price is the product's own selling price:
 * no discount, campaign, coupon or loyalty price. Interest is a second line on
 * the bill, so the sale total is what the customer pays in the end. The down
 * payment is taken at once and goes into the deposit account.
 *
 * Paying (pay): any amount up to the balance. It covers the oldest unpaid
 * installments first; paying more than one installment simply reaches the
 * next ones (10,000 on a 5,000 a month plan pays two months). Each payment is
 * booked on the sale, so reverting the bill reverses it too and cancels the plan.
 *
 * Amounts come from ProductInstallmentService::schedule() (same maths as the
 * desktop preview). The first installment is due one period after the sale.
 */
class PosInstallmentService
{
    private const MONEY_TOLERANCE = 0.005;

    public const METHODS = [Sale::PAYMENT_CASH, Sale::PAYMENT_CARD];

    public const MAX_ANSWER_LENGTH = 2000;

    /** How many plans the desktop keeps for offline use (offlineSnapshot). */
    private const OFFLINE_ACTIVE_MAX = 800;

    private const OFFLINE_CLOSED_MAX = 100;

    public function __construct(
        private readonly SaleService $sales,
        private readonly SalePaymentSettlementService $settlement,
        private readonly ProductInstallmentService $installments,
        private readonly PosCatalogService $catalog,
        private readonly PosSettingsService $posSettings,
    ) {}

    // ── Pure helpers (unit tested) ────────────────────────────────────────────

    /**
     * Due date of every installment: one period after the sale, then one more
     * period each time. Month and year steps never spill into the next month
     * (sold on Jan 31: due Feb 28, Mar 31...).
     *
     * @return list<string> Y-m-d
     */
    public static function dueDates(CarbonInterface $soldOn, string $frequency, int $count): array
    {
        $start = CarbonImmutable::instance($soldOn)->startOfDay();
        $out = [];
        for ($i = 1; $i <= $count; $i++) {
            $out[] = (match ($frequency) {
                'daily' => $start->addDays($i),
                'weekly' => $start->addWeeks($i),
                'yearly' => $start->addYearsNoOverflow($i),
                default => $start->addMonthsNoOverflow($i),
            })->toDateString();
        }

        return $out;
    }

    /**
     * Spreads a payment over the installments, oldest unpaid first.
     *
     * @param  list<array{no: int, amount: float, paid: float}>  $rows
     * @return list<array{no: int, amount: float, cleared: bool}> what each installment got
     */
    public static function allocate(array $rows, float $amount): array
    {
        $left = round($amount, 2);
        $out = [];
        foreach ($rows as $row) {
            if ($left <= self::MONEY_TOLERANCE) {
                break;
            }
            $open = round((float) $row['amount'] - (float) $row['paid'], 2);
            if ($open <= self::MONEY_TOLERANCE) {
                continue;
            }
            $share = round(min($open, $left), 2);
            $left = round($left - $share, 2);
            $out[] = ['no' => (int) $row['no'], 'amount' => $share, 'cleared' => $share + self::MONEY_TOLERANCE >= $open];
        }

        return $out;
    }

    // ── Selling ───────────────────────────────────────────────────────────────

    /**
     * @param  array{product_id: int, installments: int, pos_customer_id: int, payment_method?: ?string,
     *     amount_tendered?: ?float, expected_price?: ?float, customer_details?: ?array, notes?: ?string,
     *     branch_id?: ?int, pos_counter_id?: ?int, client_uuid?: ?string, offline_ref?: ?string}  $data
     * @param  ?CarbonInterface  $soldAt  when a till that was offline really sold it (null = now)
     *
     * @throws ValidationException
     */
    public function sell(Business $business, User $user, array $data, ?CarbonInterface $soldAt = null): InstallmentPlan
    {
        $clientUuid = $data['client_uuid'] ?? null;
        if ($clientUuid !== null && ($done = $this->byClientUuid($business, $clientUuid)) !== null) {
            return $done; // a retry of a sale that already went through
        }

        $product = Product::query()
            ->whereKey((int) $data['product_id'])
            ->where('business_id', $business->id)
            ->where('is_active', true)
            ->first();
        if ($product === null || ! $product->is_installment || ! is_array($product->installment_settings)) {
            throw ValidationException::withMessages(['product_id' => 'This product is not sold on installments.']);
        }
        $settings = $product->installment_settings;

        $count = (int) $data['installments'];
        $offered = collect($settings['plans'] ?? [])->map(fn ($p) => (int) (is_array($p) ? ($p['installments'] ?? 0) : $p));
        if (! $offered->contains($count)) {
            throw ValidationException::withMessages(['installments' => 'Pick one of the plans set on this product.']);
        }

        $customer = Customer::query()->whereKey((int) $data['pos_customer_id'])->where('business_id', $business->id)->first();
        if ($customer === null) {
            throw ValidationException::withMessages(['pos_customer_id' => 'Pick the customer who buys on installments.']);
        }

        $branchId = isset($data['branch_id']) ? (int) $data['branch_id'] : null;
        $price = $this->priceOf($business, $product, $branchId);
        // Sold while the till was offline: the customer already signed the agreement
        // and paid the down payment at that price, so it stands even if it changed since.
        if ($soldAt !== null && isset($data['expected_price']) && (float) $data['expected_price'] > self::MONEY_TOLERANCE) {
            $price = round((float) $data['expected_price'], 2);
        }
        if ($price <= self::MONEY_TOLERANCE) {
            throw ValidationException::withMessages(['product_id' => 'Set a selling price for '.$product->name.' first.']);
        }
        if (isset($data['expected_price']) && abs((float) $data['expected_price'] - $price) > self::MONEY_TOLERANCE) {
            throw ValidationException::withMessages([
                'expected_price' => 'The price of '.$product->name.' is now '.number_format($price, 2).'. Open the plan again to see the new amounts.',
            ]);
        }

        $details = $this->customerDetails($business, $settings, $data['customer_details'] ?? null);
        $plan = $this->installments->schedule($price, $settings, $count);
        $down = (float) $plan['down_payment'];

        $method = in_array($data['payment_method'] ?? null, self::METHODS, true) ? $data['payment_method'] : Sale::PAYMENT_CASH;
        $tendered = null;
        $change = null;
        if ($down > self::MONEY_TOLERANCE && $method === Sale::PAYMENT_CASH) {
            $tendered = isset($data['amount_tendered']) ? round((float) $data['amount_tendered'], 2) : $down;
            if ($tendered + self::MONEY_TOLERANCE < $down) {
                throw ValidationException::withMessages(['amount_tendered' => 'Amount received must be at least the down payment ('.number_format($down, 2).').']);
            }
            $change = round($tendered - $down, 2);
        }

        $posCounterId = isset($data['pos_counter_id']) ? (int) $data['pos_counter_id'] : null;
        $notes = filled($data['notes'] ?? null) ? trim((string) $data['notes']) : null;
        $offlineRef = filled($data['offline_ref'] ?? null) ? mb_substr(trim((string) $data['offline_ref']), 0, 40) : null;

        $result = DB::transaction(function () use ($business, $user, $product, $settings, $count, $customer, $branchId, $price, $plan, $down, $method, $tendered, $change, $details, $posCounterId, $notes, $clientUuid, $soldAt, $offlineRef) {
            $sale = $this->sales->checkout(
                $business,
                $user,
                [[
                    'item_type' => 'product',
                    'product_id' => $product->id,
                    'quantity' => 1,
                    'installment_unit_price' => $price,
                ]],
                Sale::PAYMENT_INSTALLMENT,
                null,
                null,
                $notes,
                Sale::CHANNEL_ONLINE,
                customerId: $customer->id,
                branchId: $branchId,
                posCounterId: $posCounterId,
                soldAt: $soldAt,
                clientUuid: $clientUuid,
                offlineRef: $offlineRef,
            );

            $number = $this->nextNumber($business, 'plan');
            $freq = (string) ($settings['frequency'] ?? 'monthly');
            $interest = (float) $plan['total_interest'];

            // Interest is its own line, so the bill shows the price and the charge for time apart
            if ($interest > self::MONEY_TOLERANCE) {
                SaleItem::query()->create([
                    'pos_sale_id' => $sale->id,
                    'product_id' => null,
                    'service_item_id' => null,
                    'product_name' => mb_substr('Installment interest - '.$this->planLabel($count, $freq), 0, 255),
                    'sku' => $number,
                    'quantity' => 1,
                    'unit_cost' => 0,
                    'discount_amount' => 0,
                    'unit_sell_price' => $interest,
                    'line_total' => $interest,
                    'sort_order' => 1000,
                ]);
            }

            $sale->update([
                'subtotal' => round((float) $sale->subtotal + $interest, 2),
                'total' => (float) $plan['total_payable'],
                'amount_paid' => $down,
                'amount_tendered' => $tendered,
                'change_amount' => $change,
            ]);

            $dates = self::dueDates($sale->sold_at, $freq, $count);
            $record = InstallmentPlan::query()->create([
                'business_id' => $business->id,
                'branch_id' => $branchId,
                'pos_sale_id' => $sale->id,
                'pos_customer_id' => $customer->id,
                'product_id' => $product->id,
                'user_id' => $user->id,
                'plan_number' => $number,
                'client_uuid' => $clientUuid,
                'offline_ref' => $offlineRef,
                'product_name' => $product->name,
                'product_sku' => $product->sku,
                'frequency' => $freq,
                'installments' => $count,
                'price' => $price,
                'down_payment' => $down,
                'financed' => (float) $plan['financed'],
                'interest_total' => $interest,
                'total_payable' => (float) $plan['total_payable'],
                'per_installment' => (float) $plan['per_installment'],
                'amount_paid' => $down,
                'first_due_date' => $dates[0],
                'status' => InstallmentPlan::STATUS_ACTIVE,
                'settings' => $settings,
                'customer_details' => $details,
                'notes' => $notes,
            ]);

            foreach ($plan['rows'] as $i => $row) {
                $record->schedule()->create([
                    'no' => $row['no'],
                    'due_date' => $dates[$i],
                    'principal' => $row['principal'],
                    'interest' => $row['interest'],
                    'amount' => $row['amount'],
                    'paid_amount' => 0,
                ]);
            }

            if ($down > self::MONEY_TOLERANCE) {
                $this->bookMoney($business, $user, $sale, $down, $method, 'pos_installment_down_payment', $soldAt !== null ? $sale->sold_at : null);
                InstallmentPayment::query()->create([
                    'business_id' => $business->id,
                    'pos_installment_plan_id' => $record->id,
                    'user_id' => $user->id,
                    'receipt_number' => $this->nextNumber($business, 'receipt'),
                    'kind' => InstallmentPayment::KIND_DOWN_PAYMENT,
                    'amount' => $down,
                    'payment_method' => $method,
                    'amount_tendered' => $tendered,
                    'change_amount' => $change,
                    'balance_after' => round((float) $plan['total_payable'] - $down, 2),
                    'allocations' => [],
                    'paid_at' => $sale->sold_at,
                ]);
            }

            return $this->find($business, $record->id);
        });

        BusinessEvent::fire('installment.sold', $business, ['installment_plan' => $this->eventPlan($result)]);

        return $result;
    }

    /** Plan summary sent with installment webhooks. */
    private function eventPlan(InstallmentPlan $plan): array
    {
        return [
            'id'              => $plan->id,
            'plan_number'     => $plan->plan_number,
            'product_id'      => $plan->product_id,
            'product_name'    => $plan->product_name,
            'customer_id'     => $plan->pos_customer_id,
            'sale_id'         => $plan->pos_sale_id,
            'installments'    => (int) $plan->installments,
            'frequency'       => $plan->frequency,
            'price'           => (float) $plan->price,
            'down_payment'    => (float) $plan->down_payment,
            'total_payable'   => (float) $plan->total_payable,
            'per_installment' => (float) $plan->per_installment,
            'amount_paid'     => (float) $plan->amount_paid,
            'status'          => $plan->status,
        ];
    }

    // ── Paying ────────────────────────────────────────────────────────────────

    /**
     * @return array{plan: InstallmentPlan, payment: InstallmentPayment}
     *
     * @throws ValidationException
     */
    public function pay(Business $business, InstallmentPlan $plan, User $user, float $amount, string $method = Sale::PAYMENT_CASH, ?float $tendered = null, ?string $note = null, ?string $clientUuid = null, ?CarbonInterface $paidAt = null): array
    {
        if ((int) $plan->business_id !== (int) $business->id) {
            abort(404);
        }
        if ($clientUuid !== null) {
            $done = InstallmentPayment::query()->where('business_id', $business->id)->where('client_uuid', $clientUuid)->first();
            if ($done !== null) {
                return ['plan' => $this->find($business, (int) $done->pos_installment_plan_id), 'payment' => $done];
            }
        }

        $amount = round($amount, 2);
        if ($amount <= self::MONEY_TOLERANCE) {
            throw ValidationException::withMessages(['amount' => 'Enter an amount greater than zero.']);
        }
        $method = in_array($method, self::METHODS, true) ? $method : Sale::PAYMENT_CASH;

        $result = DB::transaction(function () use ($business, $plan, $user, $amount, $method, $tendered, $note, $clientUuid, $paidAt) {
            /** @var InstallmentPlan $plan */
            $plan = InstallmentPlan::query()->whereKey($plan->id)->lockForUpdate()->firstOrFail();
            if ($plan->status === InstallmentPlan::STATUS_CANCELLED) {
                throw ValidationException::withMessages(['amount' => 'This plan was cancelled (its bill was reverted).']);
            }
            $balance = $plan->balance();
            if ($balance <= self::MONEY_TOLERANCE) {
                throw ValidationException::withMessages(['amount' => 'This plan is fully paid.']);
            }
            if ($amount > $balance + self::MONEY_TOLERANCE) {
                throw ValidationException::withMessages(['amount' => 'The customer owes only '.number_format($balance, 2).' on this plan.']);
            }

            $change = null;
            if ($method === Sale::PAYMENT_CASH) {
                $tendered = $tendered !== null ? round($tendered, 2) : $amount;
                if ($tendered + self::MONEY_TOLERANCE < $amount) {
                    throw ValidationException::withMessages(['amount_tendered' => 'Amount received must be at least the payment.']);
                }
                $change = round($tendered - $amount, 2);
            } else {
                $tendered = null;
            }

            $rows = InstallmentScheduleRow::query()->where('pos_installment_plan_id', $plan->id)->orderBy('no')->lockForUpdate()->get();
            $split = self::allocate(
                $rows->map(fn ($r) => ['no' => $r->no, 'amount' => (float) $r->amount, 'paid' => (float) $r->paid_amount])->all(),
                $amount,
            );
            // Taken while the till was offline: dated when the customer paid
            $now = $paidAt ?? now();
            $allocations = [];
            foreach ($split as $part) {
                /** @var InstallmentScheduleRow $row */
                $row = $rows->firstWhere('no', $part['no']);
                $row->paid_amount = round((float) $row->paid_amount + $part['amount'], 2);
                if ($part['cleared']) {
                    $row->paid_at = $now;
                }
                $row->save();
                $allocations[] = [
                    'no' => $row->no,
                    'due_date' => $row->due_date->toDateString(),
                    'amount' => $part['amount'],
                    'cleared' => $part['cleared'],
                ];
            }

            $paid = round((float) $plan->amount_paid + $amount, 2);
            $finished = $paid + self::MONEY_TOLERANCE >= (float) $plan->total_payable;
            $plan->forceFill([
                'amount_paid' => $paid,
                'status' => $finished ? InstallmentPlan::STATUS_COMPLETED : $plan->status,
                'completed_at' => $finished ? $now : $plan->completed_at,
            ])->save();

            $sale = Sale::query()->whereKey($plan->pos_sale_id)->lockForUpdate()->firstOrFail();
            $sale->update(['amount_paid' => round(min((float) $sale->total, (float) $sale->amount_paid + $amount), 2)]);
            $this->bookMoney($business, $user, $sale, $amount, $method, 'pos_installment_payment', $now);

            $payment = InstallmentPayment::query()->create([
                'business_id' => $business->id,
                'pos_installment_plan_id' => $plan->id,
                'user_id' => $user->id,
                'receipt_number' => $this->nextNumber($business, 'receipt'),
                'client_uuid' => $clientUuid,
                'kind' => InstallmentPayment::KIND_INSTALLMENT,
                'amount' => $amount,
                'payment_method' => $method,
                'amount_tendered' => $tendered,
                'change_amount' => $change,
                'balance_after' => round(max(0.0, (float) $plan->total_payable - $paid), 2),
                'allocations' => $allocations,
                'notes' => filled($note) ? mb_substr(trim((string) $note), 0, 500) : null,
                'paid_at' => $now,
            ]);

            return ['plan' => $this->find($business, $plan->id), 'payment' => $payment];
        });

        BusinessEvent::fire('installment.paid', $business, [
            'installment_plan' => $this->eventPlan($result['plan']),
            'payment' => [
                'id'             => $result['payment']->id,
                'receipt_number' => $result['payment']->receipt_number,
                'amount'         => (float) $result['payment']->amount,
                'payment_method' => $result['payment']->payment_method,
                'balance_after'  => (float) $result['payment']->balance_after,
                'paid_at'        => $result['payment']->paid_at?->toIso8601String(),
            ],
        ]);

        return $result;
    }

    // ── Reading ───────────────────────────────────────────────────────────────

    public function find(Business $business, int $id): InstallmentPlan
    {
        return InstallmentPlan::query()
            ->where('business_id', $business->id)
            ->with(['schedule', 'payments.user:id,name', 'customer', 'sale:id,sale_number,sold_at,status,total,amount_paid', 'user:id,name', 'product'])
            ->findOrFail($id);
    }

    /**
     * @param  array{q?: ?string, status?: ?string, customer_id?: ?int, per_page?: ?int}  $filters
     */
    public function list(Business $business, array $filters = []): LengthAwarePaginator
    {
        $plans = (new InstallmentPlan)->getTable();
        $rows = (new InstallmentScheduleRow)->getTable();
        $query = InstallmentPlan::query()
            ->where('business_id', $business->id)
            ->with(['schedule', 'customer:id,name,phone', 'sale:id,sale_number,sold_at,status'])
            ->orderByRaw("CASE status WHEN 'active' THEN 0 WHEN 'completed' THEN 1 ELSE 2 END")
            // Active plans with an overdue installment come first
            ->orderByRaw(
                "CASE WHEN status = 'active' AND EXISTS (SELECT 1 FROM {$rows} r WHERE r.pos_installment_plan_id = {$plans}.id AND r.due_date < ? AND r.paid_amount < r.amount) THEN 0 ELSE 1 END",
                [now()->toDateString()]
            )
            ->orderByDesc('id');

        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $query->where(function ($w) use ($q) {
                $like = '%'.$q.'%';
                $w->where('plan_number', 'like', $like)
                    ->orWhere('offline_ref', 'like', $like)
                    ->orWhere('product_name', 'like', $like)
                    ->orWhereHas('sale', fn ($s) => $s->where('sale_number', 'like', $like))
                    ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', $like)->orWhere('phone', 'like', $like));
            });
        }
        if (! empty($filters['customer_id'])) {
            $query->where('pos_customer_id', (int) $filters['customer_id']);
        }
        $this->applyStatus($query, (string) ($filters['status'] ?? 'all'));
        $this->applyPlanDates($query, $filters);

        return $query->paginate(max(1, min(100, (int) ($filters['per_page'] ?? 30))));
    }

    /**
     * The desktop's offline copy: every active plan plus the most recent
     * finished ones, with schedule and payments, so the POS can search, show
     * and take payments on them with no internet. Each till fetches it at
     * most every 30 minutes (and right after its own uploads).
     *
     * @return list<array<string, mixed>>
     */
    public function offlineSnapshot(Business $business): array
    {
        $with = ['schedule', 'payments.user:id,name', 'customer', 'sale:id,sale_number,sold_at,status,total,amount_paid', 'user:id,name', 'product'];
        $active = InstallmentPlan::query()
            ->where('business_id', $business->id)
            ->where('status', InstallmentPlan::STATUS_ACTIVE)
            ->with($with)
            ->orderByDesc('id')
            ->limit(self::OFFLINE_ACTIVE_MAX)
            ->get();
        $closed = InstallmentPlan::query()
            ->where('business_id', $business->id)
            ->where('status', '!=', InstallmentPlan::STATUS_ACTIVE)
            ->with($with)
            ->orderByDesc('id')
            ->limit(self::OFFLINE_CLOSED_MAX)
            ->get();

        // The customers' answers (NIC numbers, guarantors, NIC copies) are left out:
        // this copy is kept on the till's disk, and selling or taking a payment
        // offline does not need them. A plan opened online still shows them.
        return $active->concat($closed)
            ->map(fn (InstallmentPlan $p) => Arr::except($this->present($p), ['customer_details']))
            ->values()->all();
    }

    /**
     * @param  array{date_from?: ?string, date_to?: ?string}  $filters  chip counts follow the date bar
     * @return array<string, int>
     */
    public function counts(Business $business, array $filters = []): array
    {
        $base = function () use ($business, $filters) {
            $q = InstallmentPlan::query()->where('business_id', $business->id);
            $this->applyPlanDates($q, $filters);

            return $q;
        };
        $out = [];
        foreach (['due', 'overdue', 'active', 'completed', 'cancelled'] as $status) {
            $q = $base();
            $this->applyStatus($q, $status);
            $out[$status] = $q->count();
        }
        $out['all'] = $base()->count();

        return $out;
    }

    /**
     * @param  array{date_from?: ?string, date_to?: ?string}  $filters  KPI cards follow the date bar
     * @return array{outstanding: float, overdue: float, collected: float, active: int}
     */
    public function summary(Business $business, array $filters = []): array
    {
        $active = InstallmentPlan::query()->where('business_id', $business->id)->where('status', InstallmentPlan::STATUS_ACTIVE);
        $this->applyPlanDates($active, $filters);
        $today = now()->toDateString();

        return [
            'outstanding' => round((float) (clone $active)->sum(DB::raw('total_payable - amount_paid')), 2),
            'overdue' => round((float) InstallmentScheduleRow::query()
                ->whereIn('pos_installment_plan_id', (clone $active)->select('id'))
                ->where('due_date', '<', $today)
                ->sum(DB::raw('amount - paid_amount')), 2),
            'collected' => round((float) InstallmentPayment::query()->where('business_id', $business->id)
                ->whereHas('plan', function ($p) use ($filters) {
                    $p->where('status', '!=', InstallmentPlan::STATUS_CANCELLED);
                    $this->applyPlanDates($p, $filters);
                })
                ->sum('amount'), 2),
            'active' => (clone $active)->count(),
        ];
    }

    /** @return array<string, mixed> */
    public function present(InstallmentPlan $plan, bool $full = true): array
    {
        $today = now()->startOfDay();
        $rows = $plan->relationLoaded('schedule') ? $plan->schedule : $plan->schedule()->get();
        $open = $rows->filter(fn ($r) => $r->left() > self::MONEY_TOLERANCE);
        $overdue = $plan->isActive() ? $open->filter(fn ($r) => $r->due_date->lt($today)) : collect();
        $next = $plan->isActive() ? $open->first() : null;
        $customer = $plan->customer;

        $data = [
            'id' => $plan->id,
            'plan_number' => $plan->plan_number,
            'offline_ref' => $plan->offline_ref,
            'status' => $plan->status,
            'is_overdue' => $overdue->isNotEmpty(),
            'sale' => $plan->sale ? [
                'id' => $plan->sale->id,
                'sale_number' => $plan->sale->sale_number,
                'sold_at' => $plan->sale->sold_at?->toIso8601String(),
                'status' => $plan->sale->status,
            ] : null,
            'customer' => $customer ? [
                'id' => $customer->id,
                'name' => $customer->name,
                'phone' => $customer->phone,
                'email' => $customer->email ?? null,
                'address' => $customer->address ?? null,
            ] : null,
            'product' => [
                'id' => $plan->product_id,
                'name' => $plan->product_name,
                'sku' => $plan->product_sku,
                'image_url' => $full && $plan->product ? $plan->product->imageUrl() : null,
            ],
            'frequency' => $plan->frequency,
            'installments' => $plan->installments,
            'price' => (float) $plan->price,
            'down_payment' => (float) $plan->down_payment,
            'financed' => (float) $plan->financed,
            'interest_total' => (float) $plan->interest_total,
            'total_payable' => (float) $plan->total_payable,
            'per_installment' => (float) $plan->per_installment,
            'amount_paid' => (float) $plan->amount_paid,
            'balance' => $plan->balance(),
            'paid_count' => $rows->filter(fn ($r) => $r->left() <= self::MONEY_TOLERANCE)->count(),
            'overdue_count' => $overdue->count(),
            'overdue_amount' => round($overdue->sum(fn ($r) => $r->left()), 2),
            'next_due' => $next ? [
                'no' => $next->no,
                'due_date' => $next->due_date->toDateString(),
                'amount' => (float) $next->amount,
                'left' => $next->left(),
            ] : null,
            'first_due_date' => $plan->first_due_date?->toDateString(),
            'last_due_date' => $rows->last()?->due_date?->toDateString(),
            'created_at' => $plan->created_at?->toIso8601String(),
            'completed_at' => $plan->completed_at?->toIso8601String(),
            'cancelled_at' => $plan->cancelled_at?->toIso8601String(),
        ];

        if (! $full) {
            return $data;
        }

        return $data + [
            'settings' => $plan->settings,
            'customer_details' => $plan->customer_details,
            'notes' => $plan->notes,
            'sold_by' => $plan->user?->name,
            'schedule' => $rows->map(fn (InstallmentScheduleRow $r) => [
                'no' => $r->no,
                'due_date' => $r->due_date->toDateString(),
                'principal' => (float) $r->principal,
                'interest' => (float) $r->interest,
                'amount' => (float) $r->amount,
                'paid_amount' => (float) $r->paid_amount,
                'left' => $r->left(),
                'paid_at' => $r->paid_at?->toIso8601String(),
                'status' => $this->rowStatus($r, $plan, $today),
            ])->values()->all(),
            'payments' => $plan->payments->map(fn (InstallmentPayment $p) => $this->presentPayment($p))->values()->all(),
        ];
    }

    /** @return array<string, mixed> */
    public function presentPayment(InstallmentPayment $p): array
    {
        return [
            'id' => $p->id,
            'receipt_number' => $p->receipt_number,
            'kind' => $p->kind,
            'amount' => (float) $p->amount,
            'payment_method' => $p->payment_method,
            'amount_tendered' => $p->amount_tendered !== null ? (float) $p->amount_tendered : null,
            'change_amount' => $p->change_amount !== null ? (float) $p->change_amount : null,
            'balance_after' => (float) $p->balance_after,
            'allocations' => $p->allocations ?? [],
            'notes' => $p->notes,
            'paid_at' => $p->paid_at?->toIso8601String(),
            'received_by' => $p->user?->name,
        ];
    }

    // ── Internals ─────────────────────────────────────────────────────────────

    /** The product's own selling price (first batch), before any discount. Same as the POS card shows. */
    private function priceOf(Business $business, Product $product, ?int $branchId): float
    {
        $separate = (bool) ($this->posSettings->forBusiness($business)['branch_stock_separate'] ?? false);
        $layers = $this->catalog->sellableLayersForProduct($product, $branchId, $separate);
        $price = $layers[0]['unit_sell_price'] ?? ($this->catalog->posMetaForProduct($product, $branchId, $separate)['unit_sell_price'] ?? null);

        return round((float) ($price ?? 0), 2);
    }

    private function bookMoney(Business $business, User $user, Sale $sale, float $amount, string $method, string $source, ?CarbonInterface $at = null): void
    {
        $accountId = $this->posSettings->forBusiness($business)['default_deposit_account_id'] ?? null;
        $this->settlement->settle($sale, $business, $user, $accountId !== null ? (int) $accountId : null, $amount, $method, $at, $source);
    }

    private function byClientUuid(Business $business, string $uuid): ?InstallmentPlan
    {
        $id = InstallmentPlan::query()->where('business_id', $business->id)->where('client_uuid', $uuid)->value('id');

        return $id !== null ? $this->find($business, (int) $id) : null;
    }

    /**
     * Sales → Installments date bar: plans whose sale was made in the range
     * (the sale date, so plans sold offline and uploaded later still land on their day).
     *
     * @param  array{date_from?: ?string, date_to?: ?string}  $filters
     */
    public function applyPlanDates($query, array $filters): void
    {
        $from = $filters['date_from'] ?? null;
        $to = $filters['date_to'] ?? null;
        if (empty($from) && empty($to)) {
            return;
        }
        $query->whereHas('sale', function ($s) use ($from, $to) {
            if (! empty($from)) {
                $s->whereDate('sold_at', '>=', $from);
            }
            if (! empty($to)) {
                $s->whereDate('sold_at', '<=', $to);
            }
        });
    }

    public function applyStatus($query, string $status): void
    {
        $today = now()->toDateString();
        $overdue = fn ($q) => $q->where('due_date', '<', $today)->whereColumn('paid_amount', '<', 'amount');
        match ($status) {
            'active' => $query->where('status', InstallmentPlan::STATUS_ACTIVE),
            'completed' => $query->where('status', InstallmentPlan::STATUS_COMPLETED),
            'cancelled' => $query->where('status', InstallmentPlan::STATUS_CANCELLED),
            'overdue' => $query->where('status', InstallmentPlan::STATUS_ACTIVE)->whereHas('schedule', $overdue),
            // Something to collect now: overdue, or due within the next 7 days
            'due' => $query->where('status', InstallmentPlan::STATUS_ACTIVE)->whereHas('schedule', fn ($q) => $q
                ->where('due_date', '<=', now()->addDays(7)->toDateString())
                ->whereColumn('paid_amount', '<', 'amount')),
            default => null,
        };
    }

    private function rowStatus(InstallmentScheduleRow $r, InstallmentPlan $plan, CarbonInterface $today): string
    {
        if ($r->left() <= self::MONEY_TOLERANCE) {
            return 'paid';
        }
        if (! $plan->isActive()) {
            return $plan->status;
        }
        if ($r->due_date->lt($today)) {
            return 'overdue';
        }

        return (float) $r->paid_amount > self::MONEY_TOLERANCE ? 'partial' : 'due';
    }

    private function planLabel(int $count, string $frequency): string
    {
        $unit = ['daily' => 'day', 'weekly' => 'week', 'monthly' => 'month', 'yearly' => 'year'][$frequency] ?? 'month';

        return $count.' '.$unit.($count === 1 ? '' : 's');
    }

    /** INS-0001 for plans, IP-000001 for payment receipts (per business). */
    private function nextNumber(Business $business, string $kind): string
    {
        [$model, $column, $prefix, $pad] = $kind === 'plan'
            ? [InstallmentPlan::class, 'plan_number', 'INS-', 4]
            : [InstallmentPayment::class, 'receipt_number', 'IP-', 6];

        $last = $model::query()->where('business_id', $business->id)
            ->where($column, 'like', $prefix.'%')
            ->orderByDesc('id')
            ->lockForUpdate()
            ->value($column);
        $seq = $last !== null && preg_match('/(\d+)$/', (string) $last, $m) ? (int) $m[1] : 0;

        return $prefix.str_pad((string) ($seq + 1), $pad, '0', STR_PAD_LEFT);
    }

    /**
     * The customer's answers, checked against what the product asks (its own
     * fields, or a saved form). Stored with the labels so later renames of the
     * form do not change what was signed for.
     *
     * Posted shape: {sections: [{id, entries: [{<field key>: value}, ...]}]}.
     * A value is text, or for files a list of uploaded file URLs.
     *
     * @param  array<string, mixed>  $settings  product installment settings
     * @return array<string, mixed>|null
     *
     * @throws ValidationException
     */
    private function customerDetails(Business $business, array $settings, mixed $posted): ?array
    {
        $cfg = (array) ($settings['customer_details'] ?? []);
        if (empty($cfg['enabled'])) {
            return null;
        }

        $formName = null;
        if (($cfg['source'] ?? 'form') === 'form') {
            $form = CustomForm::query()->where('business_id', $business->id)->whereKey((int) ($cfg['form_id'] ?? 0))->first();
            if ($form === null) {
                throw ValidationException::withMessages(['customer_details' => 'The form set on this product was deleted. Pick another form in the product\'s Installment tab.']);
            }
            $layout = (array) ($form->sections ?? []);
            $formName = $form->name;
        } else {
            $layout = [[
                'id' => 'details', 'title' => 'Customer details', 'repeat' => false, 'min' => 1, 'max' => 1,
                'fields' => collect((array) ($cfg['fields'] ?? []))->map(fn ($f) => [
                    'key' => $f['key'] ?? null, 'type' => $f['type'] ?? 'text', 'label' => $f['label'] ?? '', 'required' => ! empty($f['required']),
                ])->all(),
            ]];
        }

        $postedSections = collect((array) (is_array($posted) ? ($posted['sections'] ?? []) : []))
            ->filter(fn ($s) => is_array($s))->keyBy(fn ($s) => (string) ($s['id'] ?? ''));

        $out = [];
        $missing = [];
        foreach ($layout as $section) {
            $repeat = ! empty($section['repeat']);
            $min = $repeat ? max(0, (int) ($section['min'] ?? 1)) : 1;
            $max = $repeat ? max($min, (int) ($section['max'] ?? 1)) : 1;
            $entries = array_slice(array_values(array_filter((array) ($postedSections->get((string) ($section['id'] ?? ''))['entries'] ?? []), 'is_array')), 0, $max);
            // A repeating section with nothing filled in counts as no entry
            $entries = array_values(array_filter($entries, fn ($e) => collect($e)->contains(fn ($v) => $this->filled($v))));
            if (! $repeat && $entries === []) {
                $entries = [[]];
            }
            if (count($entries) < $min) {
                $missing[] = ($section['title'] ?? 'Details').' ('.$min.' needed)';
            }

            $outEntries = [];
            foreach ($entries as $n => $entry) {
                $answers = [];
                foreach ((array) ($section['fields'] ?? []) as $f) {
                    $type = (string) ($f['type'] ?? 'text');
                    if ($type === 'heading' || empty($f['key'])) {
                        continue;
                    }
                    $value = $this->cleanAnswer($entry[$f['key']] ?? null, $type);
                    if (! empty($f['required']) && ! in_array($type, ['yesno', 'checkbox'], true) && ! $this->filled($value)) {
                        $missing[] = ($repeat ? ($section['title'] ?? '').' '.($n + 1).' - ' : '').($f['label'] ?? $f['key']);
                    }
                    $answers[] = ['key' => (string) $f['key'], 'label' => (string) ($f['label'] ?? $f['key']), 'type' => $type, 'value' => $value];
                }
                $outEntries[] = $answers;
            }

            $out[] = ['id' => (string) ($section['id'] ?? ''), 'title' => (string) ($section['title'] ?? 'Details'), 'repeat' => $repeat, 'entries' => $outEntries];
        }

        if ($missing !== []) {
            throw ValidationException::withMessages(['customer_details' => 'Fill in: '.implode(', ', array_slice($missing, 0, 8)).(count($missing) > 8 ? ' and more' : '').'.']);
        }

        return [
            'source' => ($cfg['source'] ?? 'form') === 'fields' ? 'fields' : 'form',
            'form_id' => ($cfg['source'] ?? 'form') === 'form' ? (int) $cfg['form_id'] : null,
            'form_name' => $formName,
            'sections' => $out,
        ];
    }

    /** Text, or a list of file URLs / choices. */
    private function cleanAnswer(mixed $value, string $type): string|array|null
    {
        if (is_array($value)) {
            $list = collect($value)->flatten()->map(fn ($v) => Str::limit(trim((string) $v), self::MAX_ANSWER_LENGTH, ''))->filter(fn ($v) => $v !== '')->take(10)->values()->all();

            return $list ?: null;
        }
        if ($value === null || is_bool($value)) {
            return $type === 'yesno' || $type === 'checkbox' ? ($value ? 'Yes' : ($value === false ? 'No' : null)) : null;
        }
        $text = Str::limit(trim((string) $value), self::MAX_ANSWER_LENGTH, '');

        return $text !== '' ? $text : null;
    }

    private function filled(mixed $v): bool
    {
        return is_array($v) ? $v !== [] && collect($v)->contains(fn ($x) => $this->filled($x)) : trim((string) ($v ?? '')) !== '';
    }
}
