<?php

namespace Modules\Hotel\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Business\Models\Business;
use Modules\Hotel\Models\HotelBooking;
use Modules\Hotel\Models\HotelBookingCharge;

/** Extra charges, the discount and payments on a guest's bill. Every change is kept in the bill history. */
class HotelBillService
{
    public function __construct(private readonly HotelPaymentService $payments, private readonly HotelRestaurantService $restaurant, private readonly HotelSourceService $sources, private readonly HotelCurrencyService $currencies, private readonly HotelStockService $stock) {}

    /** @param array{name: string, price: float|string, quantity: float|string, stay_id?: ?int, item_id?: ?int} $data item_id: the item a guest asked for; without it the name decides */
    public function addCharge(Business $business, int $bookingId, array $data, string $today, ?string $by): HotelBooking
    {
        return $this->locked($business, $bookingId, function (HotelBooking $booking) use ($data, $today, $by): void {
            // One room: the charge is for that room. More rooms: the chosen one, or the whole booking
            $stay = $booking->stays->count() === 1 ? $booking->stays->first() : null;
            if (! $stay && ! empty($data['stay_id'])) {
                $stay = $booking->stays->firstWhere('id', (int) $data['stay_id'])
                    ?? $this->fail('stay_id', 'This room is not part of the booking any more. Choose another room.');
            }
            $this->saveCharge($booking, $this->makeCharge($data, $today, $stay?->room_name), $by, $data['item_id'] ?? null);
        });
    }

    /**
     * A charge that is not saved yet, for saveCharge(). A new booking needs its price before the booking itself is saved.
     *
     * @param array{name: string, price: float|string, quantity: float|string} $data
     */
    public function makeCharge(array $data, string $today, ?string $room = null): HotelBookingCharge
    {
        return new HotelBookingCharge([
            'name'       => $data['name'],
            'price'      => $data['price'],
            'quantity'   => $data['quantity'],
            'total'      => round((float) $data['price'] * (float) $data['quantity'], 2),
            'room_name'  => $room,
            'charged_on' => $today,
        ]);
    }

    /** Call inside a transaction. */
    public function saveCharge(HotelBooking $booking, HotelBookingCharge $charge, ?string $by, ?int $itemId = null): void
    {
        $booking->charges()->save($charge);
        if (in_array($booking->status, ['checked_in', 'checked_out'], true)) { // before that, check-in takes it out of the stock
            $this->stock->takeCharge($booking, $charge, $by, $itemId);
        }
        $this->log($booking, "Added {$charge->name}: ".$this->money($charge->total), null, $by);
    }

    /** @param bool $restock false: the guest used it, so it does not go back into the stock */
    public function removeCharge(Business $business, int $bookingId, int $chargeId, string $reason, ?string $by, bool $restock = true): HotelBooking
    {
        return $this->locked($business, $bookingId, function (HotelBooking $booking) use ($chargeId, $reason, $by, $restock): void {
            $charge = $booking->charges->firstWhere('id', $chargeId)
                ?? $this->fail('charge', 'This charge was already removed.');
            $charge->delete();
            if ($restock) {
                $this->stock->undoCharge($charge, $reason, $by);
            }
            $this->log($booking, "Removed {$charge->name}: ".$this->money($charge->total), $reason, $by);
        });
    }

    /** A restaurant order charged to the wrong room: it is unpaid again in the restaurant. */
    public function removeRestaurantBill(Business $business, int $bookingId, int $billId, string $reason, ?string $by): HotelBooking
    {
        return $this->locked($business, $bookingId, function (HotelBooking $booking) use ($billId, $reason, $by): void {
            $bill = $booking->restaurantBills->firstWhere('id', $billId)
                ?? $this->fail('charge', 'This restaurant order was already removed.');
            $this->restaurant->takeOff($bill);
            $this->log($booking, "Removed {$bill->title()}: ".$this->money($bill->amount), $reason, $by);
        });
    }

    /** @param array{type: string, value: float|string, reason: string} $data */
    public function setDiscount(Business $business, int $bookingId, array $data, ?string $by): HotelBooking
    {
        return $this->locked($business, $bookingId, function (HotelBooking $booking) use ($data, $by): void {
            $this->fillDiscount($booking, $data, $by);
            $booking->save();
            $this->logDiscount($booking, $by);
        });
    }

    /**
     * Check a discount and put it on the booking, without saving it. The charges must be on the booking already.
     *
     * @param array{type: string, value: float|string, reason: string} $data
     */
    public function fillDiscount(HotelBooking $booking, array $data, ?string $by): void
    {
        $value = round((float) $data['value'], 2);
        $percent = $data['type'] === 'percent';
        if ($percent && $value > 100) {
            $this->fail('value', 'The discount cannot be more than 100%.');
        }
        if (! $percent && $value > $booking->bill()['subtotal']) {
            $this->fail('value', 'The discount cannot be more than the bill.');
        }
        $booking->fill(['discount_type' => $data['type'], 'discount_value' => $value, 'discount_reason' => $data['reason'], 'discount_by' => $by]);
        if ($booking->fromWebsite() && (float) $booking->source_paid > $booking->bill()['total']) {
            $this->fail('value', 'The guest paid '.$this->money($booking->source_paid)." to {$booking->sourceName()}, so the bill cannot be less than that.");
        }
    }

