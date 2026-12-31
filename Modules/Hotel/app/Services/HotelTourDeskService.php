<?php

namespace Modules\Hotel\Services;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Business\Models\Business;
use Modules\Hotel\Models\HotelBooking;
use Modules\Hotel\Models\HotelTour;
use Modules\Hotel\Models\HotelTourService;

/**
 * Tours and taxis booked for guests. One that goes on the room bill changes the guest's bill, so it
 * needs an open bill and is written in the bill history. The commission counts once it is done.
 */
class HotelTourDeskService
{
    private const DETAILS = ['service_date', 'service_time', 'people', 'pickup', 'driver', 'driver_phone', 'vehicle_number', 'notes', 'price', 'pay_by'];

    /** @param array<string, mixed> $data booking_id, service_id and the details */
    public function book(Business $business, array $data, ?string $by): HotelTour
    {
        return DB::transaction(function () use ($business, $data, $by): HotelTour {
            Business::whereKey($business->id)->lockForUpdate()->first();
            $booking = HotelBooking::where('business_id', $business->id)->findOrFail($data['booking_id']);
            if (! $booking->billIsOpen()) {
                $this->fail('booking_id', 'This guest has left or the booking was cancelled. Choose another guest.');
            }

            return $this->add($booking, $this->make($business, $data, $by), $by);
        });
    }

    /**
     * A tour that is not saved yet, for add(). A new room booking needs its price before the booking itself is saved.
     *
     * @param array<string, mixed> $data service_id and the details
     */
    public function make(Business $business, array $data, ?string $by): HotelTour
    {
        $service = HotelTourService::with('company')->where('business_id', $business->id)->find($data['service_id'])
            ?? $this->fail('service_id', 'This service was deleted. Go back and choose another one.');
        if ($service->company->status === 'blocked') {
            $this->fail('service_id', "{$service->company->name} is blocked, so it cannot be booked for guests. Choose another service.");
        }

        $tour = new HotelTour(Arr::only($data, self::DETAILS) + $service->only(['name', 'kind', 'charge_per', 'commission_type', 'commission_value', 'company_id'])
            + ['business_id' => $business->id, 'service_id' => $service->id, 'user_name' => $by]);
        $tour->commission = $tour->workOutCommission();

        return $tour;
    }

    /** Save a tour from make() on a booking. Call inside a transaction. */
    public function add(HotelBooking $booking, HotelTour $tour, ?string $by): HotelTour
    {
        $tour->booking()->associate($booking);
        $tour->save();
        $this->log($booking, $tour, 0, $by);

        return $tour;
    }

    /** The guest and the service stay: for another one, cancel this and book again. */
    public function change(Business $business, int $id, array $data, ?string $by): HotelTour
    {
        return $this->locked($business, $id, function (HotelTour $tour) use ($data, $by): void {
            if ($tour->status !== 'booked') {
                $this->fail('status', $tour->status === 'done' ? 'This is done already. Undo that first to change it.' : 'This was cancelled. Book it again.');
            }
            $was = $tour->onBill();
            $tour->fill(Arr::only($data, self::DETAILS));
            $tour->commission = $tour->workOutCommission();
            $this->ensureBillCanChange($tour, $was);
            $tour->save();
            $this->log($tour->booking, $tour, $was, $by);
        });
    }

    /** booked -> done, done -> booked (a mistake), or cancelled with a reason. */
    public function setStatus(Business $business, int $id, string $status, ?string $reason, string $today, ?string $by): HotelTour
    {
        return $this->locked($business, $id, function (HotelTour $tour) use ($status, $reason, $today, $by): void {
            if ($tour->status === $status) {
                return; // done on another PC already
            }
            if ($tour->status === 'cancelled') {
                $this->fail('status', 'This was cancelled. Book it again.');
            }
            if ($status === 'done' && $tour->service_date->format('Y-m-d') > $today) {
                $this->fail('status', 'This is on '.$tour->service_date->format('j M Y').'. You can mark it as done on that day.');
            }
            $was = $tour->onBill();
            $tour->fill(['status' => $status, 'cancel_reason' => $status === 'cancelled' ? $reason : null]);
            $this->ensureBillCanChange($tour, $was);
            $tour->save();
            $this->log($tour->booking, $tour, $was, $by, $reason);
        });
    }

    /** The guest is not coming, so what is still booked is cancelled too. Call inside a transaction. */
    public function cancelFor(HotelBooking $booking, string $reason, ?string $by): void
    {
        foreach (HotelTour::where('booking_id', $booking->id)->where('status', 'booked')->get() as $tour) {
            $was = $tour->onBill();
            $tour->update(['status' => 'cancelled', 'cancel_reason' => $reason]);
            $this->log($booking, $tour, $was, $by, $reason);
        }
    }

    private function ensureBillCanChange(HotelTour $tour, float $was): void
    {
        if (abs($tour->onBill() - $was) >= 0.01 && ! $tour->booking->billIsOpen()) {
            $this->fail('status', $tour->booking->status === 'checked_out'
                ? 'The guest is checked out, so the bill cannot change. Open the bill again first.'
                : 'This booking is closed, so its bill cannot change.');
        }
    }

    /** Bill history, only when the bill became different. */
    private function log(HotelBooking $booking, HotelTour $tour, float $was, ?string $by, ?string $reason = null): void
    {
        $now = $tour->onBill();
        if (abs($now - $was) < 0.01) {
            return;
        }
        $word = $was <= 0 ? 'Added' : ($now <= 0 ? 'Removed' : 'Changed');
        $booking->billEvents()->create(['text' => "$word {$tour->title()}: ".number_format($now > 0 ? $now : $was, 2), 'reason' => $reason, 'user_name' => $by]);
    }

    private function locked(Business $business, int $id, \Closure $change): HotelTour
    {
        return DB::transaction(function () use ($business, $id, $change): HotelTour {
            Business::whereKey($business->id)->lockForUpdate()->first();
            $tour = HotelTour::with('booking')->where('business_id', $business->id)->findOrFail($id);
            $change($tour);

            return $tour;
        });
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
