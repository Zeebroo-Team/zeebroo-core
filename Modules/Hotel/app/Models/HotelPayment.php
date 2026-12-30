<?php

namespace Modules\Hotel\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Modules\Transaction\Models\LedgerTransaction;

/**
 * Money taken for a booking, or given back (below zero). Not a sale: the income is
 * counted once, on the sale made at check-out.
 */
class HotelPayment extends Model
{
    public $timestamps = false;

    protected $table = 'hotel_payments';

    protected $fillable = ['booking_id', 'amount', 'method', 'note', 'user_name', 'is_old', 'paid_at'];

    protected $casts = [
        'booking_id' => 'integer',
        'amount'     => 'decimal:2',
        'is_old'     => 'boolean',
        'paid_at'    => 'datetime',
    ];

    public function ledgerTransactions(): MorphMany
    {
        return $this->morphMany(LedgerTransaction::class, 'transactionable');
    }
}
