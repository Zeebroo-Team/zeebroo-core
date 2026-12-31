<?php

namespace Modules\Hotel\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Modules\Business\Models\Business;

class HotelRoom extends Model
{
    public const CONDITIONS = ['clean', 'dirty', 'out_of_order'];

    protected $table = 'hotel_rooms';

    protected $fillable = ['business_id', 'room_type_id', 'name', 'floor', 'condition', 'notes'];

    protected $hidden = ['qr_token'];

    protected $casts = [
        'room_type_id' => 'integer',
    ];

    protected $attributes = ['condition' => 'clean'];

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /** The guest who is in the room now, if any. */
    public function activeStay(): HasOne
    {
        return $this->hasOne(HotelStay::class, 'room_id')->whereNull('left_on');
    }

    public function roomType(): BelongsTo
    {
        return $this->belongsTo(HotelRoomType::class, 'room_type_id');
    }
}
