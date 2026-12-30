<?php

namespace Modules\Hotel\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A tour or taxi booked for a guest. */
class HotelTour extends Model
{
    public const PAY_BY = ['room', 'direct'];

    protected $table = 'hotel_tours';

    protected $fillable = [
        'business_id', 'booking_id', 'company_id', 'service_id', 'name', 'kind', 'charge_per', 'commission_type', 'commission_value',
        'service_date', 'service_time', 'people', 'pickup', 'driver', 'driver_phone', 'vehicle_number', 'notes', 'price', 'commission', 'pay_by', 'status', 'cancel_reason', 'user_name',
    ];

    protected $casts = [
        'booking_id'       => 'integer',
        'company_id'       => 'integer',
        'service_id'       => 'integer',
        'commission_value' => 'decimal:2',
        'service_date'     => 'date:Y-m-d',
        'people'           => 'integer',
        'price'            => 'decimal:2',
        'commission'       => 'decimal:2',
    ];

    protected $attributes = ['status' => 'booked'];

    public function booking(): BelongsTo
    {
        return $this->belongsTo(HotelBooking::class, 'booking_id');
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(HotelTourCompany::class, 'company_id');
    }

    /** What it adds to the guest's bill. */
    public function onBill(): float
    {
        return $this->pay_by === 'room' && $this->status !== 'cancelled' ? (float) $this->price : 0.0;
    }

    /** The hotel's part of the price, by the rule it was booked with. Never more than the price. */
    public function workOutCommission(): float
    {
        $value = (float) $this->commission_value;
        $commission = $this->commission_type === 'percent' ? (float) $this->price * $value / 100
            : $value * ($this->charge_per === 'person' ? $this->people : 1);

        return round(min((float) $this->price, $commission), 2);
    }

    /** "Airport taxi, 31 Dec", as on the bill, the sale and in the history. */
    public function title(): string
    {
        return $this->name.', '.$this->service_date->format('j M');
    }
}
