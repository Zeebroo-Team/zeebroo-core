<?php

namespace Modules\Hotel\Services;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Modules\Account\Models\Account;
use Modules\Account\Services\AccountService;
use Modules\Business\Models\Business;
use Modules\Hotel\Models\HotelBooking;
use Modules\Hotel\Models\HotelInvoice;
use Modules\Hotel\Models\HotelPayment;
use Modules\Hotel\Models\HotelTourPayment;
use Modules\Hotel\Models\HotelWebsitePayout;
use Modules\Hotel\Models\HotelWebsitePayoutLine;
use Modules\Pos\Models\Sale;
use Modules\Pos\Models\SaleItem;
use Modules\Pos\Services\CustomerCreditService;
use Modules\Pos\Services\PosSettingsService;
use Modules\Pos\Services\SaleRevertService;
use Modules\Pos\Services\SaleService;

/**
 * Hotel money and the POS. A payment goes to the cash drawer and the deposit account on the
 * day it is taken. The sale made at check-out is covered by those payments (like the advance
 * of a repair job), so it adds the income once and never the money again.
 *
 * Call the changes inside a transaction that holds the lock on the business.
 */
class HotelPaymentService
{
    public function __construct(
        private readonly AccountService $accounts,
        private readonly PosSettingsService $settings,
        private readonly CustomerCreditService $credit,
        private readonly HotelCompanyService $companies,
        private readonly HotelCurrencyService $currencies,
    ) {}

    /**
     * Take a payment, or give money back when the amount is below zero.
     *
     * @param array{currency: string, foreign_amount: float, rate: float}|null $foreign when it is in USD or EUR
     */
    public function record(Business $business, HotelBooking $booking, User $user, float $amount, string $method, ?string $note = null, ?array $foreign = null): void
    {
        $amount = round($amount, 2);
        if ($foreign && $amount < 0) {
            $foreign['foreign_amount'] = -$foreign['foreign_amount'];
        }
        $payment = $booking->payments()->create([
            'amount' => $amount, 'method' => $method, 'note' => $note, 'user_name' => $this->nameOf($user), 'paid_at' => now(),
        ] + ($foreign ?? []));
        $booking->billEvents()->create([
            'text'      => ($amount < 0 ? 'Given back: ' : 'Paid: ').number_format(abs($amount), 2).' ('.HotelBooking::PAY_METHODS[$method].($foreign ? ', '.$payment->foreignText() : '').')'
                .(($change = $payment->changeText()) !== '' ? ": $change" : ''),
            'reason'    => $note,
            'user_name' => $this->nameOf($user),
        ]);
        $booking->load('payments');
        $this->postToAccount($business, $booking, $user, $payment);
    }

    /** Give back an amount in own currency: in USD or EUR as far as the guest paid in it, and the rest in own currency. */
    public function refund(Business $business, HotelBooking $booking, User $user, float $amount, string $method, ?string $note, ?string $currency): void
    {
        foreach ($this->currencies->split($booking, $amount, $currency) as $part) {
            $this->record($business, $booking, $user, -$part['amount'], $method, $note, $part['foreign']);
        }
    }

