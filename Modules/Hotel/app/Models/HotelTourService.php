<?php

namespace Modules\Hotel\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A tour, taxi or other outside service on the hotel's list. */
class HotelTourService extends Model
{
    public const KINDS = ['taxi' => 'Taxi', 'tour' => 'Tour', 'other' => 'Other'];

    public const CHARGE_PER = ['trip', 'person'];

    public const COMMISSION_TYPES = ['percent', 'amount'];

    protected $table = 'hotel_tour_services';

    protected $fillable = ['business_id', 'company_id', 'name', 'kind', 'price', 'charge_per', 'commission_type', 'commission_value'];

    protected $casts = ['company_id' => 'integer', 'price' => 'decimal:2', 'commission_value' => 'decimal:2'];

    public function company(): BelongsTo
    {
        return $this->belongsTo(HotelTourCompany::class, 'company_id');
    }
}
