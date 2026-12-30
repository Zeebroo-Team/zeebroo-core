<?php

namespace Modules\Hotel\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Hotel\Models\HotelRoom;

class HotelRoomService
{
    /**
     * Change who is in the room and/or its housekeeping condition.
     * A room that a guest leaves becomes dirty.
     *
     * @param array{is_occupied?: bool, condition?: string} $change
     */
    public function setStatus(HotelRoom $room, array $change): HotelRoom
    {
        return DB::transaction(function () use ($room, $change): HotelRoom {
            $room = HotelRoom::lockForUpdate()->findOrFail($room->id); // another PC may have just changed it
            $wasOccupied = $room->is_occupied;
            $room->fill($change);

            if ($wasOccupied && ! $room->is_occupied && ! isset($change['condition'])) {
                $room->condition = 'dirty';
            }
            if ($room->is_occupied && $room->condition === 'out_of_order') {
                throw ValidationException::withMessages(['condition' => $wasOccupied
                    ? 'A guest is in this room. Mark it vacant first.'
                    : 'This room is out of order. Mark it clean or dirty first.']);
            }
            $room->save();

            return $room;
        });
    }
}
