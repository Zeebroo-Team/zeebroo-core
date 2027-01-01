<?php

namespace Modules\Hotel\Services;

use Barryvdh\DomPDF\Facade\Pdf;
use Modules\Business\Models\Business;
use Modules\Hotel\Models\HotelBooking;
use Modules\Pos\Services\PosSettingsService;

/** The guest's bill and the company invoice as a PDF for an email. The printed ones are made on the desktop: js/hotel-print.js. */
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
            'orders'   => $this->restaurant->details($booking),
            'printed'  => $this->settings->printed($business),
            'money'    => fn (float $v) => $this->money($business, $v),
            'qty'      => fn (float $v) => (string) round($v, 2),
        ])->render();
    }

    /** A company invoice. @param array<string, mixed> $details HotelInvoiceService::details() */
    public function invoice(Business $business, array $details): string
    {
        return Pdf::loadHTML($this->invoiceHtml($business, $details))->setPaper('a4')->output();
    }

    public function invoiceHtml(Business $business, array $details): string
    {
        return view('hotel::invoice-pdf', [
            'business' => $business,
            'address'  => trim((string) $business->getSetting(PosSettingsService::KEY_RECEIPT_ADDRESS, '')),
            'i'        => $details,
            'money'    => fn (float $v) => $this->money($business, $v),
        ])->render();
    }

    /** What stands before and after a number, for a page that works out prices itself. @return array{before: string, after: string} */
    public function moneyParts(Business $business): array
    {
        [$before, $after] = explode('1,234.50', $this->money($business, 1234.5)) + ['', ''];

        return compact('before', 'after');
    }

    public function money(Business $business, float $amount): string
    {
        $currency = trim((string) $business->getSetting('business.currency', ''));
        $number = number_format($amount, 2);

        return $currency === '' ? $number
            : (strtolower((string) $business->getSetting(PosSettingsService::KEY_CURRENCY_POSITION, 'after')) === 'before' ? "$currency $number" : "$number $currency");
    }
}
