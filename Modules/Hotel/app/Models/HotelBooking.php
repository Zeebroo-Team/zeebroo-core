<?php

namespace Modules\Hotel\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Pos\Models\Customer;

class HotelBooking extends Model
{
    public const STATUSES = ['confirmed', 'cancelled', 'no_show'];

    public const PAY_METHODS = ['cash', 'card', 'bank', 'other'];

    protected $table = 'hotel_bookings';

    protected $fillable = [
        'business_id', 'number', 'status', 'check_in', 'check_out', 'pos_customer_id', 'guest_name', 'guest_phone',
        'package_id', 'package_name', 'package_total', 'total', 'advance_amount', 'advance_method', 'notes',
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
    ];

    protected $attributes = ['status' => 'confirmed'];

    public function lines(): HasMany
    {
        return $this->hasMany(HotelBookingLine::class, 'booking_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'pos_customer_id');
    }

    /** Bookings with at least one night from $from up to, not including, $to. */
    public function scopeStaysBetween(Builder $query, string $from, string $to): Builder
    {
        return $query->whereDate('check_in', '<', $to)->whereDate('check_out', '>', $from);
    }
}
