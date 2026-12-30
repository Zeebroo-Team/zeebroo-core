<?php

namespace Modules\Hotel\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Business\Models\Business;
use Modules\Hotel\Models\HotelBooking;

/** Extra charges and the discount on a guest's bill. Every change is kept in the bill history. */
class HotelBillService
{
    /** @param array{name: string, price: float|string, quantity: float|string, stay_id?: ?int} $data */
    public function addCharge(Business $business, int $bookingId, array $data, string $today, ?string $by): HotelBooking
    {
        return $this->locked($business, $bookingId, function (HotelBooking $booking) use ($data, $today, $by): void {
            // One room: the charge is for that room. More rooms: the chosen one, or the whole booking
            $stay = $booking->stays->count() === 1 ? $booking->stays->first() : null;
            if (! $stay && ! empty($data['stay_id'])) {
                $stay = $booking->stays->firstWhere('id', (int) $data['stay_id'])
                    ?? $this->fail('stay_id', 'This room is not part of the booking any more. Choose another room.');
            }
            $charge = $booking->charges()->create([
                'name'       => $data['name'],
                'price'      => $data['price'],
                'quantity'   => $data['quantity'],
                'total'      => round((float) $data['price'] * (float) $data['quantity'], 2),
                'room_name'  => $stay?->room_name,
                'charged_on' => $today,
            ]);
            $this->log($booking, "Added {$charge->name}: ".$this->money($charge->total), null, $by);
        });
    }

    public function removeCharge(Business $business, int $bookingId, int $chargeId, string $reason, ?string $by): HotelBooking
    {
        return $this->locked($business, $bookingId, function (HotelBooking $booking) use ($chargeId, $reason, $by): void {
            $charge = $booking->charges->firstWhere('id', $chargeId)
                ?? $this->fail('charge', 'This charge was already removed.');
            $charge->delete();
            $this->log($booking, "Removed {$charge->name}: ".$this->money($charge->total), $reason, $by);
        });
    }

    /** @param array{type: string, value: float|string, reason: string} $data */
    public function setDiscount(Business $business, int $bookingId, array $data, ?string $by): HotelBooking
    {
        return $this->locked($business, $bookingId, function (HotelBooking $booking) use ($data, $by): void {
            $value = round((float) $data['value'], 2);
            $percent = $data['type'] === 'percent';
            if ($percent && $value > 100) {
                $this->fail('value', 'The discount cannot be more than 100%.');
            }
            if (! $percent && $value > $booking->bill()['subtotal']) {
                $this->fail('value', 'The discount cannot be more than the bill.');
            }
            $booking->update(['discount_type' => $data['type'], 'discount_value' => $value, 'discount_reason' => $data['reason'], 'discount_by' => $by]);
            $this->log($booking, 'Discount: '.($percent ? rtrim(rtrim(number_format($value, 2), '0'), '.').'%' : $this->money($value)), $data['reason'], $by);
        });
    }

    public function removeDiscount(Business $business, int $bookingId, ?string $by): HotelBooking
    {
        return $this->locked($business, $bookingId, function (HotelBooking $booking) use ($by): void {
            if (! $booking->discount_type) {
                return; // removed on another PC already
            }
            $booking->update(['discount_type' => null, 'discount_value' => 0, 'discount_reason' => null, 'discount_by' => null]);
            $this->log($booking, 'Discount removed', null, $by);
        });
    }

    /** Change a bill that is still open, one change at a time per hotel. */
    private function locked(Business $business, int $bookingId, \Closure $change): HotelBooking
    {
        return DB::transaction(function () use ($business, $bookingId, $change): HotelBooking {
            Business::whereKey($business->id)->lockForUpdate()->first();
            $booking = HotelBooking::with(HotelBooking::PARTS)->where('business_id', $business->id)->findOrFail($bookingId);
            if (! $booking->billIsOpen()) {
                $this->fail('status', $booking->status === 'checked_out'
                    ? 'This guest is checked out. The bill cannot change any more.'
                    : 'This booking is closed. The bill cannot change.');
            }
            $change($booking);

            return $booking->load(HotelBooking::PARTS);
        });
    }

    private function log(HotelBooking $booking, string $text, ?string $reason, ?string $by): void
    {
        $booking->billEvents()->create(['text' => $text, 'reason' => $reason, 'user_name' => $by]);
    }

    private function money(float|string $amount): string
    {
        return number_format((float) $amount, 2);
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
