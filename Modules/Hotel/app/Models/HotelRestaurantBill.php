<?php

namespace Modules\Hotel\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Restaurant\Models\Order;

/** A restaurant order on a guest's bill. The amount is final: hotel discount, service charge and tax do not touch it. */
class HotelRestaurantBill extends Model
{
    public $timestamps = false;

    protected $table = 'hotel_restaurant_bills';

    protected $fillable = ['booking_id', 'restaurant_order_id', 'order_number', 'amount', 'food_cost', 'room_name', 'user_name', 'charged_on', 'charged_at'];

    protected $casts = [
        'booking_id'          => 'integer',
        'restaurant_order_id' => 'integer',
        'amount'              => 'decimal:2',
        'food_cost'           => 'decimal:2',
        'charged_on'          => 'date:Y-m-d',
        'charged_at'          => 'datetime',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'restaurant_order_id');
    }

    /** "Restaurant order 125", as on the bill, the sale and in the history. */
    public function title(): string
    {
        return 'Restaurant order '.$this->order_number;
    }
}