    public function logDiscount(HotelBooking $booking, ?string $by): void
    {
        $value = (float) $booking->discount_value;
        $this->log($booking, 'Discount: '.($booking->discount_type === 'percent' ? rtrim(rtrim(number_format($value, 2), '0'), '.').'%' : $this->money($value)), $booking->discount_reason, $by);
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

    /** Who pays the bill: see HotelBooking::BILL_TO. */
    public function setBillTo(Business $business, int $bookingId, string $billTo, ?string $by): HotelBooking
    {
        return $this->locked($business, $bookingId, function (HotelBooking $booking) use ($billTo, $by): void {
            if (! $booking->company_id) {
                $this->fail('bill_to', 'Choose a company for this booking first.');
            }
            if ($booking->bill_to === $billTo) {
                return;
            }
            $booking->update(['bill_to' => $billTo]);
            $this->log($booking, match ($billTo) {
                'guest' => 'The guest pays everything',
                'stay'  => "{$booking->company->name} pays rooms and package",
                'all'   => "{$booking->company->name} pays everything",
            }, null, $by);
        });
    }

    /** Where the guest booked, the price there and what the website was paid. @param array<string, mixed>|null $source see HotelSourceService::set() */
    public function setSource(Business $business, int $bookingId, ?array $source, ?string $by): HotelBooking
    {
        return $this->locked($business, $bookingId, fn (HotelBooking $booking) => $this->sources->update($booking, $source, $by));
    }

    /** @param array{amount: float|string, method: string, currency?: ?string, rate?: float|string|null, note?: ?string, paid_total: float|string} $data the amount is in that currency */
    public function pay(Business $business, int $bookingId, array $data, User $user): HotelBooking
    {
        return $this->locked($business, $bookingId, function (HotelBooking $booking) use ($business, $data, $user): void {
            $this->payments->ensureSamePaid($booking, $data['paid_total']);
            $due = round($booking->guestPart() - $booking->paid(), 2);
            $payment = $this->currencies->taken($business, (float) $data['amount'], $data['currency'] ?? null, $data['rate'] ?? null, $due);
            if ($payment['amount'] > $due) {
                $this->fail('amount', 'The payment cannot be more than what is left to pay.');
            }
            $payment = $this->currencies->withChange($payment, $data, $data['method']);
            $this->payments->record($business, $booking, $user, $payment['amount'], $data['method'], $data['note'] ?? null, $payment['foreign']);
        });
    }

    /** @param array{amount: float|string, method: string, currency?: ?string, note: string, paid_total: float|string} $data */
    public function giveBack(Business $business, int $bookingId, array $data, User $user): HotelBooking
    {
        return $this->locked($business, $bookingId, function (HotelBooking $booking) use ($business, $data, $user): void {
            $this->payments->ensureSamePaid($booking, $data['paid_total']);
            $payment = $this->currencies->givenBack($booking, (float) $data['amount'], $data['currency'] ?? null);
            if ($payment['amount'] > $booking->paid()) {
                $this->fail('amount', 'You cannot give back more than the guest has paid.');
            }
            $this->payments->record($business, $booking, $user, -$payment['amount'], $data['method'], $data['note'], $payment['foreign']);
        });
    }

    /** To correct a mistake after check-out. The sale is cancelled and the payments stay on the bill. */
    public function reopen(Business $business, int $bookingId, string $reason, User $user, ?string $by): HotelBooking
    {
        return DB::transaction(function () use ($business, $bookingId, $reason, $user, $by): HotelBooking {
            Business::whereKey($business->id)->lockForUpdate()->first();
            $booking = HotelBooking::where('business_id', $business->id)->findOrFail($bookingId);
            if ($booking->status !== 'checked_out' || $booking->bill_reopened) {
                $this->fail('status', $booking->bill_reopened ? 'This bill is already open.' : 'Only the bill of a guest who is checked out can be opened again.');
            }
            $this->payments->cancelSale($business, $booking, $user, 'Hotel bill opened again: '.$reason);
            $booking->update(['bill_reopened' => true]);
            $this->log($booking, 'Bill opened again', $reason, $by);

            return $booking->load(HotelBooking::PARTS);
        });
    }

    /** Finish a reopened bill: the same as at check-out, with a new sale. */
    public function close(Business $business, int $bookingId, array $data, User $user): HotelBooking
    {
        return $this->locked($business, $bookingId, function (HotelBooking $booking) use ($business, $data, $user): void {
            if (! $booking->bill_reopened) {
                $this->fail('status', 'Check the guest out to finish this bill.');
            }
            $this->payments->settle($business, $booking, $user, $data);
            $this->log($booking, 'Bill closed', null, $user->name);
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
