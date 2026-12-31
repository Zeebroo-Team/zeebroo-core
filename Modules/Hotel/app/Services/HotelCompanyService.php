<?php

namespace Modules\Hotel\Services;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Business\Models\Business;
use Modules\Hotel\Models\HotelCompany;

/** Travel agents and companies with their room prices. Bookings already made keep their price. */
class HotelCompanyService
{
    /** @param array<string, mixed> $data the details, and prices: list<array{room_type_id: int, price_per_night: float|string}> */
    public function save(Business $business, array $data, ?HotelCompany $company = null): HotelCompany
    {
        return DB::transaction(function () use ($business, $data, $company): HotelCompany {
            Business::whereKey($business->id)->lockForUpdate()->first(); // a booking may be priced right now
            $company ??= new HotelCompany(['business_id' => $business->id]);
            $company->fill(Arr::except($data, ['prices']))->save();
            $company->prices()->delete();
            $company->prices()->createMany($data['prices'] ?? []);

            return $company->load('prices')->loadCount('bookings');
        });
    }

    public function delete(HotelCompany $company): void
    {
        DB::transaction(function () use ($company): void {
            Business::whereKey($company->business_id)->lockForUpdate()->first();
            if ($company->bookings()->exists()) {
                throw ValidationException::withMessages(['company' => 'This company has bookings, so it stays for your records. Set it to Not used to hide it from new bookings.']);
            }
            $company->delete();
        });
    }
}