    /**
     * Everything is agreed: take or give back what is left and make the sale. What stays
     * unpaid goes on the guest's customer credit, only when the staff member chose that. The
     * company's part goes on the credit of the company; the guest then pays their own part in full,
     * because one sale can be owed by one customer only.
     *
     * @param array{total: float|string, company_total?: float|string|null, website_total?: float|string|null, paid_total: float|string, paid_amount?: float|string|null, paid_method?: ?string, paid_currency?: ?string, rate?: float|string|null, credit?: ?bool} $data paid_amount is in paid_currency
     */
    public function settle(Business $business, HotelBooking $booking, User $user, array $data): void
    {
        $bill = $booking->bill();
        $company = $booking->companyPart();
        $guest = $booking->guestPart();
        if (isset($data['website_total']) && abs($booking->websitePart() - (float) $data['website_total']) >= 0.01) {
            $this->fail('total', 'The amount paid on the website was changed while this window was open. Close it and try again.');
        }
        if (abs($bill['total'] - (float) $data['total']) >= 0.01 || (isset($data['company_total']) && abs($company - (float) $data['company_total']) >= 0.01)) {
            $this->fail('total', 'The bill was changed while this window was open. Close it and try again.');
        }
        $this->ensureSamePaid($booking, $data['paid_total']);

        $due = round($guest - $booking->paid(), 2);
        $currency = $data['paid_currency'] ?? null;
        $payment = $this->currencies->taken($business, (float) ($data['paid_amount'] ?? 0), $due < 0 ? null : $currency, $data['rate'] ?? null, $due, 'paid_amount');
        $amount = $payment['amount'];
        if ($due < 0) {
            $this->refund($business, $booking, $user, -$due, $data['paid_method'] ?? $this->fail('paid_method', 'Choose how you give the money back.'), 'Paid more than '.($company > 0 ? 'the guest has to pay' : 'the bill'), $currency);
        } elseif ($amount > $due) {
            $this->fail('paid_amount', 'The payment cannot be more than what is left to pay.');
        } elseif ($amount > 0 || ! empty($data['given'])) {
            $payment = $this->currencies->withChange($payment, $data, $data['paid_method'] ?? null);
            $this->record($business, $booking, $user, $amount, $data['paid_method'], 'Check-out', $payment['foreign']);
        }

        $unpaid = max(0, round($guest - $booking->paid(), 2));
        $debtor = $booking->pos_customer_id;
        if ($company > 0) {
            if ($unpaid > 0) {
                $this->fail('paid_amount', number_format($unpaid, 2).' of the guest is not paid yet. The company pays its own part later, so the guest pays the rest in full now.');
            }
            $debtor = $this->companies->customerOf($booking->company)->id;
            $this->credit->assertWithinLimit($business, $debtor, $company);
        } elseif ($unpaid > 0) {
            if (empty($data['credit'])) {
                $this->fail('paid_amount', number_format($unpaid, 2).' is not paid yet. Take the full payment, or leave it as customer credit.');
            }
            if (! $booking->pos_customer_id) {
                $this->fail('paid_amount', 'This guest was deleted from Customers, so the balance cannot be left as credit. Take the full payment.');
            }
            $this->credit->assertWithinLimit($business, $booking->pos_customer_id, $unpaid);
        }

        $lines = $booking->lines->map(fn ($l) => $this->line($l->type_name.', '.$this->nights($booking), $l->rooms, (float) $l->total))->all();
        if ($booking->package_name) {
            $lines[] = $this->line($booking->package_name, 1, (float) $booking->package_total);
        }
        foreach ($booking->charges as $c) {
            $lines[] = [$c->name, (float) $c->quantity, (float) $c->price, (float) $c->total];
        }
        foreach ($bill['add_ons'] as $a) {
            $lines[] = $this->line($a['name'], 1, $a['amount']);
        }
        foreach ($booking->restaurantBills as $r) {
            $lines[] = [$r->title(), 1, (float) $r->amount, (float) $r->amount, $r->food_cost];
        }
        foreach ($booking->roomTours as $t) {
            // The company's part is the cost, so only the commission is profit
            $lines[] = [$t->title(), 1, (float) $t->price, (float) $t->price, round((float) $t->price - (float) $t->commission, 2)];
        }
        $this->sell($business, $booking, $user, $lines, round($bill['total'] + $bill['discount'], 2), $bill['discount'], $company > 0 ? $company : $unpaid, 'Hotel booking', $debtor,
            $company > 0 ? now()->addDays($booking->company->pay_days)->toDateString() : null);
        $booking->update(['bill_reopened' => false]);
    }

    /** The guest does not come and the hotel keeps what was paid, here or on a website that still pays it: it becomes income now. */
    public function keepMoney(Business $business, HotelBooking $booking, User $user, string $why): void
    {
        $paid = $booking->paid();
        $website = (float) $booking->source_kept;
        $lines = [];
        if ($paid > 0) {
            $lines[] = ['Advance kept', 1, $paid, $paid];
            $booking->billEvents()->create(['text' => 'Advance kept: '.number_format($paid, 2), 'user_name' => $this->nameOf($user)]);
        }
        if ($website > 0) {
            $lines[] = ["Paid on {$booking->sourceName()}, $why", 1, $website, $website];
            $booking->billEvents()->create(['text' => "{$booking->sourceName()} still pays: ".number_format($website, 2), 'user_name' => $this->nameOf($user)]);
        }
        $this->sell($business, $booking, $user, $lines, round($paid + $website, 2), 0, 0, $paid > 0 ? 'Advance kept, hotel booking' : 'Hotel booking, '.$why.',', $booking->pos_customer_id);
    }

