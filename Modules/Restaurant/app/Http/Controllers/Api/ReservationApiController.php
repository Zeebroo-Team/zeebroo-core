<?php

namespace Modules\Restaurant\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Modules\Business\Models\Business;
use Modules\Restaurant\Http\Controllers\Concerns\PagesLists;
use Modules\Restaurant\Http\Controllers\Concerns\ResolvesRestaurantBusiness;
use Modules\Restaurant\Models\Reservation;
use Modules\Restaurant\Models\RestaurantTable;
use Modules\Restaurant\Services\ReservationService;
use Modules\Restaurant\Services\TableStatusService;

class ReservationApiController extends Controller
{
    use PagesLists, ResolvesRestaurantBusiness;

    public function __construct(private readonly ReservationService $reservations, private readonly TableStatusService $tables) {}

    private function resolveBusiness(Request $request): Business|JsonResponse
    {
        $b = $this->requireBusiness($request);

        return $b instanceof Business ? $b : response()->json(['error' => 'Business not found'], 404);
    }

    public function index(Request $request): JsonResponse
    {
        $business = $this->resolveBusiness($request);
        if ($business instanceof JsonResponse) return $business;

        $filters = $request->validate([
            'q'      => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:all,' . implode(',', Reservation::STATUSES)],
            'range'  => ['nullable', 'in:today,upcoming,all'],
            'today'  => ['nullable', 'date_format:Y-m-d'],
        ]);

        $counts = [];
        $page   = $this->pageOf($request, 30, function (int $size, ?int $page) use ($business, $filters, &$counts) {
            $result = $this->reservations->search($business, $filters, $size, $page);
            $counts = $result['status_counts'];

            return $result['page'];
        });

        return response()->json([
            'data'          => collect($page->items())->map(fn (Reservation $r) => $this->format($r))->values(),
            'meta'          => $this->pageMeta($page),
            'status_counts' => (object) $counts,
        ]);
    }

    /** Tables and the bookings waiting for them, read often by the POS and the table screen. */
    public function board(Request $request): JsonResponse
    {
        $business = $this->resolveBusiness($request);
        if ($business instanceof JsonResponse) return $business;

        $today = $request->validate(['today' => ['required', 'date_format:Y-m-d']])['today'];

        return response()->json(['data' => [
            'tables'   => RestaurantTable::where('business_id', $business->id)->get(['id', 'status'])
                ->map(fn (RestaurantTable $t) => ['id' => (int) $t->id, 'status' => $t->status])->all(),
            'bookings' => $this->formatAll($this->reservations->waiting($business, $today)),
        ]]);
    }

    public function store(Request $request): JsonResponse
    {
        $business = $this->resolveBusiness($request);
        if ($business instanceof JsonResponse) return $business;

        $data = $request->validate($this->reservations->rules($business));
        $data['status']           = 'pending';
        $data['duration_minutes'] = $data['duration_minutes'] ?? Reservation::DEFAULT_DURATION;

        if ($clash = $this->clashResponse($request, $business, $data)) return $clash;

        $reservation = $this->reservations->create($business, $data);

        return response()->json(['data' => $this->format($reservation->load('table'))], 201);
    }

    public function update(Request $request, Reservation $reservation): JsonResponse
    {
        $business = $this->resolveBusiness($request);
        if ($business instanceof JsonResponse) return $business;
        if (! $this->owns($business, $reservation)) return $this->notFound();

        $data = $request->validate($this->reservations->rules($business, true));
        $data['duration_minutes'] = $data['duration_minutes'] ?? Reservation::DEFAULT_DURATION;

        if ($clash = $this->clashResponse($request, $business, $data, $reservation)) return $clash;

        $this->reservations->update($reservation, $data);

        return response()->json(['data' => $this->format($reservation->fresh('table'))]);
    }

    public function updateStatus(Request $request, Reservation $reservation): JsonResponse
    {
        $business = $this->resolveBusiness($request);
        if ($business instanceof JsonResponse) return $business;
        if (! $this->owns($business, $reservation)) return $this->notFound();

        $data = $request->validate([
            'status'      => ['required', 'in:' . implode(',', Reservation::STATUSES)],
            // Seating: say so first when another bill is still open on the table
            'check_table' => ['nullable', 'boolean'],
        ]);
        $status = $data['status'];

        // POS staff may seat guests or say they did not come; the rest is for who manages bookings.
        if (! in_array($status, ['seated', 'no_show'], true)) {
            $this->abortUnlessPerm($request, $business, 'rst_floor');
        }
        if ($status === 'seated' && ($data['check_table'] ?? false) && $reservation->status !== 'seated'
            && $reservation->table_id && $this->tables->hasUnpaidOrder((int) $reservation->table_id)) {
            return response()->json(['code' => 'table_busy', 'message' => 'This table still has an unpaid order.'], 409);
        }

        $this->reservations->changeStatus($reservation, $status);

        return response()->json(['data' => $this->format($reservation->fresh('table'))]);
    }

    public function destroy(Request $request, Reservation $reservation): JsonResponse
    {
        $business = $this->resolveBusiness($request);
        if ($business instanceof JsonResponse) return $business;
        if (! $this->owns($business, $reservation)) return $this->notFound();

        $this->reservations->delete($reservation);

        return response()->json(['success' => true]);
    }

    /** 409 with the clashing bookings, unless staff already chose to save anyway (allow_overlap). */
    private function clashResponse(Request $request, Business $business, array $data, ?Reservation $ignore = null): ?JsonResponse
    {
        if ($request->boolean('allow_overlap')) return null;

        $clashes = $this->reservations->overlapping($business, $data, $ignore);
        if ($clashes->isEmpty()) return null;

        return response()->json([
            'code'      => 'table_booked',
            'message'   => 'This table is already booked at that time.',
            'conflicts' => $this->formatAll($clashes),
        ], 409);
    }

    private function owns(Business $business, Reservation $reservation): bool
    {
        return (int) $reservation->business_id === (int) $business->id;
    }

    private function notFound(): JsonResponse
    {
        return response()->json(['error' => 'Not found', 'message' => 'Reservation not found.'], 404);
    }

    private function formatAll(Collection $rows): array
    {
        return $rows->map(fn (Reservation $r) => $this->format($r))->values()->all();
    }

    private function format(Reservation $r): array
    {
        return [
            'id'               => (int) $r->id,
            'customer_name'    => $r->customer_name,
            'customer_phone'   => $r->customer_phone,
            'customer_email'   => $r->customer_email,
            'party_size'       => (int) $r->party_size,
            'table'            => $r->table ? ['id' => (int) $r->table->id, 'name' => $r->table->name] : null,
            // The restaurant's own clock time, with no timezone, so no client shifts it
            'reserved_at'      => $r->reserved_at->format('Y-m-d\TH:i'),
            'duration_minutes' => (int) $r->duration_minutes,
            'status'           => $r->status,
            'status_label'     => Reservation::label($r->status),
            'status_color'     => $r->statusColor(),
            'notes'            => $r->notes,
        ];
    }
}
