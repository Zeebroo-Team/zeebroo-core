<?php

namespace Modules\Hotel\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One stay on a company invoice. */
class HotelInvoiceLine extends Model
{
    public $timestamps = false;

    protected $table = 'hotel_invoice_lines';

    protected $fillable = ['invoice_id', 'booking_id', 'amount'];

    protected $casts = ['booking_id' => 'integer', 'amount' => 'decimal:2'];

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(HotelInvoice::class, 'invoice_id');
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(HotelBooking::class, 'booking_id');
    }
}
