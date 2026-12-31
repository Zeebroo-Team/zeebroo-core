<?php

namespace Modules\Hotel\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Something broken in a room, reported by housekeeping. Open while fixed_at is empty. */
class HotelRoomProblem extends Model
{
    protected $table = 'hotel_room_problems';

    protected $fillable = ['business_id', 'room_id', 'stay_id', 'room_name', 'note', 'reported_by', 'fixed_at', 'fixed_by', 'fix_note'];

    protected $casts = [
        'room_id'  => 'integer',
        'stay_id'  => 'integer', // set when the guest reported it on the guest page
        'fixed_at' => 'datetime',
    ];

    public function room(): BelongsTo
    {
        return $this->belongsTo(HotelRoom::class, 'room_id');
    }
}
