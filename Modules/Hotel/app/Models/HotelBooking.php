<?php

namespace Modules\Hotel\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Pos\Models\Customer;
use Modules\Pos\Models\Sale;

class HotelBooking extends Model
{
    /** Statuses set in Reservations. checked_in and checked_out come from the front desk. */
    public const STATUSES = ['confirmed', 'cancelled', 'no_show'];

    public const MAX_NIGHTS = 365;

    public const PAY_METHODS = ['cash' => 'Cash', 'card' => 'Card', 'bank' => 'Bank transfer', 'other' => 'Other'];

    /** Who pays: the guest, the company its rooms and package, or the company everything. */
    public const BILL_TO = ['guest', 'stay', 'all'];

    /** Where the guest booked. All but direct have their own price: see HotelSourceService. The desktop has the same list in hotel-source.js. */
    public const SOURCES = [
        'direct' => 'Direct', 'booking_com' => 'Booking.com', 'agoda' => 'Agoda', 'airbnb' => 'Airbnb', 'expedia' => 'Expedia / Hotels.com',
        'trip_com' => 'Trip.com', 'hostelworld' => 'Hostelworld', 'other' => 'Other',
    ];

    public const DISCOUNT_TYPES = ['percent', 'amount'];

    /** What the booking and bill windows show. */
    public const PARTS = ['lines.roomType', 'package', 'customer', 'stays', 'charges', 'restaurantBills', 'roomTours', 'payments', 'sale', 'company'];

    protected $table = 'hotel_bookings';

    protected $fillable = [
        'business_id', 'number', 'status', 'check_in', 'check_out', 'pos_customer_id', 'guest_name', 'guest_phone',
        'package_id', 'package_name', 'package_total', 'total', 'notes', 'vehicle_number', 'pos_sale_id', 'bill_reopened',
        'discount_type', 'discount_value', 'discount_reason', 'discount_by', 'service_percent', 'tax_lines', 'company_id', 'bill_to',
        'source', 'source_name', 'source_ref', 'source_price', 'source_paid', 'source_kept', 'own_package_total', 'package_rest_per_night',
    ];

    protected $casts = [
        'number'          => 'integer',
        'check_in'        => 'date:Y-m-d',
        'check_out'       => 'date:Y-m-d',
        'pos_customer_id' => 'integer',
        'package_id'      => 'integer',
        'company_id'      => 'integer',
        'package_total'   => 'decimal:2',
        'total'           => 'decimal:2',
        'pos_sale_id'     => 'integer',
        'bill_reopened'   => 'boolean',
        'discount_value'  => 'decimal:2',
        'service_percent' => 'decimal:2',
        'tax_lines'       => 'array',
        'source_price'    => 'decimal:2',
        'source_paid'     => 'decimal:2',
        'source_kept'     => 'decimal:2',
        'own_package_total' => 'decimal:2',
        'package_rest_per_night' => 'decimal:4',
    ];

    protected $attributes = ['status' => 'confirmed', 'bill_reopened' => false, 'bill_to' => 'guest', 'source' => 'direct', 'source_paid' => 0, 'source_kept' => 0];

    public function lines(): HasMany
    {
        return $this->hasMany(HotelBookingLine::class, 'booking_id');
    }

    public function stays(): HasMany
    {
        return $this->hasMany(HotelStay::class, 'booking_id');
    }

    public function charges(): HasMany
    {
        return $this->hasMany(HotelBookingCharge::class, 'booking_id');
    }

    /** Restaurant orders charged to the room. */
    public function restaurantBills(): HasMany
    {
        return $this->hasMany(HotelRestaurantBill::class, 'booking_id');
    }

    /** Tours and taxis that the guest pays with the bill. */
    public function roomTours(): HasMany
    {
        return $this->hasMany(HotelTour::class, 'booking_id')->where('pay_by', 'room')->where('status', '!=', 'cancelled');
    }

