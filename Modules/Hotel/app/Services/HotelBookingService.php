<?php

namespace Modules\Hotel\Services;

use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\AutomationEditor\Services\AutomationRunnerService;
use Modules\Business\Models\Business;
use Modules\Hotel\Models\HotelBooking;
use Modules\Hotel\Models\HotelBookingCharge;
use Modules\Hotel\Models\HotelBookingLine;
use Modules\Hotel\Models\HotelChargeItem;
use Modules\Hotel\Models\HotelCompany;
use Modules\Hotel\Models\HotelPackage;
use Modules\Hotel\Models\HotelRoomType;
use Modules\Hotel\Models\HotelTour;
use Modules\Pos\Models\Customer;

class HotelBookingService
{
    private const GUEST_DETAILS = ['phone', 'email', 'id_number', 'nationality', 'birth_date', 'address'];

    public function __construct(
        private readonly HotelAvailabilityService $availability,
        private readonly HotelPaymentService $payments,
        private readonly HotelSettingsService $settings,
        private readonly HotelTourDeskService $tours,
        private readonly HotelSourceService $sources,
        private readonly HotelCurrencyService $currencies,
        private readonly HotelBillService $bills,
    ) {}

    /**
     * Save a booking. The rooms are checked and priced here again, because another PC may
     * have taken the last room or changed a price since the window was opened.
     *
     * An advance, tours and taxis, services and a discount are taken with a new booking only; later they go on the bill.
     *
     * @param array<string, mixed> $data validated by BookingApiController
     */
    public function save(Business $business, array $data, string $today, User $user, ?HotelBooking $booking = null): HotelBooking
    {
        $newCustomer = null;
        $booking = DB::transaction(function () use ($business, $data, $today, $user, $booking, &$newCustomer): HotelBooking {
            Business::whereKey($business->id)->lockForUpdate()->first(); // one booking at a time per hotel
            $booking = $booking
                ? HotelBooking::with('lines')->findOrFail($booking->id)
                : new HotelBooking(['business_id' => $business->id] + $this->settings->rates($business));
            if ($booking->status !== 'confirmed') {
                $this->fail('status', in_array($booking->status, ['checked_in', 'checked_out'], true)
                    ? 'The guest has checked in. Use the front desk to change the stay.'
                    : 'This booking was cancelled. Restore it before you change it.');
            }

            $wanted = collect($data['lines'])->keyBy('room_type_id');
            $datesSame = $booking->exists && $booking->check_in->format('Y-m-d') === $data['check_in']
                && $booking->check_out->format('Y-m-d') === $data['check_out'];
            // An older app does not send the company, so the booking keeps it
            $companyId = array_key_exists('company_id', $data) ? ((int) $data['company_id'] ?: null) : $booking->company_id;
            $companySame = $companyId === $booking->company_id;
            $company = $companyId ? HotelCompany::with('prices')->where('business_id', $business->id)->find($companyId) : null;
            if ($companyId && (! $company || (! $companySame && ! $company->is_active))) {
                $this->fail('company_id', 'This company was removed or is not used any more. Choose another one.');
            }
            // An older app does not send the source, so the booking keeps it
            if (array_key_exists('source', $data)) {
                $this->sources->set($booking, $data['source']);
            }
            $this->sources->ensureNoCompany($booking, $company !== null);
            $sourceChanged = $this->sources->changed($booking);
            // No company: the guest pays. An older app does not send who pays, so the booking keeps it
            $booking->bill_to = $company ? ($data['bill_to'] ?? $booking->bill_to) : 'guest';
            $staySame = $datesSame && $companySame && (int) $booking->package_id === (int) ($data['package_id'] ?? 0)
                && $this->sameLines($booking, $data['lines']);

            // An unchanged stay keeps the price it was booked at
            if (! $staySame) {
                if ($data['check_in'] < $today && ! ($booking->exists && $booking->check_in->format('Y-m-d') === $data['check_in'])) {
                    $this->fail('check_in', 'The arrival date has passed. Choose today or a later date.');
                }
                $types = $this->availability->byType($business->id, $data['check_in'], $data['check_out'], $today, $booking->id, $company);
                // Rooms it already holds are not checked again, so it can be shortened even when the hotel is full
                $had = $booking->exists ? $booking->lines->pluck('rooms', 'room_type_id') : collect();
                $held = $booking->exists
                    ? $this->availability->nights($booking->check_in->format('Y-m-d'), $booking->check_out->format('Y-m-d')) : [];
                $this->availability->ensureFree($wanted->map(fn (array $l) => (int) $l['rooms'])->all(), $types,
                    fn (string $night, int $typeId, int $rooms) => $rooms <= ($had[$typeId] ?? 0) && in_array($night, $held, true));

                $lines = $this->priceLines($wanted->all(), $types);

                $package = empty($data['package_id']) ? null : HotelPackage::where('business_id', $business->id)->findOrFail($data['package_id']);
                $packageTotal = $this->packageTotal($package, $lines, count($this->availability->nights($data['check_in'], $data['check_out'])));
                $booking->fill([
                    'check_in'      => $data['check_in'],
                    'check_out'     => $data['check_out'],
                    'company_id'    => $company?->id,
                    'package_id'    => $package?->id,
                    'package_name'  => $package?->name,
                    'package_rest_per_night' => null,
                ]);
            }
            if (! $staySame || $sourceChanged) {
                $lines = $this->sources->price($booking, $lines ?? $this->sources->ownLines($booking), $packageTotal ?? $this->sources->ownPackage($booking));
            }

            if (abs((float) $booking->total - (float) $data['total']) >= 0.01) {
                $this->fail('total', 'The prices were changed while this window was open. Check the new total and continue.');
            }
            $by = mb_substr((string) $user->name, 0, 120) ?: null;
            // On the bill before they are saved, so the total and the advance are checked with them
            $tours = $booking->exists ? collect() : collect($data['tours'] ?? [])->map(fn (array $t) => $this->tours->make($business, $t, $by));
            if ($tours->isNotEmpty()) {
                $booking->setRelation('roomTours', $tours->where('pay_by', 'room')->values());
            }
            $charges = $booking->exists ? collect() : $this->charges($business, $data['charges'] ?? [], $today);
            if ($charges->isNotEmpty()) {
                $booking->setRelation('charges', $charges);
            }
            $discount = $booking->exists ? null : ($data['discount'] ?? null);
            if ($discount) {
                $this->bills->fillDiscount($booking, $discount, $by);
            }
            // The full price with service charge and tax, for a booking not saved yet. The rates may have changed meanwhile
            $full = $booking->exists ? 0 : $booking->bill()['total'];
            if (! $booking->exists && isset($data['bill_total']) && abs($full - (float) $data['bill_total']) >= 0.05) {
                $this->fail('total', $charges->isEmpty() ? 'The service charge or tax was changed while this window was open. Check the new total and continue.'
                    : 'The prices were changed while this window was open. Check the new total and continue.');
            }
            $payment = $booking->exists ? ['amount' => 0, 'foreign' => null] : $this->currencies->taken($business, (float) ($data['advance_amount'] ?? 0),
                $data['advance_currency'] ?? null, $data['rate'] ?? null, $booking->guestPart(), 'advance_amount');
            $advance = $payment['amount'];
            $payment = $this->currencies->withChange($payment, $booking->exists ? [] : $data, $data['advance_method'] ?? null);
            if ($advance > 0 && $advance > $booking->guestPart()) {
                $this->fail('advance_amount', $booking->websitePart() > 0 ? 'The advance cannot be more than what the guest still has to pay. The rest is paid on the website.'
                    : ($booking->bill_to === 'guest' ? 'The advance cannot be more than the total.' : 'The advance cannot be more than what the guest pays. The company pays the rest.'));
            }

            [$customer, $isNew] = $this->guest($business, $data['guest']);
            $newCustomer = $isNew ? $customer : null;
            $booking->fill([
                'pos_customer_id' => $customer->id,
                'guest_name'      => $customer->name,
                'guest_phone'     => $customer->phone,
                'notes'           => $data['notes'] ?? null,
            ] + (array_key_exists('vehicle_number', $data) ? ['vehicle_number' => $data['vehicle_number']] : [])); // an older app does not send it
            $booking->number ??= (int) HotelBooking::where('business_id', $business->id)->max('number') + 1;
            $booking->save();
            if (isset($lines)) {
                $booking->lines()->delete();
                $booking->lines()->createMany($lines);
            }
            if ($sourceChanged) {
                $this->sources->log($booking, $by);
            }
            $charges->each(fn (HotelBookingCharge $charge) => $this->bills->saveCharge($booking, $charge, $by));
            if ($discount) {
                $this->bills->logDiscount($booking, $by);
            }
            $tours->each(fn (HotelTour $tour) => $this->tours->add($booking, $tour, $by));
            if ($advance > 0) {
                $this->payments->record($business, $booking, $user, $advance, $data['advance_method'], 'Advance', $payment['foreign']);
            }

            return $booking->load(HotelBooking::PARTS);
        });

        if ($newCustomer) {
            $this->announceCustomer($business, $newCustomer);
        }

        return $booking;
    }

