<?php

namespace Modules\Hotel\Models;

use Illuminate\Database\Eloquent\Model;

/** One change of the stock of an item: who, when, how many and why. Never changed afterwards. */
class HotelStockMove extends Model
{
    /**
     * start: the number when tracking began. use: a guest keeps it. bill: sold on a bill. bill_undo: that charge was removed.
     * give, return and lost are for a borrowed item.
     */
    public const TYPES = ['start', 'add', 'remove', 'count', 'give', 'return', 'lost', 'use', 'bill', 'bill_undo'];

    public const UPDATED_AT = null;

    protected $table = 'hotel_stock_moves';

    protected $fillable = ['business_id', 'item_id', 'item_name', 'type', 'change', 'quantity', 'stock_after', 'reason', 'room_name', 'user_name'];

    protected $casts = ['item_id' => 'integer', 'change' => 'integer', 'quantity' => 'integer', 'stock_after' => 'integer'];
}
