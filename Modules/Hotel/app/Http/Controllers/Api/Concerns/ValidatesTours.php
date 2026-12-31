<?php

namespace Modules\Hotel\Http\Controllers\Api\Concerns;

use Illuminate\Validation\Rule;
use Modules\Hotel\Models\HotelTour;

/** The details of a tour or taxi, booked at the tour desk or together with a new room booking. */
trait ValidatesTours
{
    /** @return array<string, list<mixed>> */
    protected function tourRules(string $prefix = ''): array
    {
        return $this->prefixed($prefix, [
            'service_date' => ['required', 'date_format:Y-m-d', 'after:-1 year', 'before:+2 years'],
            'service_time' => ['nullable', 'date_format:H:i'],
            'people'       => ['required', 'integer', 'min:1', 'max:500'],
            'pickup'       => ['nullable', 'string', 'max:150'],
            'driver'       => ['nullable', 'string', 'max:200'],
            'driver_phone' => ['nullable', 'string', 'max:40'],
            'vehicle_number' => ['nullable', 'string', 'max:40'],
            'notes'        => ['nullable', 'string', 'max:500'],
            'price'        => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:999999999'],
            'pay_by'       => ['required', Rule::in(HotelTour::PAY_BY)],
        ]);
    }

    /** @return array<string, string> */
    protected function tourMessages(string $prefix = ''): array
    {
        return $this->prefixed($prefix, ['service_date.*' => 'Check the date.', 'service_time.*' => 'Check the time.']);
    }

    /** @return array<string, string> */
    protected function tourNames(string $prefix = ''): array
    {
        return $this->prefixed($prefix, ['people' => 'number of people', 'pickup' => 'pickup place', 'driver' => 'driver name', 'driver_phone' => 'driver phone',
            'vehicle_number' => 'vehicle number', 'notes' => 'notes', 'price' => 'price', 'pay_by' => 'way to pay']);
    }

    /** @param array<string, mixed> $items */
    private function prefixed(string $prefix, array $items): array
    {
        return array_combine(array_map(fn (string $key) => $prefix.$key, array_keys($items)), $items);
    }
}
