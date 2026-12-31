<?php

namespace Modules\Hotel\Services;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Modules\Business\Models\Business;
use Modules\Hotel\Models\HotelCompany;
use Modules\Pos\Models\Customer;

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
            $company->customer?->update($this->customerData($company));
            $company->prices()->delete();
            $company->prices()->createMany($data['prices'] ?? []);

            return $company->load('prices')->loadCount('bookings');
        });
    }

    /** Its record in Customers, where its credit is kept. Call inside a transaction that holds the lock on the business. */
    public function customerOf(HotelCompany $company): Customer
    {
        if (! $company->customer) {
            $data = $this->customerData($company);
            $customer = $company->phone ? Customer::where('business_id', $company->business_id)->where('name', $company->name)->where('phone', $company->phone)->first() : null;
            $customer ? $customer->update($data) : $customer = Customer::create($data + ['business_id' => $company->business_id]);
            $company->update(['pos_customer_id' => $customer->id]);
            $company->setRelation('customer', $customer);
        }

        return $company->customer;
    }

    /** The credit of a company would be lost with its record in Customers. */
    public static function ensureNotCompany(Customer $customer): void
    {
        $name = Schema::hasTable('hotel_invoices') ? HotelCompany::where('pos_customer_id', $customer->id)->value('name') : null;
        if ($name !== null) {
            throw ValidationException::withMessages(['customer' => "$name is a company in the Hotel tab and its credit is kept here, so it cannot be deleted."]);
        }
    }

    /** @return array<string, mixed> */
    private function customerData(HotelCompany $company): array
    {
        return array_filter($company->only(['name', 'phone', 'email', 'address'])) + ['credit_limit' => $company->credit_limit];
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