    /** Take the sale back. The payments stay on the booking. */
    public function cancelSale(Business $business, HotelBooking $booking, User $user, string $reason): void
    {
        $sale = $booking->pos_sale_id ? Sale::find($booking->pos_sale_id) : null;
        $invoice = HotelInvoice::whereNull('cancelled_at')->whereHas('lines', fn ($q) => $q->where('booking_id', $booking->id))->first();
        if ($invoice) {
            $this->fail('status', "This stay is on invoice {$invoice->reference()}. Cancel the invoice first, then open the bill again.");
        }
        $payout = HotelWebsitePayoutLine::with('payout')->where('booking_id', $booking->id)->whereHas('payout', fn ($q) => $q->whereNull('cancelled_at'))->first()?->payout;
        if ($payout) {
            $this->fail('status', "The money from {$payout->source_name} is marked as received for this booking. Undo that first in Agents & Companies > Websites.");
        }
        if ($sale?->creditPayments()->exists()) {
            $this->fail('status', ($booking->companyPart() > 0 ? 'The company' : 'The guest').' has already paid part of the credit for this bill, so it cannot be opened again.');
        }
        $booking->update(['pos_sale_id' => null]); // first: a sale that belongs to a booking cannot be reverted
        if ($sale && ! $sale->isVoid()) {
            app(SaleRevertService::class)->revert($sale, $business, $user, 'other', $reason);
        }
    }

    /** The user saw another amount as paid: a payment was added meanwhile, maybe by this same click sent twice. */
    public function ensureSamePaid(HotelBooking $booking, float|string $seen): void
    {
        if (abs($booking->paid() - (float) $seen) >= 0.01) {
            $this->fail('paid_total', 'Another payment was saved for this booking meanwhile. Check the bill first.');
        }
    }

    // ── For the POS ─────────────────────────────────────────────────────────

    /** Net cash in own currency taken for hotel bookings and from companies on a day, less what tour companies got in cash, for the cash drawer. */
    public static function cashForDate(Business $business, string $date): float
    {
        if (! self::installed()) {
            return 0.0;
        }

        $guests = (float) self::payments($business)->where('p.method', 'cash')->where('p.is_old', false)->whereDate('p.paid_at', $date)
            ->when(self::hasCurrency(), fn (Builder $q) => $q->whereNull('p.currency'))->sum('p.amount');
        $companies = Schema::hasTable('hotel_tour_payments')
            ? (float) DB::table('hotel_tour_payments')->where('business_id', $business->id)->where('method', 'cash')->whereDate('paid_at', $date)->sum('amount') : 0.0;

        // Travel agents and companies that pay their invoices in cash
        $invoices = Schema::hasTable('hotel_invoices')
            ? (float) DB::table('pos_credit_payments as c')->join('hotel_bookings as b', 'b.pos_sale_id', '=', 'c.pos_sale_id')->where('b.business_id', $business->id)
                ->where('b.bill_to', '!=', 'guest')->where('c.payment_method', 'cash')->whereDate('c.paid_at', $date)->sum('c.amount') : 0.0;

        return round($guests + $invoices - $companies - self::changeForDate($business, $date), 2);
    }