    public function billEvents(): HasMany
    {
        return $this->hasMany(HotelBillEvent::class, 'booking_id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(HotelPayment::class, 'booking_id');
    }

    /** Made at check-out, or when the advance of a cancelled booking is kept. */
    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class, 'pos_sale_id');
    }

    /** Guests who can check in on this day, late ones included. */
    public function scopeToCheckIn(Builder $query, string $today): void
    {
        $query->where('status', 'confirmed')->whereDate('check_in', '<=', $today)->whereDate('check_out', '>', $today);
    }

    public static function reference(int $number): string
    {
        return sprintf('BK-%04d', $number);
    }

    /** All payments, less what was given back. */
    public function paid(): float
    {
        return round((float) $this->payments->sum('amount'), 2);
    }

    /**
     * What the guest paid in USD or EUR, less what was given back in it, and its worth in own
     * currency. Never worth more than all that is paid: some may have been given back in own currency.
     *
     * @return list<array{currency: string, amount: float, value: float, rate: float}>
     */
    public function foreignPaid(): array
    {
        $paid = $this->paid();

        return $this->payments->filter(fn (HotelPayment $p) => $p->currency !== null)->groupBy('currency')->map(function ($own, string $currency) use ($paid): ?array {
            $amount = round((float) $own->sum('foreign_amount'), 2);
            $value = round((float) $own->sum('amount'), 2);
            if ($amount <= 0 || $value <= 0 || $paid <= 0) {
                return null;
            }
            // The rate of the payment; with several rates, what the money cost on average
            $rates = $own->where('amount', '>', 0)->pluck('rate')->unique();
            $rate = $rates->count() === 1 ? (float) $rates->first() : round($value / $amount, 6);

            return $value <= $paid ? compact('currency', 'amount', 'value', 'rate')
                : ['currency' => $currency, 'amount' => min($amount, round($paid / $rate, 2)), 'value' => $paid, 'rate' => $rate];
        })->filter()->values()->all();
    }

    /** The bill can change until check-out, and again after it is reopened. */
    public function billIsOpen(): bool
    {
        return in_array($this->status, ['confirmed', 'checked_in'], true) || $this->bill_reopened;
    }

    /**
     * The whole bill. `total` on the booking is the rooms and package only. A percent discount
     * follows the bill when it changes; an amount stays, but never takes the bill below zero.
     * The service charge is on the bill after the discount, and tax is on that plus the service charge.
     * Restaurant orders have their own discount, service charge and tax, so they are added as they are.
     * Tours and taxis are sold by another company, so they get no discount, service charge or tax either.
     *
     * The price of a website has service charge and tax in it, so they are added to the extra charges only.
     *
     * @return array{charges: float, subtotal: float, discount: float, add_on_base: float, add_ons: list<array{name: string, amount: float}>, restaurant: float, tours: float, total: float}
     */
    public function bill(): array
    {
        $charges = round((float) $this->charges->sum('total'), 2);
        $subtotal = round((float) $this->total + $charges, 2);
        $discount = match ($this->discount_type) {
            'percent' => round($subtotal * (float) $this->discount_value / 100, 2),
            'amount'  => min($subtotal, (float) $this->discount_value),
            default   => 0.0,
        };

        $base = round($subtotal - $discount, 2);
        $addOnBase = ! $this->fromWebsite() ? $base : ($subtotal > 0 ? round($charges - $discount * $charges / $subtotal, 2) : 0.0);
        $addOns = $this->addOns($addOnBase);
        $restaurant = round((float) $this->restaurantBills->sum('amount'), 2);

        $tours = round((float) $this->roomTours->sum('price'), 2);

        return ['charges' => $charges, 'subtotal' => $subtotal, 'discount' => $discount, 'add_on_base' => $addOnBase, 'add_ons' => $addOns, 'restaurant' => $restaurant, 'tours' => $tours,
            'total' => round($base + array_sum(array_column($addOns, 'amount')) + $restaurant + $tours, 2)];
    }

    /**
     * What the company pays: nothing, the rooms and package with their share of the discount,
     * service charge and tax, or the whole bill. The desktop does the same for a booking that is
     * not saved yet: companyPart() in hotel-bookings.js.
     */
    public function companyPart(): float
    {
        if (! $this->company_id || $this->bill_to === 'guest') {
            return 0.0;
        }
        $bill = $this->bill();
        if ($this->bill_to === 'all') {
            return $bill['total'];
        }
        $rooms = (float) $this->total;
        $base = $bill['subtotal'] > 0 ? round($rooms - $bill['discount'] * $rooms / $bill['subtotal'], 2) : 0.0;

        return min($bill['total'], round($base + array_sum(array_column($this->addOns($base), 'amount')), 2));
    }

    public function fromWebsite(): bool
    {
        return $this->source !== 'direct';
    }

    public function sourceName(): string
    {
        return $this->source === 'other' && $this->source_name ? $this->source_name : self::SOURCES[$this->source] ?? 'Other';
    }

    /**
     * What the guest paid to the website, and the website owes the hotel. On a closed booking the
     * website gives that money back, unless it still pays the hotel: source_kept.
     */
    public function websitePart(): float
    {
        return match (true) {
            ! $this->fromWebsite() => 0.0,
            in_array($this->status, ['cancelled', 'no_show'], true) => (float) $this->source_kept,
            default => min($this->bill()['total'], (float) $this->source_paid),
        };
    }

    /** What the guest pays to the hotel: the bill without the company's part and what the website was paid. */
    public function guestPart(): float
    {
        return round($this->bill()['total'] - $this->companyPart() - $this->websitePart(), 2);
    }

    /**
     * Service charge and taxes on an amount. The desktop does the same for a booking that is not
     * saved yet: HotelTab.addOns() in hotel-tab.js.
     *
     * @return list<array{name: string, amount: float}>
     */
    public function addOns(float $base): array
    {
        $percent = fn (mixed $v) => ' ('.(float) $v.'%)';
        $service = round($base * (float) $this->service_percent / 100, 2);
        $lines = [['name' => 'Service charge'.$percent($this->service_percent), 'amount' => $service]];
        foreach ($this->tax_lines ?? [] as $tax) {
            $flat = $tax['type'] === 'flat';
            if ($flat && $this->fromWebsite()) {
                continue; // once per bill, and in the price of the website already
            }
            $lines[] = [
                'name'   => $tax['name'].($flat ? '' : $percent($tax['value'])),
                'amount' => $flat ? ($base > 0 ? round((float) $tax['value'], 2) : 0.0) : round(($base + $service) * (float) $tax['value'] / 100, 2),
            ];
        }

        return array_values(array_filter($lines, fn (array $l) => $l['amount'] > 0));
    }

    /**
     * The rooms, extra guests and package for the emailed bill, each with how it is calculated. The printed bill
     * and the windows do the same: stayItems() in hotel-bookings.js.
     *
     * @param \Closure(float): string $money
     * @return list<array{name: string, how: string, qty: int, total: float}>
     */
    public function stayItems(\Closure $money): array
    {
        $nights = max(1, (int) $this->check_in->diffInDays($this->check_out));
        $many = fn (int $n, string $word) => "$n $word".($n === 1 ? '' : 's');
        $items = [];
        foreach ($this->lines as $l) {
            $perNight = $this->fromWebsite() ? 0.0 : (float) $l->extra_per_night;
            $whole = $this->fromWebsite() || $l->rest_per_night !== null; // does not split up by night
            $extra = $whole ? 0.0 : round($perNight * $nights, 2);
            $total = round((float) $l->total - $extra, 2);
            $items[] = ['name' => "{$l->type_name}, {$many($nights, 'night')}", 'qty' => $l->rooms, 'total' => $total, 'how' => $whole
                ? ($perNight > 0 ? "With {$money($perNight)} per night for extra guests" : '')
                : "{$many($l->rooms, 'room')} x {$many($nights, 'night')} x {$money($total / ($l->rooms * $nights))}".($nights > 1 ? ' on average' : '')];
            if ($extra > 0) {
                $count = $l->extraGuests();
                $items[] = ['name' => 'Extra guests', 'qty' => $count ?? 1, 'total' => $extra,
                    'how' => ($count ? "$count x " : '')."{$many($nights, 'night')} x {$money($perNight / ($count ?? 1))}"];
            }
        }
        if ($this->package_name) {
            $per = $this->fromWebsite() || $this->package_rest_per_night !== null ? null : $this->package?->charge_per;
            $count = $per ? (int) $this->lines->sum($per === 'person' ? 'guests' : 'rooms') : 0;
            $total = (float) $this->package_total;
            $items[] = ['name' => $this->package_name, 'qty' => 1, 'total' => $total, 'how' => $count && $total > 0
                ? "{$many($count, $per === 'person' ? 'guest' : 'room')} x {$many($nights, 'night')} x {$money($total / ($count * $nights))}" : ''];
        }

        return $items;
    }

    /** What a service charge or tax is taken from, such as "10% of 15,000.00". Empty for a flat tax and a website price. @param array<string, mixed> $bill see bill() */
    public function addOnText(array $bill, int $index, \Closure $money): string
    {
        if ($this->fromWebsite() || ! preg_match('/\(([\d.]+)%\)$/', $bill['add_ons'][$index]['name'], $m)) {
            return '';
        }
        $service = (float) $this->service_percent > 0 ? $bill['add_ons'][0]['amount'] : 0.0;

        return "{$m[1]}% of ".$money($bill['add_on_base'] + ($index === 0 && $service ? 0.0 : $service));
    }

    /** The travel agent or company that sent the guest. */
    public function company(): BelongsTo
    {
        return $this->belongsTo(HotelCompany::class, 'company_id');
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(HotelPackage::class, 'package_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'pos_customer_id');
    }

    /**
     * Bookings that can have a night from $from up to, not including, $to. A guest who is still
     * in the hotel after the departure date is included: see until().
     */
    public function scopeStaysBetween(Builder $query, string $from, string $to): Builder
    {
        return $query->whereDate('check_in', '<', $to)
            ->where(fn (Builder $q) => $q->whereDate('check_out', '>', $from)->orWhere('status', 'checked_in'));
    }

    /** The day the rooms are really free: later when the guest overstays, sooner after an early check-out. */
    public function until(string $today): string
    {
        $out = $this->check_out->format('Y-m-d');
        if ($this->status === 'checked_in' && $out < $today) {
            return CarbonImmutable::parse($today)->addDay()->format('Y-m-d');
        }
        $left = $this->status === 'checked_out' ? $this->stays->max('left_on')?->format('Y-m-d') : null;

        return $left ? min($out, $left) : $out;
    }
}
