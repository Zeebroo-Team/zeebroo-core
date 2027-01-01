<?php

namespace Modules\Hotel\Models;

use Illuminate\Database\Eloquent\Model;

/** An extra on a guest's bill, with the name and price it had when it was added. */
class HotelBookingCharge extends Model
{
    public $timestamps = false;

    protected $table = 'hotel_booking_charges';

    protected $fillable = ['booking_id', 'name', 'price', 'quantity', 'total', 'room_name', 'charged_on', 'item_id'];

    protected $casts = [
        'booking_id' => 'integer',
        'item_id'    => 'integer', // taken from the stock of this item, see HotelStockService
        'price'      => 'decimal:2',
        'quantity'   => 'decimal:2',
        'total'      => 'decimal:2',
        'charged_on' => 'date:Y-m-d',
    ];
}
