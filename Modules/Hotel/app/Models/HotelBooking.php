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

    public const DISCOUNT_TYPES = ['percent', 'amount'];

    /** What the booking and bill windows show. */
    public const PARTS = ['lines', 'customer', 'stays', 'charges', 'restaurantBills', 'roomTours', 'payments', 'sale', 'company'];

    protected $table = 'hotel_bookings';

    protected $fillable = [
        'business_id', 'number', 'status', 'check_in', 'check_out', 'pos_customer_id', 'guest_name', 'guest_phone',
        'package_id', 'package_name', 'package_total', 'total', 'notes', 'vehicle_number', 'pos_sale_id', 'bill_reopened',
        'discount_type', 'discount_value', 'discount_reason', 'discount_by', 'service_percent', 'tax_lines', 'company_id',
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
    ];

    protected $attributes = ['status' => 'confirmed', 'bill_reopened' => false];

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
     * @return array{charges: float, subtotal: float, discount: float, add_ons: list<array{name: string, amount: float}>, restaurant: float, tours: float, total: float}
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
        $addOns = $this->addOns($base);
        $restaurant = round((float) $this->restaurantBills->sum('amount'), 2);

        $tours = round((float) $this->roomTours->sum('price'), 2);

        return ['charges' => $charges, 'subtotal' => $subtotal, 'discount' => $discount, 'add_ons' => $addOns, 'restaurant' => $restaurant, 'tours' => $tours,
            'total' => round($base + array_sum(array_column($addOns, 'amount')) + $restaurant + $tours, 2)];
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
            $lines[] = [
                'name'   => $tax['name'].($flat ? '' : $percent($tax['value'])),
                'amount' => $flat ? ($base > 0 ? round((float) $tax['value'], 2) : 0.0) : round(($base + $service) * (float) $tax['value'] / 100, 2),
            ];
        }

        return array_values(array_filter($lines, fn (array $l) => $l['amount'] > 0));
    }

    /** The travel agent or company that sent the guest. */
    public function company(): BelongsTo
    {
        return $this->belongsTo(HotelCompany::class, 'company_id');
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