    /**
     * Services from the hotel's list, at the price they have now.
     *
     * @param list<array{item_id: int, quantity: int}> $wanted
     * @return Collection<int, HotelBookingCharge>
     */
    private function charges(Business $business, array $wanted, string $today): Collection
    {
        $items = HotelChargeItem::where('business_id', $business->id)->whereIn('id', array_column($wanted, 'item_id'))->get()->keyBy('id');

        return collect($wanted)->map(function (array $c) use ($items, $today): HotelBookingCharge {
            $item = $items->get($c['item_id']);
            if (! $item || in_array($item->kind, ['free', 'lend'], true)) {
                $this->fail('charges', 'One of the services was deleted or changed. Check the services and continue.');
            }

            return $this->bills->makeCharge(['name' => $item->name, 'price' => $item->price, 'quantity' => $c['quantity']], $today);
        });
    }

    /**
     * The room lines at the hotel's own price, with the number of guests checked. Also used by the import.
     *
     * @param array<int, array<string, mixed>> $wanted rooms and guests per room type id
     * @param array<int, array<string, mixed>> $types from HotelAvailabilityService::byType(), with the nights of the stay
     * @return list<array<string, mixed>>
     */
    public function priceLines(array $wanted, array $types): array
    {
        $lines = [];
        foreach ($wanted as $typeId => $line) {
            $type = $types[$typeId]['type'];
            if ($line['guests'] < $line['rooms'] || $line['guests'] > $line['rooms'] * $type->max_guests) {
                $this->fail('lines', sprintf('%s: enter from %d to %d guests for %d %s.', $type->name, $line['rooms'],
                    $line['rooms'] * $type->max_guests, $line['rooms'], $line['rooms'] == 1 ? 'room' : 'rooms'));
            }
            // An older app does not know this charge, so its bookings are made without it
            $extra = ($line['charge_extra'] ?? false) ? round($type->extraGuests((int) $line['rooms'], (int) $line['guests']) * (float) $type->extra_guest_price, 2) : 0.0;
            $extraTotal = $extra * count($types[$typeId]['nights']);
            $lines[] = [
                'room_type_id' => $typeId,
                'type_name'    => $type->name,
                'rooms'        => $line['rooms'],
                'guests'       => $line['guests'],
                'total'        => round(array_sum(array_column($types[$typeId]['nights'], 'price')) * $line['rooms'] + $extraTotal, 2),
                'normal_total' => round(array_sum(array_column($types[$typeId]['nights'], 'normal')) * $line['rooms'] + $extraTotal, 2),
                'extra_per_night' => $extra,
            ];
        }

        return $lines;
    }

