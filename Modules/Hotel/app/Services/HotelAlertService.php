<?php

namespace Modules\Hotel\Services;

use Modules\Business\Models\Business;
use Modules\Hotel\Models\HotelBooking;

/** What is waiting for somebody: the red numbers on the hotel tabs. Each one counts what its list shows. */
class HotelAlertService
{
    public function __construct(private readonly HotelHousekeepingService $housekeeping, private readonly HotelGuestRequestService $guestRequests) {}

    /** Guests to check in (late ones too), and guests who leave today or should have left. @return array{check_in: int, check_out: int} */
    public function desk(Business $business, string $today): array
    {
        return [
            'check_in'  => HotelBooking::where('business_id', $business->id)->toCheckIn($today)->count(),
            'check_out' => HotelBooking::where('business_id', $business->id)->where('status', 'checked_in')->whereDate('check_out', '<=', $today)->count(),
        ];
    }

    /** Late guests of the current reservations; older ones are in the Ended list. @return array{late: int} */
    public function bookings(Business $business, string $today): array
    {
        return ['late' => HotelBooking::where('business_id', $business->id)->where('status', 'confirmed')
            ->whereDate('check_in', '<', $today)->whereDate('check_out', '>=', $today)->count()];
    }

    /** @return array{waiting: int} */
    public function requests(Business $business, string $today): array
    {
        return ['waiting' => $this->guestRequests->waiting($business)];
    }

    /** @return array{to_clean: int, problems: int} */
    public function housekeeping(Business $business, string $today): array
    {
        return [
            'to_clean' => count(array_filter($this->housekeeping->rooms($business, $today), fn (array $r) => $r['group'] !== 'done')),
            'problems' => $this->housekeeping->openProblems($business),
        ];
    }
}
