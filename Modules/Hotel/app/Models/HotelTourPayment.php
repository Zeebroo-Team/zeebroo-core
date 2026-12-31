<?php

namespace Modules\Hotel\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Modules\Transaction\Models\LedgerTransaction;

/** Money paid to a tour company (above zero), or commission received from it (below zero). */
class HotelTourPayment extends Model
{
    public $timestamps = false;

    protected $table = 'hotel_tour_payments';

    protected $fillable = ['business_id', 'company_id', 'amount', 'method', 'note', 'user_name', 'paid_at'];

    protected $casts = ['company_id' => 'integer', 'amount' => 'decimal:2', 'paid_at' => 'datetime'];

    public function ledgerTransactions(): MorphMany
    {
        return $this->morphMany(LedgerTransaction::class, 'transactionable');
    }
}