    /** @param list<array<string, mixed>> $lines from priceLines() */
    public function packageTotal(?HotelPackage $package, array $lines, int $nights): float
    {
        $units = array_sum(array_column($lines, $package?->charge_per === 'person' ? 'guests' : 'rooms'));

        return round((float) $package?->price * $units * $nights, 2);
    }

    /**
     * Correct the guest, vehicle and notes. Dates, rooms and money stay as they are.
     * Unlike save(), an empty detail removes the saved one; a detail that was not sent is kept.
     *
     * @param array<string, mixed> $data validated by BookingApiController
     */
    public function updateGuest(Business $business, HotelBooking $booking, array $data): HotelBooking
    {
        $newCustomer = null;
        $booking = DB::transaction(function () use ($business, $booking, $data, &$newCustomer): HotelBooking {
            Business::whereKey($business->id)->lockForUpdate()->first();
            $booking = HotelBooking::with('customer')->findOrFail($booking->id);
            if (in_array($booking->status, ['cancelled', 'no_show'], true)) {
                $this->fail('status', 'This booking is closed. Restore it before you change it.');
            }

            $customer = $booking->customer;
            if ($customer) {
                $customer->update(Arr::only($data['guest'], ['name', ...self::GUEST_DETAILS]));
            } else { // deleted from Customers meanwhile
                [$customer, $isNew] = $this->guest($business, $data['guest']);
                $newCustomer = $isNew ? $customer : null;
            }
            $booking->update(['pos_customer_id' => $customer->id] + Arr::only($data, ['vehicle_number', 'notes']));
            // Bookings are searched and sorted by their own copy of the name and phone
            HotelBooking::where('business_id', $business->id)->where('pos_customer_id', $customer->id)
                ->update(['guest_name' => $customer->name, 'guest_phone' => $customer->phone]);

            return HotelBooking::with(HotelBooking::PARTS)->findOrFail($booking->id);
        });

        if ($newCustomer) {
            $this->announceCustomer($business, $newCustomer);
        }

        return $booking;
    }

