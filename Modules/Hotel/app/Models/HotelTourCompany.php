<?php

namespace Modules\Hotel\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A company outside the hotel that drives or guides the guests. */
class HotelTourCompany extends Model
{
    protected $table = 'hotel_tour_companies';

    public const STATUSES = ['approved', 'unchecked', 'blocked'];

    /** What the staff fill in about a company, besides its name. */
    public const DETAILS = [
        'phone', 'contact_person', 'emergency_phone', 'whatsapp', 'email', 'address', 'registration_number', 'licence_number', 'licence_expires_on',
        'insurance_company', 'insurance_number', 'insurance_expires_on', 'bank_details', 'notes', 'status',
    ];

    protected $fillable = ['business_id', 'name', ...self::DETAILS];

    protected $casts = ['licence_expires_on' => 'date:Y-m-d', 'insurance_expires_on' => 'date:Y-m-d'];

    protected $attributes = ['status' => 'unchecked'];

    /**
     * What the staff must see before a guest goes with this company. The desktop app makes the warnings from it.
     *
     * @return array<string, ?string>
     */
    public function safety(): array
    {
        return [
            'status'               => $this->status,
            'emergency_phone'      => $this->emergency_phone,
            'licence_expires_on'   => $this->licence_expires_on?->format('Y-m-d'),
            'insurance_expires_on' => $this->insurance_expires_on?->format('Y-m-d'),
        ];
    }

    public function services(): HasMany
    {
        return $this->hasMany(HotelTourService::class, 'company_id');
    }

    public function tours(): HasMany
    {
        return $this->hasMany(HotelTour::class, 'company_id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(HotelTourPayment::class, 'company_id');
    }
}
