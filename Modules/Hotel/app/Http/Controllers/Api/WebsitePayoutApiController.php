<?php

namespace Modules\Hotel\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Hotel\Models\HotelWebsitePayout;
use Modules\Hotel\Services\HotelWebsitePayoutService;

/** Money that Booking.com and other websites owe the hotel, and what arrived. */
class WebsitePayoutApiController extends HotelApiController
{
    private const PERMISSION = 'hotel_companies';

    public function __construct(private readonly HotelWebsitePayoutService $payouts) {}

    public function index(Request $request): JsonResponse
    {
        $business = $this->business($request, self::PERMISSION);

        $waiting = $this->payouts->waiting($business);
        if (! $this->perPage($request)) { // an older app
            return response()->json(['data' => ['waiting' => $waiting, 'payouts' => $this->payouts->rows($this->payouts->list($business)->get())]]);
        }
        $q = $request->validate(['q' => ['nullable', 'string', 'max:120']])['q'] ?? '';
        $page = $this->pageOf($this->payouts->list($business, $q), $request);

        return response()->json(['data' => ['waiting' => $waiting, 'payouts' => $this->payouts->rows($page->getCollection()), 'meta' => $this->pageMeta($page)]]);
    }

    public function show(Request $request, int $payout): JsonResponse
    {
        $business = $this->business($request, self::PERMISSION);

        return $this->answer(HotelWebsitePayout::where('business_id', $business->id)->findOrFail($payout));
    }

    public function store(Request $request): JsonResponse
    {
        $business = $this->business($request, self::PERMISSION);
        $data = $request->validate([
            'booking_ids'   => ['required', 'array', 'min:1'],
            'booking_ids.*' => ['integer', 'distinct'],
            'owed'          => ['required', 'numeric'], // what the user saw
            'amount'        => ['required', 'numeric', 'decimal:0,2', 'min:0.01'],
            'method'        => ['required', Rule::in(HotelWebsitePayout::METHODS)],
            'paid_on'       => ['required', 'date_format:Y-m-d', 'after:2000-01-01', 'before_or_equal:'.$this->today($request)],
            'note'          => ['nullable', 'string', 'max:200'],
        ], ['booking_ids.required' => 'Choose at least one booking.', 'paid_on.before_or_equal' => 'The date cannot be after today.'],
            ['amount' => 'amount received', 'method' => 'payment method', 'paid_on' => 'date']);

        return $this->answer($this->payouts->receive($business, $data, $this->user($request, $business), $this->by($request)), 201);
    }

    public function undo(Request $request, int $payout): JsonResponse
    {
        $business = $this->business($request, self::PERMISSION);
        $reason = $request->validate(['reason' => ['required', 'string', 'max:200']])['reason'];

        return $this->answer($this->payouts->undo($business, $payout, $reason, $this->user($request, $business), $this->by($request)));
    }

    private function answer(HotelWebsitePayout $payout, int $status = 200): JsonResponse
    {
        return response()->json(['data' => $this->payouts->details($payout)], $status);
    }
}
