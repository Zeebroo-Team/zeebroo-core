<?php

namespace Modules\Hotel\Services;

use Barryvdh\DomPDF\Facade\Pdf;
use Modules\Business\Models\Business;
use Modules\Hotel\Models\HotelBooking;
use Modules\Pos\Services\PosSettingsService;

/** The guest's bill as a PDF for an email. The printed bill is made on the desktop: js/hotel-print.js. */
class HotelBillPdfService
{
    public function __construct(private readonly HotelSettingsService $settings, private readonly HotelRestaurantService $restaurant) {}

    public function make(Business $business, HotelBooking $booking): string
    {
        return Pdf::loadHTML($this->html($business, $booking))->setPaper('a4')->output();
    }

    public function html(Business $business, HotelBooking $booking): string
    {
        return view('hotel::bill-pdf', [
            'business' => $business,
            'address'  => trim((string) $business->getSetting(PosSettingsService::KEY_RECEIPT_ADDRESS, '')),
            'b'        => $booking,
            'bill'     => $booking->bill(),
            'nights'   => (int) $booking->check_in->diffInDays($booking->check_out),
            'orders'   => $this->restaurant->details($booking),
            'printed'  => $this->settings->printed($business),
            'money'    => fn (float $v) => $this->money($business, $v),
            'qty'      => fn (float $v) => (string) round($v, 2),
        ])->render();
    }

    public function money(Business $business, float $amount): string
    {
        $currency = trim((string) $business->getSetting('business.currency', ''));
        $number = number_format($amount, 2);

        return $currency === '' ? $number
            : (strtolower((string) $business->getSetting(PosSettingsService::KEY_CURRENCY_POSITION, 'after')) === 'before' ? "$currency $number" : "$number $currency");
    }
}
