<?php

namespace Modules\Hotel\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** One cleaning of a room. Open while done_at is empty. */
class HotelCleaning extends Model
{
    public const DIRTY = 'dirty';
    public const DAILY = 'daily';

    protected $table = 'hotel_cleanings';

    protected $fillable = ['business_id', 'room_id', 'room_name', 'kind', 'day', 'staff_name', 'started_at', 'done_at', 'done_by'];

    protected $casts = [
        'room_id'    => 'integer',
        'day'        => 'date:Y-m-d',
        'started_at' => 'datetime',
        'done_at'    => 'datetime',
    ];

    /** Work that is not finished. A daily clean that nobody did yesterday is over; a dirty room stays dirty. */
    public function scopeOpenOn(Builder $query, string $today): Builder
    {
        return $query->whereNull('done_at')->where(fn (Builder $q) => $q->where('kind', self::DIRTY)->orWhereDate('day', $today));
    }

    public function scopeDoneOn(Builder $query, string $today): Builder
    {
        return $query->whereNotNull('done_at')->whereDate('day', $today);
    }
}
