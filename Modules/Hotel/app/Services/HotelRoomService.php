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

    /** Housekeeping: clean, dirty or out of order. Who is in the room is decided at the front desk. */
    public function setCondition(HotelRoom $room, string $condition): HotelRoom
    {
        return DB::transaction(function () use ($room, $condition): HotelRoom {
            $room = HotelRoom::lockForUpdate()->findOrFail($room->id); // another PC may have just changed it
            if ($condition === 'out_of_order' && $room->activeStay()->exists()) {
                throw ValidationException::withMessages(['condition' => 'A guest is in this room. Move the guest to another room first.']);
            }
            $room->update(['condition' => $condition]);

            return $room;
        });
    }
}
