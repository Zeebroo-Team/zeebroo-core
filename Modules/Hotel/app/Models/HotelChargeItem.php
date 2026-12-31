<?php

namespace Modules\Hotel\Models;

use Illuminate\Database\Eloquent\Model;

/** Something a guest can ask for, such as laundry, a towel or an iron. */
class HotelChargeItem extends Model
{
    /** Paid goes on the bill, free does not, and lend must come back. The price of lend is what a lost one costs (0: not set). */
    public const KINDS = ['paid', 'free', 'lend'];

    protected $table = 'hotel_charge_items';

    protected $fillable = ['business_id', 'name', 'price', 'kind'];

    protected $casts = ['price' => 'decimal:2'];
}
