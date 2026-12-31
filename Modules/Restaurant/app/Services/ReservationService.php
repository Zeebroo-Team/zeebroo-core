<?php

namespace Modules\Restaurant\Services;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Modules\Business\Models\Business;
use Modules\Developers\Support\BusinessEvent;
use Modules\Restaurant\Models\Reservation;

class ReservationService
{
    public function __construct(private readonly TableStatusService $tables) {}

    public function listForBusiness(Business $business, string $status = 'all', string $date = ''): LengthAwarePaginator
    {
        $query = Reservation::where('business_id', $business->id)->with('table');

        if ($status !== 'all') {
            $query->where('status', $status);
        }

        if ($date !== '') {
            $query->whereDate('reserved_at', $date);
        }

        return $query->orderBy('reserved_at')->paginate(30);
    }

    /**
     * Desktop list: search text, status and date range, with a count per status
     * for the same search and range.
     *
     * `today` is the date on the user's PC. Booking times are stored as the
     * restaurant's clock time, so the server's own (UTC) date can be a day off.
     *
     * @return array{page: LengthAwarePaginator, status_counts: array<string, int>}
     */
    public function search(Business $business, array $filters, int $perPage = 30, ?int $pageNo = null): array
    {
        $q      = trim((string) ($filters['q'] ?? ''));
        $status = $filters['status'] ?? 'all';
        $range  = $filters['range'] ?? 'all';
        $today  = Carbon::parse($filters['today'] ?? now()->toDateString())->startOfDay();

        $query = Reservation::where('business_id', $business->id);

        if ($range !== 'all') {
            $query->where('reserved_at', '>=', $today);
        }
        if ($range === 'today') {
            $query->where('reserved_at', '<', $today->copy()->addDay());
        }
        if ($q !== '') {
            $like = '%' . $q . '%';
            $query->where(fn ($w) => $w
                ->where('customer_name', 'like', $like)
                ->orWhere('customer_phone', 'like', $like)
                ->orWhere('customer_email', 'like', $like)
                ->orWhereHas('table', fn ($t) => $t->where('name', 'like', $like)));
        }

        $counts = (clone $query)->selectRaw('status, count(*) as cnt')->groupBy('status')
            ->pluck('cnt', 'status')->map(fn ($n) => (int) $n)->all();

        if ($status !== 'all') {
            $query->where('status', $status);
        }

        // Next booking first, except the full history, which starts with the newest
        $page = $query->with('table')
            ->orderBy('reserved_at', $range === 'all' ? 'desc' : 'asc')
            ->orderBy('id')
            ->paginate($perPage, ['*'], 'page', $pageNo);

        return ['page' => $page, 'status_counts' => $counts];
    }

    /**
     * Bookings that can still turn a table "reserved": not seated yet, from
     * yesterday (past midnight) to tomorrow. The desktop app decides on its own
     * clock which of them hold a table now, so it keeps working offline.
     *
     * @return Collection<int, Reservation>
     */
    public function waiting(Business $business, string $today): Collection
    {
        $day = Carbon::parse($today)->startOfDay();

        return Reservation::where('business_id', $business->id)
            ->whereNotNull('table_id')
            ->whereIn('status', ['pending', 'confirmed'])
            ->where('reserved_at', '>=', $day->copy()->subMinutes(Reservation::MAX_DURATION))
            ->where('reserved_at', '<', $day->copy()->addDays(2))
            ->with('table')
            ->orderBy('reserved_at')
            ->get()
            ->toBase();
    }

