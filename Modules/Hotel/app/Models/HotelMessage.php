<?php

namespace Modules\Hotel\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A message about a booking that was sent to the guest, or could not be sent. */
class HotelMessage extends Model
{
    protected $table = 'hotel_messages';

    protected $fillable = ['business_id', 'booking_id', 'kind', 'channel', 'recipient', 'subject', 'body', 'status', 'error', 'sent_by'];

    public function booking(): BelongsTo
    {
        return $this->belongsTo(HotelBooking::class, 'booking_id');
    }
}
