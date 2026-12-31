<?php

namespace Modules\Hotel\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Business\Models\Business;
use Modules\Hotel\Models\HotelRoom;
use Modules\Hotel\Models\HotelRoomProblem;

/** Broken things in rooms. A problem does not block a room; marking the room out of order does. */
class HotelRoomProblemService
{
    /** Fixed problems for an older app, which does not know about pages. */
    public const FIXED_SHOWN = 100;

    public function __construct(private readonly HotelRoomService $rooms) {}

    /** The oldest open problem is first: it waits longest. @return Collection<int, HotelRoomProblem> */
    public function open(Business $business): Collection
    {
        return HotelRoomProblem::with('room')->where('business_id', $business->id)->whereNull('fixed_at')->orderBy('id')->get();
    }

    /** The last fixed one is first. */
    public function fixed(Business $business): Builder
    {
        return HotelRoomProblem::with('room')->where('business_id', $business->id)->whereNotNull('fixed_at')
            ->orderByDesc('fixed_at')->orderByDesc('id');
    }

    public function report(Business $business, int $roomId, string $note, bool $outOfOrder, string $today, ?string $by, ?int $stayId = null): void
    {
        DB::transaction(function () use ($business, $roomId, $note, $outOfOrder, $today, $by, $stayId): void {
            $room = HotelRoom::where('business_id', $business->id)->lockForUpdate()->findOrFail($roomId);
            HotelRoomProblem::create(['business_id' => $business->id, 'room_id' => $room->id, 'room_name' => $room->name, 'note' => $note, 'reported_by' => $by]
                + ($stayId ? ['stay_id' => $stayId] : []));
            if ($outOfOrder) {
                $this->rooms->setCondition($room, 'out_of_order', $today, $by); // refused when a guest is in the room
            }
        });
    }

    /** @param string|null $condition what the room is now; needed only when it is out of order */
    public function fix(Business $business, int $id, ?string $condition, ?string $fixNote, string $today, ?string $by): void
    {
        DB::transaction(function () use ($business, $id, $condition, $fixNote, $today, $by): void {
            $problem = $this->find($business, $id);
            if ($problem->fixed_at) {
                $this->fail('This problem is fixed already.');
            }
            $room = $problem->room_id ? HotelRoom::lockForUpdate()->find($problem->room_id) : null;
            if ($room?->condition === 'out_of_order') {
                if ($condition === null) {
                    $this->fail('This room is out of order now. Choose what the room is after the fix.');
                }
                if ($condition !== 'out_of_order') {
                    $this->rooms->setCondition($room, $condition, $today, $by);
                }
            }
            $problem->update(['fixed_at' => now(), 'fixed_by' => $by, 'fix_note' => $fixNote]);
        });
    }

    /** It is broken again, or Fixed was clicked by mistake. The room stays as it is. */
    public function reopen(Business $business, int $id): void
    {
        DB::transaction(fn () => $this->find($business, $id)->update(['fixed_at' => null, 'fixed_by' => null, 'fix_note' => null]));
    }

    private function find(Business $business, int $id): HotelRoomProblem
    {
        return HotelRoomProblem::where('business_id', $business->id)->lockForUpdate()->findOrFail($id);
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['problem' => $message]);
    }
}
