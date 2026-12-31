<?php

namespace Modules\Hotel\Models;

use Illuminate\Database\Eloquent\Model;

class HotelBookingLine extends Model
{
    public $timestamps = false;

    protected $table = 'hotel_booking_lines';

    protected $fillable = ['booking_id', 'room_type_id', 'type_name', 'rooms', 'guests', 'total', 'normal_total', 'own_total'];

    protected $casts = [
        'room_type_id' => 'integer',
        'rooms'        => 'integer',
        'guests'       => 'integer',
        'total'        => 'decimal:2',
        'normal_total' => 'decimal:2',
        'own_total'    => 'decimal:2',
    ];
}
