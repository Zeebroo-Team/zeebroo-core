<?php

namespace Modules\Restaurant\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Modules\Business\Models\Business;
use Modules\Restaurant\Http\Controllers\Concerns\ResolvesRestaurantBusiness;
use Modules\Restaurant\Models\Reservation;
use Modules\Restaurant\Models\RestaurantTable;
use Modules\Restaurant\Services\ReservationService;

class ReservationController extends Controller
{
    use ResolvesRestaurantBusiness;

    public function __construct(private readonly ReservationService $reservations) {}

    public function index(Request $request): \Illuminate\View\View|RedirectResponse
    {
        $business = $this->requireBusiness($request);
        if ($business instanceof RedirectResponse) return $business;

        $status = (string) $request->query('status', 'all');
        $date   = (string) $request->query('date', '');

        $todayDate    = now()->toDateString();
        $statusCounts = Reservation::where('business_id', $business->id)
            ->whereDate('reserved_at', $todayDate)
            ->selectRaw('status, count(*) as cnt')
            ->groupBy('status')
            ->pluck('cnt', 'status');

        return view('restaurant::reservations.index', [
            'business'     => $business,
            'reservations' => $this->reservations->listForBusiness($business, $status, $date),
            'tables'       => RestaurantTable::where('business_id', $business->id)->where('status', '!=', 'inactive')->orderBy('name')->get(),
            'status'       => $status,
            'date'         => $date,
            'statusCounts' => $statusCounts,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $business = $this->requireBusiness($request);
        if ($business instanceof RedirectResponse) return $business;

        $data = $request->validate($this->reservations->rules($business));

        $data['status']           = 'pending';
        $data['duration_minutes'] = $data['duration_minutes'] ?? Reservation::DEFAULT_DURATION;

        $clash = $this->clashNote($business, $data);
        $this->reservations->create($business, $data);

        return redirect()->route('restaurant.reservations.index')->with('status', 'Reservation created.' . $clash);
    }

    /** Added to the saved message when the table is already booked at that time. */
    private function clashNote(Business $business, array $data, ?Reservation $ignore = null): string
    {
        $first = $this->reservations->overlapping($business, $data, $ignore)->first();

        return $first
            ? " Warning: {$first->table?->name} is also booked for {$first->customer_name} at {$first->reserved_at->format('d M Y, g:i A')}."
            : '';
    }

    public function edit(Request $request, Reservation $reservation): \Illuminate\View\View|RedirectResponse
    {
        $business = $this->requireBusiness($request);
        if ($business instanceof RedirectResponse) return $business;
        abort_unless((int) $reservation->business_id === (int) $business->id, 404);

        return view('restaurant::reservations.edit', [
            'business'    => $business,
            'reservation' => $reservation->load('table'),
            'tables'      => RestaurantTable::where('business_id', $business->id)->where('status', '!=', 'inactive')->orderBy('name')->get(),
        ]);
    }

    public function update(Request $request, Reservation $reservation): RedirectResponse
    {
        $business = $this->requireBusiness($request);
        if ($business instanceof RedirectResponse) return $business;
        abort_unless((int) $reservation->business_id === (int) $business->id, 404);

        $data = $request->validate($this->reservations->rules($business, true));

        $data['duration_minutes'] = $data['duration_minutes'] ?? Reservation::DEFAULT_DURATION;

        $clash = $this->clashNote($business, $data, $reservation);
        $this->reservations->update($reservation, $data);

        return redirect()->route('restaurant.reservations.index')->with('status', 'Reservation updated.' . $clash);
    }

    public function quickStatus(Request $request, Reservation $reservation): RedirectResponse
    {
        $business = $this->requireBusiness($request);
        if ($business instanceof RedirectResponse) return $business;
        abort_unless((int) $reservation->business_id === (int) $business->id, 404);

        $newStatus = $request->validate(['status' => ['required', 'in:' . implode(',', Reservation::STATUSES)]])['status'];
        $this->reservations->changeStatus($reservation, $newStatus);

        return back()->with('status', 'Reservation marked as ' . Reservation::label($newStatus) . '.');
    }

    public function destroy(Request $request, Reservation $reservation): RedirectResponse
    {
        $business = $this->requireBusiness($request);
        if ($business instanceof RedirectResponse) return $business;
        abort_unless((int) $reservation->business_id === (int) $business->id, 404);

        $this->reservations->delete($reservation);

        return redirect()->route('restaurant.reservations.index')->with('status', 'Reservation deleted.');
    }
}