    /** Validation shared by the web form and the API. The table must belong to this business. */
    public function rules(Business $business, bool $withStatus = false): array
    {
        $rules = [
            'customer_name'    => ['required', 'string', 'max:255'],
            'customer_phone'   => ['nullable', 'string', 'max:30'],
            'customer_email'   => ['nullable', 'email', 'max:255'],
            'party_size'       => ['required', 'integer', 'min:1', 'max:500'],
            'table_id'         => ['nullable', 'integer', Rule::exists('restaurant_tables', 'id')->where('business_id', $business->id)],
            'reserved_at'      => ['required', 'date'],
            'duration_minutes' => ['nullable', 'integer', 'min:15', 'max:' . Reservation::MAX_DURATION],
            'notes'            => ['nullable', 'string', 'max:1000'],
        ];

        return $withStatus ? $rules + ['status' => ['required', Rule::in(Reservation::STATUSES)]] : $rules;
    }

    /**
     * Other active bookings that hold the same table during this one.
     * Back-to-back bookings (one ends as the next starts) do not clash.
     *
     * @return Collection<int, Reservation>
     */
    public function overlapping(Business $business, array $data, ?Reservation $ignore = null): Collection
    {
        if (empty($data['table_id']) || ! in_array($data['status'] ?? 'pending', Reservation::ACTIVE_STATUSES, true)) {
            return collect();
        }

        $start = Carbon::parse($data['reserved_at']);
        $end   = $start->copy()->addMinutes((int) ($data['duration_minutes'] ?? Reservation::DEFAULT_DURATION));

        return Reservation::where('business_id', $business->id)
            ->where('table_id', $data['table_id'])
            ->whereIn('status', Reservation::ACTIVE_STATUSES)
            ->when($ignore, fn ($w) => $w->whereKeyNot($ignore->id))
            ->where('reserved_at', '<', $end)
            ->where('reserved_at', '>', $start->copy()->subMinutes(Reservation::MAX_DURATION))
            ->with('table')
            ->orderBy('reserved_at')
            ->get()
            ->filter(fn (Reservation $r) => $r->reserved_at->copy()->addMinutes($r->duration_minutes)->gt($start))
            ->values()
            ->toBase();
    }

    public function create(Business $business, array $data): Reservation
    {
        $reservation = Reservation::create(['business_id' => $business->id] + $data);
        $this->fireReservation('restaurant.reservation.created', $reservation);

        return $reservation;
    }

    public function update(Reservation $reservation, array $data): void
    {
        $this->save($reservation, $data);
    }

    public function changeStatus(Reservation $reservation, string $status): void
    {
        $this->save($reservation, ['status' => $status]);
        $this->fireReservation('restaurant.reservation.status', $reservation->fresh() ?? $reservation);
    }

    /** Seated guests occupy their table; moving them, or finishing the booking, gives it back. */
    private function save(Reservation $reservation, array $data): void
    {
        DB::transaction(function () use ($reservation, $data) {
            $before = $this->heldTable($reservation);
            $reservation->update($data);
            $after = $this->heldTable($reservation);
            if ($before === $after) {
                return;
            }
            if ($before) {
                $this->tables->release($before);
            }
            if ($after) {
                $this->tables->occupy($after);
            }
        });
    }

    private function heldTable(Reservation $reservation): ?int
    {
        return $reservation->status === 'seated' && $reservation->table_id ? (int) $reservation->table_id : null;
    }

    public function delete(Reservation $reservation): void
    {
        $held = $this->heldTable($reservation);
        $reservation->delete();
        if ($held) {
            $this->tables->release($held);
        }
    }

    /** restaurant.reservation.* webhook / automation events. */
    private function fireReservation(string $event, Reservation $reservation): void
    {
        BusinessEvent::fireFor($event, (int) $reservation->business_id, [
            'reservation' => [
                'id'               => $reservation->id,
                'table_id'         => $reservation->table_id,
                'customer_name'    => $reservation->customer_name,
                'customer_phone'   => $reservation->customer_phone,
                'customer_email'   => $reservation->customer_email,
                'party_size'       => (int) $reservation->party_size,
                'reserved_at'      => $reservation->reserved_at?->toIso8601String(),
                'duration_minutes' => (int) $reservation->duration_minutes,
                'status'           => $reservation->status,
            ],
        ]);
    }
}
