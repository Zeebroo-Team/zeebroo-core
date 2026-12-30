<?php

namespace Modules\Hotel\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\AutomationEditor\Services\AutomationRunnerService;
use Modules\Business\Models\Business;
use Modules\Hotel\Models\HotelBooking;
use Modules\Hotel\Models\HotelBookingLine;
use Modules\Hotel\Models\HotelPackage;
use Modules\Pos\Models\Customer;

class HotelBookingService
{
    public function __construct(private readonly HotelAvailabilityService $availability) {}

    /**
     * Save a booking. The rooms are checked and priced here again, because another PC may
     * have taken the last room or changed a price since the window was opened.
     *
     * @param array<string, mixed> $data validated by BookingApiController
     */
    public function save(Business $business, array $data, string $today, ?HotelBooking $booking = null): HotelBooking
    {
        $newCustomer = null;
        $booking = DB::transaction(function () use ($business, $data, $today, $booking, &$newCustomer): HotelBooking {
            Business::whereKey($business->id)->lockForUpdate()->first(); // one booking at a time per hotel
            $booking = $booking
                ? HotelBooking::with('lines')->findOrFail($booking->id)
                : new HotelBooking(['business_id' => $business->id]);
            if ($booking->status !== 'confirmed') {
                $this->fail('status', 'This booking was cancelled. Restore it before you change it.');
            }

            $wanted = collect($data['lines'])->keyBy('room_type_id');
            $datesSame = $booking->exists && $booking->check_in->format('Y-m-d') === $data['check_in']
                && $booking->check_out->format('Y-m-d') === $data['check_out'];
            $staySame = $datesSame && (int) $booking->package_id === (int) ($data['package_id'] ?? 0)
                && $this->sameLines($booking, $data['lines']);

            // An unchanged stay keeps the price it was booked at
            if (! $staySame) {
                if ($data['check_in'] < $today && ! ($booking->exists && $booking->check_in->format('Y-m-d') === $data['check_in'])) {
                    $this->fail('check_in', 'The arrival date has passed. Choose today or a later date.');
                }
                $types = collect($this->availability->forDates($business->id, $data['check_in'], $data['check_out'], $today, $booking->id))
                    ->keyBy(fn (array $t) => $t['type']->id);
                $this->ensureFree($booking, $wanted->map(fn (array $l) => (int) $l['rooms'])->all(), $types->all());

                $lines = [];
                foreach ($wanted as $typeId => $line) {
                    $type = $types[$typeId]['type'];
                    if ($line['guests'] < $line['rooms'] || $line['guests'] > $line['rooms'] * $type->max_guests) {
                        $this->fail('lines', sprintf('%s: enter from %d to %d guests for %d %s.', $type->name, $line['rooms'],
                            $line['rooms'] * $type->max_guests, $line['rooms'], $line['rooms'] == 1 ? 'room' : 'rooms'));
                    }
                    $lines[] = [
                        'room_type_id' => $typeId,
                        'type_name'    => $type->name,
                        'rooms'        => $line['rooms'],
                        'guests'       => $line['guests'],
                        'total'        => round(array_sum(array_column($types[$typeId]['nights'], 'price')) * $line['rooms'], 2),
                    ];
                }

                $package = empty($data['package_id']) ? null : HotelPackage::where('business_id', $business->id)->findOrFail($data['package_id']);
                $units = $package?->charge_per === 'person' ? array_sum(array_column($lines, 'guests')) : array_sum(array_column($lines, 'rooms'));
                $packageTotal = round((float) $package?->price * $units * count($this->availability->nights($data['check_in'], $data['check_out'])), 2);
                $booking->fill([
                    'check_in'      => $data['check_in'],
                    'check_out'     => $data['check_out'],
                    'package_id'    => $package?->id,
                    'package_name'  => $package?->name,
                    'package_total' => $packageTotal,
                    'total'         => round(array_sum(array_column($lines, 'total')) + $packageTotal, 2),
                ]);
            }

            if (abs((float) $booking->total - (float) $data['total']) >= 0.01) {
                $this->fail('total', 'The prices were changed while this window was open. Check the new total and continue.');
            }
            if ((float) ($data['advance_amount'] ?? 0) > (float) $booking->total) {
                $this->fail('advance_amount', 'The advance cannot be more than the total.');
            }

            [$customer, $isNew] = $this->guest($business, $data['guest']);
            $newCustomer = $isNew ? $customer : null;
            $booking->fill([
                'pos_customer_id' => $customer->id,
                'guest_name'      => $customer->name,
                'guest_phone'     => $customer->phone,
                'advance_amount'  => $data['advance_amount'] ?? 0,
                'advance_method'  => ($data['advance_amount'] ?? 0) > 0 ? $data['advance_method'] : null,
                'notes'           => $data['notes'] ?? null,
            ]);
            $booking->number ??= (int) HotelBooking::where('business_id', $business->id)->max('number') + 1;
            $booking->save();
            if (isset($lines)) {
                $booking->lines()->delete();
                $booking->lines()->createMany($lines);
            }

            return $booking->load('lines', 'customer');
        });

        if ($newCustomer) {
            $this->announceCustomer($business, $newCustomer);
        }

        return $booking;
    }