    /**
     * Cancel, mark as no-show, or restore. A restored booking needs its rooms to be free again.
     * Money that was paid is given back or kept when the booking is closed. Money paid to a website
     * goes back to the guest from there, or the website still pays it to the hotel (website_kept).
     *
     * @param array{status: string, advance?: ?string, advance_method?: ?string, paid_total?: float|string|null, website_kept?: float|string|null} $data
     */
    public function setStatus(Business $business, HotelBooking $booking, array $data, string $today, User $user): HotelBooking
    {
        $status = $data['status'];

        return DB::transaction(function () use ($business, $booking, $data, $status, $today, $user): HotelBooking {
            Business::whereKey($business->id)->lockForUpdate()->first();
            $booking = HotelBooking::with(HotelBooking::PARTS)->findOrFail($booking->id);
            if (in_array($booking->status, ['checked_in', 'checked_out'], true)) {
                $this->fail('status', 'The guest has already checked in.');
            }
            if ($booking->status === $status) {
                return $booking;
            }
            $from = $booking->check_in->format('Y-m-d');
            if ($status === 'no_show' && $from > $today) {
                $this->fail('status', 'The arrival day has not come yet. Cancel the booking instead.');
            }
            if ($status === 'confirmed') {
                // Nights that have passed cannot be double booked any more
                $from = max($from, $today);
                $to = $booking->check_out->format('Y-m-d');
                if ($from < $to) {
                    $types = $this->availability->byType($business->id, $from, $to, $today, $booking->id);
                    $rooms = $booking->lines->mapWithKeys(fn (HotelBookingLine $l) => [(int) $l->room_type_id => $l->rooms])->all();
                    $this->availability->ensureFree($rooms, $types);
                }
            }
            $paid = $booking->paid();
            if ($status === 'confirmed' && $booking->pos_sale_id) {
                $this->payments->cancelSale($business, $booking, $user, 'Hotel booking restored');
            } elseif ($status !== 'confirmed' && ! $booking->pos_sale_id) {
                $this->closeMoney($business, $booking, $data, $paid, $user);
            }
            $booking->update(['status' => $status] + ($status === 'confirmed' ? ['source_kept' => 0] : []));
            if ($status !== 'confirmed') {
                $this->tours->cancelFor($booking, $status === 'no_show' ? 'The guest did not come' : 'Booking cancelled', mb_substr((string) $user->name, 0, 120) ?: null);
            }

            return $booking->load(HotelBooking::PARTS);
        });
    }

