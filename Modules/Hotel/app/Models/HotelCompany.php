<?php

namespace Modules\Hotel\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Pos\Models\Customer;

/** A travel agent or company that sends guests and has its own room prices. Not a tour company: see HotelTourCompany. */
class HotelCompany extends Model
{
    public const KINDS = ['agent', 'company'];

    protected $table = 'hotel_companies';

    protected $fillable = [
        'business_id', 'name', 'kind', 'is_active', 'contact_person', 'phone', 'email', 'address', 'tax_number', 'notes',
        'discount_percent', 'credit_limit', 'pay_days', 'pos_customer_id',
    ];

    protected $casts = [
        'is_active'        => 'boolean',
        'discount_percent' => 'decimal:2',
        'credit_limit'     => 'decimal:2',
        'pay_days'         => 'integer',
    ];

    public function prices(): HasMany
    {
        return $this->hasMany(HotelCompanyPrice::class, 'company_id');
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(HotelBooking::class, 'company_id');
    }

    /** Its record in Customers, made with the first stay on credit. The credit limit there is the one that counts. */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'pos_customer_id');
    }

    /**
     * A night for this company: its fixed price of the room type, else the normal price less its percentage.
     * Null when it has neither, so it pays what everybody pays.
     */
    public function priceOf(int $roomTypeId, float $normal): ?float
    {
        $fixed = $this->prices->firstWhere('room_type_id', $roomTypeId);
        if ($fixed) {
            return (float) $fixed->price_per_night;
        }
        $percent = (float) $this->discount_percent;

        return $percent > 0 ? round($normal * (1 - $percent / 100), 2) : null;
    }
}
