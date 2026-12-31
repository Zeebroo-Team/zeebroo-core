<?php

namespace Modules\Hotel\Services;

use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Business\Models\Business;
use Modules\Business\Models\BusinessMember;
use Modules\Hotel\Models\HotelBooking;
use Modules\Hotel\Models\HotelCleaning;
use Modules\Hotel\Models\HotelRoom;
use Modules\Hotel\Models\HotelRoomProblem;
use Modules\Hotel\Models\HotelStay;
use Modules\HRManagement\Models\Employee;

/**
 * Which rooms to clean today, and who does it. $today is the hotel's own date (Y-m-d).
 *
 * The room itself says if it is dirty (hotel_rooms.condition). A line in hotel_cleanings is only
 * made when somebody gets the room, starts, or finishes. Nothing here blocks the front desk.
 */
class HotelHousekeepingService
{
    private const KEY = 'hotel.housekeeping';

    // ── The list ────────────────────────────────────────────────────────────

    /** No guest names and no prices: cleaners see this. @return list<array<string, mixed>> */
    public function rooms(Business $business, string $today): array
    {
        $rooms = $this->all($business);
        $open = HotelCleaning::where('business_id', $business->id)->openOn($today)->orderBy('id')->get()->keyBy('room_id');
        $done = HotelCleaning::where('business_id', $business->id)->doneOn($today)->orderBy('done_at')->orderBy('id')->get()->keyBy('room_id');
        $daily = $this->dailyIsOn($business);
        $short = $this->shortTypes($business, $rooms, $today);
        $left = $this->lastCheckOuts($rooms);
        $problems = HotelRoomProblem::where('business_id', $business->id)->whereNull('fixed_at')->orderBy('id')->get()->groupBy('room_id');

        $list = [];
        foreach ($rooms as $room) {
            $stay = $room->activeStay;
            $last = $done->get($room->id);
            [$group, $reason] = match (true) {
                $room->condition === 'out_of_order'                     => [null, ''],
                $room->condition === 'dirty' && $stay !== null          => ['to_clean', 'Guest in the room'],
                $room->condition === 'dirty' && isset($short[$room->room_type_id]) => ['first', 'Guest arriving today'],
                $room->condition === 'dirty'                            => ['to_clean', isset($left[$room->id]) ? ($left[$room->id] === $today ? 'Checked out today' : 'Checked out') : 'Needs cleaning'],
                $daily && ! $last && $this->staysAnotherNight($room, $today) => ['daily', 'Guest stays another night'],
                $last !== null                                          => ['done', $last->kind === HotelCleaning::DAILY ? 'Daily clean' : 'Room cleaned'],
                default                                                 => [null, ''],
            };
            if ($group === null) {
                continue;
            }
            $line = $group === 'done' ? $last : $open->get($room->id);
            $list[] = [
                'id'          => (int) $room->id,
                'name'        => $room->name,
                'floor'       => $room->floor,
                'type_name'   => $room->roomType?->name,
                'group'       => $group,
                'reason'      => $reason,
                'is_occupied' => $stay !== null,
                'staff'       => $line?->staff_name,
                'started_at'  => $line?->started_at?->toIso8601String(),
                'done_at'     => $line?->done_at?->toIso8601String(),
                'problems'    => ($problems[$room->id] ?? collect())->pluck('note')->all(), // open ones
            ];
        }

        return $list;
    }

    public function openProblems(Business $business): int
    {
        return HotelRoomProblem::where('business_id', $business->id)->whereNull('fixed_at')->count();
    }

    /** Names to choose from: employees, the team, the owner, and names that were typed before. @return list<string> */
    public function staff(Business $business): array
    {
        $members = BusinessMember::with('user')->where('business_id', $business->id)->where('status', 'active')->get()
            ->reject(fn (BusinessMember $m) => $m->isDeactivated())->map(fn (BusinessMember $m) => $m->user?->name);

        return Employee::where('business_id', $business->id)->pluck('full_name')
            ->concat($members)
            ->push(User::find($business->user_id)?->name)
            ->concat(HotelCleaning::where('business_id', $business->id)->whereNotNull('staff_name')->distinct()->pluck('staff_name'))
            ->map(fn (?string $n) => mb_substr(trim((string) $n), 0, 120))->filter()
            ->unique(fn (string $n) => mb_strtolower($n))
            ->sort(SORT_NATURAL | SORT_FLAG_CASE)->values()->all();
    }

