<?php

namespace Modules\Hotel\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One booking in a payout, with its share of the money that arrived. */
class HotelWebsitePayoutLine extends Model
{
    public $timestamps = false;

    protected $table = 'hotel_website_payout_lines';

    protected $fillable = ['payout_id', 'booking_id', 'owed', 'amount'];

    protected $casts = ['booking_id' => 'integer', 'owed' => 'decimal:2', 'amount' => 'decimal:2'];

    public function payout(): BelongsTo
    {
        return $this->belongsTo(HotelWebsitePayout::class, 'payout_id');
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(HotelBooking::class, 'booking_id');
    }
}