    /**
     * USD and EUR notes taken on a day, less those given back. They lie in the drawer next to
     * the own money, so they are counted on their own.
     *
     * @return list<array{currency: string, amount: float, value: float}> value: in own currency
     */
    public static function foreignCashForDate(Business $business, string $date): array
    {
        if (! self::installed() || ! self::hasCurrency()) {
            return [];
        }

        // The notes that came in, also when the guest got change
        [$notes, $value] = self::hasChange() ? ['COALESCE(p.foreign_given, p.foreign_amount)', 'p.amount + COALESCE(p.change_amount, 0)'] : ['p.foreign_amount', 'p.amount'];

        return self::payments($business)->where('p.method', 'cash')->whereNotNull('p.currency')->whereDate('p.paid_at', $date)
            ->groupBy('p.currency')->orderByDesc('p.currency')->selectRaw("p.currency, SUM($notes) as amount, SUM($value) as value")->get()
            ->map(fn ($r) => ['currency' => $r->currency, 'amount' => round((float) $r->amount, 2), 'value' => round((float) $r->value, 2)])->all();
    }

    /**
     * How the guests paid the given sales.
     *
     * @param list<int> $saleIds
     * @return array<int, array<string, float>> sale id => method => amount; website: paid on Booking.com or another website
     */
    public static function methodsOfSales(Business $business, array $saleIds): array
    {
        if ($saleIds === [] || ! self::installed()) {
            return [];
        }
        $methods = [];
        foreach (array_chunk($saleIds, 1000) as $ids) {
            foreach (self::payments($business)->whereIn('b.pos_sale_id', $ids)->groupBy('b.pos_sale_id', 'p.method')
                ->selectRaw('b.pos_sale_id as sale, p.method, SUM(p.amount) as total')->get() as $row) {
                $methods[(int) $row->sale][$row->method] = round((float) $row->total, 2);
            }
            if (Schema::hasColumn('hotel_bookings', 'source_kept')) {
                foreach (DB::table('hotel_bookings as b')->join('pos_sales as s', 's.id', '=', 'b.pos_sale_id')->where('b.business_id', $business->id)
                    ->where('b.source_paid', '>', 0)->whereIn('s.id', $ids)->get(['s.id', 's.total', 'b.status', 'b.source_paid', 'b.source_kept']) as $row) {
                    $website = round($row->status === 'checked_out' ? min((float) $row->total, (float) $row->source_paid) : (float) $row->source_kept, 2);
                    if ($website > 0) {
                        $methods[(int) $row->id]['website'] = $website;
                    }
                }
            }
        }

        return $methods;
    }

    /** A hotel bill is changed in the Hotel tab only, so the booking and its sale always agree. */
    public static function ensureNotHotelSale(Sale $sale): void
    {
        $number = self::installed() ? DB::table('hotel_bookings')->where('pos_sale_id', $sale->id)->value('number') : null;
        if ($number !== null) {
            throw ValidationException::withMessages(['sale' => 'This is the bill of hotel booking '.HotelBooking::reference((int) $number).'. Open the booking in the Hotel tab to change it.']);
        }
    }

    private static function installed(): bool
    {
        return Schema::hasTable('hotel_payments');
    }

    /** Own cash given as change to guests who paid with USD or EUR notes. */
    public static function changeForDate(Business $business, string $date): float
    {
        return self::installed() && self::hasChange()
            ? round((float) self::payments($business)->where('p.method', 'cash')->whereDate('p.paid_at', $date)->sum('p.change_amount'), 2) : 0.0;
    }

    private static function hasChange(): bool
    {
        return Schema::hasColumn('hotel_payments', 'change_amount');
    }

    /** The POS asks too, maybe before the migration was run. */
    private static function hasCurrency(): bool
    {
        return Schema::hasColumn('hotel_payments', 'currency');
    }

    private static function payments(Business $business): Builder
    {
        return DB::table('hotel_payments as p')->join('hotel_bookings as b', 'b.id', '=', 'p.booking_id')->where('b.business_id', $business->id);
    }

    // ── Helpers ─────────────────────────────────────────────────────────────