    /** Who is cleaning right now, for the front desk. @return array<int, string> room id => name */
    public function busyRooms(int $businessId, string $today): array
    {
        return HotelCleaning::where('business_id', $businessId)->openOn($today)->whereNotNull('started_at')->whereNotNull('room_id')
            ->get()->mapWithKeys(fn (HotelCleaning $c) => [$c->room_id => (string) $c->staff_name])->all();
    }

    // ── Actions ─────────────────────────────────────────────────────────────

    /** @param list<int> $roomIds rooms that were cleaned meanwhile are left out. $staff null: nobody */
    public function assign(Business $business, array $roomIds, ?string $staff, string $today): void
    {
        DB::transaction(function () use ($business, $roomIds, $staff, $today): void {
            $rooms = $this->all($business, $roomIds)->filter(fn (HotelRoom $r) => $this->hasWork($business, $r, $today));
            if ($rooms->isEmpty()) {
                $this->fail(count($roomIds) === 1 ? 'This room does not need cleaning any more.' : 'These rooms do not need cleaning any more.');
            }
            foreach ($rooms as $room) {
                $line = $this->line($room, $today);
                if ($staff === null && ! $line->exists) {
                    continue;
                }
                if ($line->staff_name !== $staff) {
                    $line->started_at = null; // somebody else has to start
                }
                $line->fill(['staff_name' => $staff])->save();
            }
        });
    }

    /** A room that nobody has goes to the person who starts. */
    public function start(Business $business, int $roomId, string $today, ?string $by): void
    {
        $this->onRoom($business, $roomId, function (HotelRoom $room) use ($business, $today, $by): void {
            if (! $this->hasWork($business, $room, $today)) {
                $this->fail('This room does not need cleaning any more.');
            }
            $line = $this->line($room, $today);
            if ($line->started_at) {
                $this->fail(($line->staff_name ?: 'Somebody').' is already cleaning this room.');
            }
            $line->fill(['staff_name' => $line->staff_name ?? $by, 'started_at' => now()])->save();
        });
    }

    public function finish(Business $business, int $roomId, string $today, ?string $by): void
    {
        $this->onRoom($business, $roomId, function (HotelRoom $room) use ($business, $today, $by): void {
            if ($room->condition === 'out_of_order') {
                $this->fail('This room is out of order now.');
            }
            if ($this->hasWork($business, $room, $today)) { // else it was done on another device
                $this->markClean($room, $today, $by);
            }
        });
    }

    /** Clean was clicked by mistake. */
    public function undo(Business $business, int $roomId, string $today): void
    {
        $this->onRoom($business, $roomId, function (HotelRoom $room) use ($today): void {
            $line = HotelCleaning::where('room_id', $room->id)->doneOn($today)->latest('done_at')->latest('id')->first();
            if (! $line || $room->condition !== 'clean') {
                $this->fail('This room was changed meanwhile.');
            }
            if ($line->kind === HotelCleaning::DIRTY) {
                if ($room->activeStay?->arrived_on->format('Y-m-d') === $today) { // came after the cleaning
                    $this->fail('A guest is in this room now, so this cannot be undone.');
                }
                $room->update(['condition' => 'dirty']);
            }
            $line->update(['done_at' => null, 'done_by' => null]);
        });
    }

    /**
     * The room is clean: finish its open line, or write one, so the front desk's own click is in
     * the history too. Call inside a transaction with the room locked.
     */
    public function markClean(HotelRoom $room, string $today, ?string $by): void
    {
        $line = $this->line($room, $today);
        $line->fill(['staff_name' => $line->staff_name ?? $by, 'day' => $today, 'done_at' => now(), 'done_by' => $by])->save();
        $room->update(['condition' => 'clean']);
    }

    /** The room cannot be used, so nobody has to clean it now. */
    public function drop(HotelRoom $room): void
    {
        HotelCleaning::where('room_id', $room->id)->whereNull('done_at')->delete();
    }

    // ── Settings ────────────────────────────────────────────────────────────

