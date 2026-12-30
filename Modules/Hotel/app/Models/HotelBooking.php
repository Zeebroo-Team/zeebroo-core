<?php

namespace Modules\Hotel\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Pos\Models\Customer;

class HotelBooking extends Model
{
    /** Statuses set in Reservations. checked_in and checked_out come from the front desk. */
    public const STATUSES = ['confirmed', 'cancelled', 'no_show'];

    public const MAX_NIGHTS = 365;

    public const PAY_METHODS = ['cash', 'card', 'bank', 'other'];

    protected $table = 'hotel_bookings';

    protected $fillable = [
        'business_id', 'number', 'status', 'check_in', 'check_out', 'pos_customer_id', 'guest_name', 'guest_phone',
        'package_id', 'package_name', 'package_total', 'total', 'advance_amount', 'advance_method',
        'paid_amount', 'paid_method', 'notes',
    ];

    protected $casts = [
        'number'          => 'integer',
        'check_in'        => 'date:Y-m-d',
        'check_out'       => 'date:Y-m-d',
        'pos_customer_id' => 'integer',
        'package_id'      => 'integer',
        'package_total'   => 'decimal:2',
        'total'           => 'decimal:2',
        'advance_amount'  => 'decimal:2',
        'paid_amount'     => 'decimal:2',
    ];

    protected $attributes = ['status' => 'confirmed'];

    public function lines(): HasMany
    {
        return $this->hasMany(HotelBookingLine::class, 'booking_id');
    }

    public function stays(): HasMany
    {
        return $this->hasMany(HotelStay::class, 'booking_id');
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
