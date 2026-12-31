<?php

namespace Modules\Hotel\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Modules\Transaction\Models\LedgerTransaction;

/**
 * Money taken for a booking, or given back (below zero). Not a sale: the income is
 * counted once, on the sale made at check-out. A payment in USD or EUR has that amount and the
 * rate too; `amount` is always in the hotel's own currency.
 */
class HotelPayment extends Model
{
    public $timestamps = false;

    protected $table = 'hotel_payments';

    protected $fillable = ['booking_id', 'amount', 'method', 'note', 'user_name', 'is_old', 'paid_at', 'currency', 'foreign_amount', 'rate', 'foreign_given', 'change_amount'];

    protected $casts = [
        'booking_id' => 'integer',
        'amount'     => 'decimal:2',
        'foreign_amount' => 'decimal:2',
        'rate'       => 'decimal:6',
        'foreign_given' => 'decimal:2',
        'change_amount' => 'decimal:2',
        'is_old'     => 'boolean',
        'paid_at'    => 'datetime',
    ];

    /** For lists: 100.00 USD at 300.00. Empty for own currency. */
    public function foreignText(): string
    {
        return $this->currency ? number_format(abs((float) $this->foreign_amount), 2)." $this->currency at ".self::rateText((float) $this->rate) : '';
    }

    /** 100.00 USD given, 12,000.00 change. Empty when the guest paid the exact amount. */
    public function changeText(): string
    {
        return $this->change_amount > 0 ? number_format((float) $this->foreign_given, 2)." $this->currency given, ".number_format((float) $this->change_amount, 2).' change' : '';
    }

    /** At least 2 decimals, and more when the rate has them. */
    public static function rateText(float $rate): string
    {
        return number_format($rate, max(2, strlen(rtrim(substr(strrchr(number_format($rate, 4, '.', ''), '.'), 1), '0'))));
    }

    public function ledgerTransactions(): MorphMany
    {
        return $this->morphMany(LedgerTransaction::class, 'transactionable');
    }
}