    /** Cleaning every day while the guest stays. Some hotels only clean when the guest asks. */
    public function dailyIsOn(Business $business): bool
    {
        $saved = $business->getSetting(self::KEY, []);

        return (bool) (is_array($saved) ? $saved['daily'] ?? true : true);
    }

    public function setDaily(Business $business, bool $on): void
    {
        $business->setSetting(self::KEY, ['daily' => $on]);
    }

    // ── Shared ──────────────────────────────────────────────────────────────

    /** @param list<int>|null $ids @return Collection<int, HotelRoom> */
    private function all(Business $business, ?array $ids = null): Collection
    {
        return HotelRoom::with('activeStay.booking', 'roomType')->where('business_id', $business->id)
            ->when($ids !== null, fn ($q) => $q->whereIn('id', $ids)->lockForUpdate())->get()
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values();
    }

    private function onRoom(Business $business, int $roomId, \Closure $change): void
    {
        DB::transaction(fn () => $change($this->all($business, [$roomId])->first() ?? abort(404)));
    }

    private function hasWork(Business $business, HotelRoom $room, string $today): bool
    {
        return $room->condition === 'dirty' || ($room->condition === 'clean' && $this->dailyIsOn($business) && $this->staysAnotherNight($room, $today)
            && ! HotelCleaning::where('room_id', $room->id)->doneOn($today)->exists());
    }

    /** The guest slept here last night and stays tonight too. */
    private function staysAnotherNight(HotelRoom $room, string $today): bool
    {
        $stay = $room->activeStay;

        return $stay !== null && $stay->arrived_on->format('Y-m-d') < $today && $stay->booking->check_out->format('Y-m-d') > $today;
    }

    /** The open line of a room, or a new one that is not saved yet. */
    private function line(HotelRoom $room, string $today): HotelCleaning
    {
        $line = HotelCleaning::where('room_id', $room->id)->openOn($today)->latest('id')->first()
            ?? new HotelCleaning(['business_id' => $room->business_id, 'room_id' => $room->id]);
        if (! $line->exists) {
            $this->drop($room); // a daily clean of another day that nobody did
        }

        // A guest can check out after the daily clean was given to somebody: the room stays with that person
        return $line->fill(['room_name' => $room->name, 'kind' => $room->condition === 'dirty' ? HotelCleaning::DIRTY : HotelCleaning::DAILY, 'day' => $today]);
    }

    /** Room types with more guests arriving today than clean, empty rooms. @return array<int, true> */
    private function shortTypes(Business $business, Collection $rooms, string $today): array
    {
        $needed = [];
        $arrivals = HotelBooking::with('lines')->where('business_id', $business->id)->where('status', 'confirmed')
            ->whereDate('check_in', '<=', $today)->whereDate('check_out', '>', $today)->get();
        foreach ($arrivals->flatMap->lines as $line) {
            $needed[(int) $line->room_type_id] = ($needed[(int) $line->room_type_id] ?? 0) + $line->rooms;
        }
        $ready = $rooms->filter(fn (HotelRoom $r) => $r->condition === 'clean' && ! $r->activeStay)->countBy(fn (HotelRoom $r) => (int) $r->room_type_id);

        return array_fill_keys(array_keys(array_filter($needed, fn (int $n, int $type) => $n > ($ready[$type] ?? 0), ARRAY_FILTER_USE_BOTH)), true);
    }

    /** Dirty rooms that were left by a guest since they were last cleaned. @return array<int, string> room id => date */
    private function lastCheckOuts(Collection $rooms): array
    {
        $ids = $rooms->where('condition', 'dirty')->pluck('id');
        $left = HotelStay::whereIn('room_id', $ids)->whereNotNull('left_on')->groupBy('room_id')->selectRaw('room_id, max(left_on) as last_day')->pluck('last_day', 'room_id');
        $cleaned = HotelCleaning::whereIn('room_id', $ids)->where('kind', HotelCleaning::DIRTY)->whereNotNull('done_at')->groupBy('room_id')->selectRaw('room_id, max(day) as last_day')->pluck('last_day', 'room_id');

        return $left->map(fn (string $d) => substr($d, 0, 10))->filter(fn (string $d, int $id) => $d > substr((string) ($cleaned[$id] ?? ''), 0, 10))->all();
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['room' => $message]);
    }
}
