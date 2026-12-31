<?php

namespace Modules\Hotel\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Modules\Transaction\Models\LedgerTransaction;

/** Money that arrived from a booking website, for one or more bookings. */
class HotelWebsitePayout extends Model
{
    /** Websites do not pay in cash, so this money is never in the cash drawer. */
    public const METHODS = ['bank', 'card', 'other'];

    protected $table = 'hotel_website_payouts';

    protected $fillable = ['business_id', 'source', 'source_name', 'owed', 'amount', 'method', 'paid_at', 'note', 'user_name', 'cancelled_at', 'cancel_reason'];

    protected $casts = ['owed' => 'decimal:2', 'amount' => 'decimal:2', 'paid_at' => 'datetime', 'cancelled_at' => 'datetime'];

    public function lines(): HasMany
    {
        return $this->hasMany(HotelWebsitePayoutLine::class, 'payout_id');
    }

    public function ledgerTransactions(): MorphMany
    {
        return $this->morphMany(LedgerTransaction::class, 'transactionable');
    }

    public function commission(): float
    {
        return round((float) $this->owed - (float) $this->amount, 2);
    }
}
