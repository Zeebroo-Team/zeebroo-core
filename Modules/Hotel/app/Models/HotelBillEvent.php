<?php

namespace Modules\Hotel\Models;

use Illuminate\Database\Eloquent\Model;

/** One line of a bill's history. */
class HotelBillEvent extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'hotel_bill_events';

    protected $fillable = ['booking_id', 'text', 'reason', 'user_name'];
}
