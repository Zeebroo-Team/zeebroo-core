<?php

namespace Modules\Hotel\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Hotel\Models\HotelRoom;

class HotelRoomService
{
    public function __construct(private readonly HotelAvailabilityService $availability) {}

    /** @param array<string, mixed> $data validated by RoomApiController */
    public function update(HotelRoom $room, array $data): void
    {
        DB::transaction(function () use ($room, $data): void {
            if ((int) $data['room_type_id'] !== $room->room_type_id) {
                $this->availability->ensureRoomIsSpare($room, today()->format('Y-m-d'));
            }
            $room->update($data);
        });
    }

    public function delete(HotelRoom $room): void
    {
        DB::transaction(function () use ($room): void {
            $this->availability->ensureRoomIsSpare($room, today()->format('Y-m-d'));
            $room->delete();
        });
    }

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