    /** @param list<array{0: string, 1: int|float, 2: float, 3: float, 4?: float|string|null}> $lines name, quantity, unit price, total, cost per unit */
    private function sell(Business $business, HotelBooking $booking, User $user, array $lines, float $subtotal, float $discount, float $unpaid, string $note, ?int $customerId, ?string $due = null): void
    {
        $total = round($subtotal - $discount, 2);
        // The method that brought in the most, for lists that show one method per sale. What the website was paid counts as card
        $website = max(0, round($total - $unpaid - $booking->paid(), 2));
        $main = $booking->payments->groupBy('method')->map(fn ($p) => (float) $p->sum('amount'))->when($website > 0, fn ($m) => $m->put('website', $website))->sortDesc()->keys()->first() ?? 'cash';
        $sale = $business->sales()->create([
            'user_id'            => $user->id,
            'pos_customer_id'    => $customerId, // who owes what is not paid
            'credit_due_date'    => $due,
            'sale_number'        => app(SaleService::class)->nextSaleNumber($business),
            'status'             => Sale::STATUS_COMPLETED,
            'payment_method'     => $unpaid > 0 ? Sale::PAYMENT_CREDIT : ($main === 'cash' ? Sale::PAYMENT_CASH : Sale::PAYMENT_CARD),
            'channel'            => Sale::CHANNEL_RETAIL,
            'subtotal'           => $subtotal,
            'discount_amount'    => $discount,
            'total'              => $total,
            'amount_paid'        => round($total - $unpaid, 2),
            'job_advance_amount' => round($total - $unpaid, 2), // in the drawer and account already
            'notes'              => $note.' '.HotelBooking::reference($booking->number),
            'sold_at'            => now(),
            'is_settled'         => true,
            'settled_at'         => now(),
        ]);
        foreach (array_values($lines) as $i => $line) {
            [$name, $quantity, $price, $lineTotal] = $line;
            SaleItem::create(['pos_sale_id' => $sale->id, 'product_name' => mb_substr($name, 0, 255), 'quantity' => $quantity, 'unit_cost' => $line[4] ?? null,
                'unit_sell_price' => round($price, 2), 'line_total' => $lineTotal, 'sort_order' => $i]);
        }
        $booking->update(['pos_sale_id' => $sale->id]);
    }

    /** Several rooms as a quantity, or as one line when the total does not divide evenly. */
    private function line(string $name, int $quantity, float $total): array
    {
        $unit = round($total / $quantity, 2);

        return abs($unit * $quantity - $total) < 0.005 ? [$name, $quantity, $unit, $total] : ["$quantity x $name", 1, $total, $total];
    }

    private function nights(HotelBooking $booking): string
    {
        $nights = (int) $booking->check_in->diffInDays($booking->check_out);

        return $nights.($nights === 1 ? ' night' : ' nights');
    }

    private function postToAccount(Business $business, HotelBooking $booking, User $user, HotelPayment $payment): void
    {
        $this->moveAccount($business, $user, $payment, (float) $payment->amount, ['booking_number' => HotelBooking::reference($booking->number)], 'hotel_payment', 'hotel_refund');
    }

    /**
     * Move the deposit account, when the business uses one.
     *
     * @param float $amount above zero: money in; below zero: money out
     * @param array<string, string> $meta what the money is for
     */
    public function moveAccount(Business $business, User $user, HotelPayment|HotelTourPayment|HotelWebsitePayout $payment, float $amount, array $meta, string $inSource, string $outSource): void
    {
        $settings = $this->settings->forBusiness($business);
        $id = ! empty($settings['use_deposit_account']) ? $settings['default_deposit_account_id'] ?? null : null;
        $account = $id ? Account::whereKey($id)->where('business_id', $business->id)->lockForUpdate()->first() : null;
        if (! $account) {
            return;
        }
        $back = $amount < 0;
        $amount = abs($amount);
        $back ? $this->accounts->applyBalanceDeduction($account, $amount) : $this->accounts->applyBalanceAddition($account, $amount);
        $payment->ledgerTransactions()->create([
            'business_id'       => $business->id,
            'user_id'           => $user->id,
            'deduct_account_id' => $account->id,
            'occurrence_date'   => $payment->paid_at->toDateString(),
            'amount'            => $amount,
            'currency'          => (string) get_settings('business.currency', '', $business) ?: null,
            'meta'              => [
                'payment_method'    => $payment->method,
                'settlement_source' => $back ? $outSource : $inSource,
                'direction'         => $back ? 'expense' : 'income',
            ] + $meta,
        ]);
    }

    private function nameOf(User $user): ?string
    {
        return $user->name ? mb_substr($user->name, 0, 120) : null;
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
