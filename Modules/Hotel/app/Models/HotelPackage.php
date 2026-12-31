<?php

namespace Modules\Hotel\Models;

use Illuminate\Database\Eloquent\Model;

class HotelPackage extends Model
{
    public const CHARGE_PER = ['person', 'room'];

    protected $table = 'hotel_packages';

    protected $fillable = ['business_id', 'name', 'price', 'charge_per', 'description'];

    protected $casts = ['price' => 'decimal:2'];
}