    /** Cancel, mark as no-show, or restore. A restored booking needs its rooms to be free again. */
    public function setStatus(Business $business, HotelBooking $booking, string $status, string $today): HotelBooking
    {
        return DB::transaction(function () use ($business, $booking, $status, $today): HotelBooking {
            Business::whereKey($business->id)->lockForUpdate()->first();
            $booking = HotelBooking::with('lines', 'customer')->findOrFail($booking->id);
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
                    $types = collect($this->availability->forDates($business->id, $from, $to, $today, $booking->id))
                        ->keyBy(fn (array $t) => $t['type']->id)->all();
                    $rooms = $booking->lines->mapWithKeys(fn (HotelBookingLine $l) => [(int) $l->room_type_id => $l->rooms])->all();
                    $this->ensureFree(new HotelBooking(), $rooms, $types);
                }
            }
            $booking->update(['status' => $status]);

            return $booking;
        });
    }

    /**
     * Every room type must have enough free rooms on every night. Nights and rooms the booking
     * already had are not checked again, so it can be shortened even when the hotel is full.
     *
     * @param array<int, int> $wanted rooms per room type id
     * @param array<int, array<string, mixed>> $types from HotelAvailabilityService::forDates()
     */
    private function ensureFree(HotelBooking $booking, array $wanted, array $types): void
    {
        $had = $booking->exists ? $booking->lines->pluck('rooms', 'room_type_id') : collect();
        $held = $booking->exists
            ? $this->availability->nights($booking->check_in->format('Y-m-d'), $booking->check_out->format('Y-m-d')) : [];

        foreach ($wanted as $typeId => $rooms) {
            if (! isset($types[$typeId])) {
                $this->fail('lines', 'One of the room types was deleted. Go back and choose the rooms again.');
            }
            foreach ($types[$typeId]['nights'] as $night => $n) {
                if ($rooms <= $n['free'] || ($rooms <= ($had[$typeId] ?? 0) && in_array($night, $held, true))) {
                    continue;
                }
                $this->fail('lines', sprintf('%s: %s free on the night of %s.', $types[$typeId]['type']->name,
                    $n['free'] <= 0 ? 'no rooms are' : ($n['free'] === 1 ? 'only 1 room is' : "only {$n['free']} rooms are"),
                    CarbonImmutable::parse($night)->format('j M Y')));
            }
        }
    }

    /** @param list<array{room_type_id: int, rooms: int, guests: int}> $wanted */
    private function sameLines(HotelBooking $booking, array $wanted): bool
    {
        $key = fn ($l) => (int) $l['room_type_id'].':'.(int) $l['rooms'].':'.(int) $l['guests'];

        return $booking->lines->map($key)->sort()->values()->all() === collect($wanted)->map($key)->sort()->values()->all();
    }

    /**
     * The guest as a customer: the chosen one, one with the same name and phone, or a new one.
     * Details typed in the booking are saved on the customer; empty ones keep what is there.
     *
     * @param array{customer_id?: ?int, name: string, phone?: ?string, email?: ?string, id_number?: ?string} $guest
     * @return array{0: Customer, 1: bool} the customer, and whether it is new
     */
    private function guest(Business $business, array $guest): array
    {
        $own = Customer::where('business_id', $business->id);
        $details = array_filter(['phone' => $guest['phone'] ?? null, 'email' => $guest['email'] ?? null, 'id_number' => $guest['id_number'] ?? null]);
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