    /** What happens to the money of a booking that is closed. @param array<string, mixed> $data see setStatus() */
    private function closeMoney(Business $business, HotelBooking $booking, array $data, float $paid, User $user): void
    {
        $noShow = $data['status'] === 'no_show';
        $kept = round((float) ($data['website_kept'] ?? 0), 2);
        if ($kept > $booking->websitePart()) {
            $this->fail('website_kept', $booking->websitePart() > 0 ? 'The website cannot pay more than the guest paid there.' : 'The guest did not pay on a website.');
        }
        if ($paid > 0) {
            if (empty($data['advance'])) {
                $this->fail('advance', 'The guest has paid '.number_format($paid, 2).'. Choose if you give it back or keep it.');
            }
            $this->payments->ensureSamePaid($booking, $data['paid_total']);
            if ($data['advance'] === 'give_back') {
                $this->payments->refund($business, $booking, $user, $paid, $data['advance_method'], $noShow ? 'Did not come' : 'Booking cancelled', $data['advance_currency'] ?? null);
            }
        }
        if ($kept > 0) {
            $booking->update(['source_kept' => $kept]);
        }
        if ($kept > 0 || $booking->paid() > 0) {
            $this->payments->keepMoney($business, $booking, $user, $noShow ? 'guest did not come' : 'booking cancelled');
        }
    }

    /** @param list<array{room_type_id: int, rooms: int, guests: int, charge_extra?: ?bool}> $wanted charge_extra is left out when it stays as booked */
    private function sameLines(HotelBooking $booking, array $wanted): bool
    {
        $key = fn ($l) => (int) $l['room_type_id'].':'.(int) $l['rooms'].':'.(int) $l['guests'];

        if ($booking->lines->map($key)->sort()->values()->all() !== collect($wanted)->map($key)->sort()->values()->all()) {
            return false;
        }
        $charge = collect($wanted)->filter(fn (array $l) => isset($l['charge_extra']))->pluck('charge_extra', 'room_type_id');
        $types = $charge->isEmpty() ? collect() : HotelRoomType::whereIn('id', $charge->keys())->get()->keyBy('id');

        return $booking->lines->every(fn (HotelBookingLine $l) => ! isset($charge[$l->room_type_id], $types[$l->room_type_id])
            || (bool) $charge[$l->room_type_id] === $types[$l->room_type_id]->chargesExtra($l->rooms, $l->guests, (float) $l->extra_per_night));
    }

    /**
     * The guest as a customer: the chosen one, one with the same name and phone, or a new one.
     * Details typed in the booking are saved on the customer; empty ones keep what is there.
     *
     * @param array<string, mixed> $guest customer_id, name and the details below
     * @return array{0: Customer, 1: bool} the customer, and whether it is new
     */
    private function guest(Business $business, array $guest): array
    {
        $own = Customer::where('business_id', $business->id);
        $details = array_filter(Arr::only($guest, self::GUEST_DETAILS));
        $customer = ! empty($guest['customer_id']) ? $own->findOrFail($guest['customer_id'])
            : (isset($details['phone']) ? $own->where('name', $guest['name'])->where('phone', $details['phone'])->first() : null);
        if ($customer) {
            $customer->update($details);

            return [$customer, false];
        }

        return [Customer::create($details + ['business_id' => $business->id, 'name' => $guest['name']]), true];
    }

    /** Same event as a customer added in the Customers window. */
    private function announceCustomer(Business $business, Customer $customer): void
    {
        try {
            app(AutomationRunnerService::class)->dispatch('customer.created', $business, [
                'event'    => 'customer.created',
                'customer' => ['id' => $customer->id, 'name' => $customer->name, 'email' => $customer->email, 'phone' => $customer->phone,
                    'created_at' => $customer->created_at?->toIso8601String()],
            ]);
        } catch (\Throwable $e) {
            report($e); // an automation must not fail the booking
        }
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
