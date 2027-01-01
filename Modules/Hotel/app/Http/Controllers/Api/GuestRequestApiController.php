<?php

namespace Modules\Hotel\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Business\Models\Business;
use Modules\Hotel\Models\HotelChargeItem;
use Modules\Hotel\Models\HotelGuestRequest;
use Modules\Hotel\Models\HotelStay;
use Modules\Hotel\Services\HotelFoodOrderService;
use Modules\Hotel\Services\HotelGuestRequestService;
use Modules\Hotel\Services\HotelTourRequestService;

/** Hotel > Guest Requests. Every answer has all open requests and one page of the finished ones. */
class GuestRequestApiController extends HotelApiController
{
    public function __construct(private readonly HotelGuestRequestService $requests, private readonly HotelFoodOrderService $food, private readonly HotelTourRequestService $tours) {}

    public function index(Request $request): JsonResponse
    {
        return $this->answer($request, $this->staff($request));
    }

    public function store(Request $request): JsonResponse
    {
        $business = $this->staff($request);
        $data = $request->validate([
            'stay_id'          => ['required', 'integer'],
            'items'            => ['required', 'array', 'min:1', 'max:50'],
            'items.*.item_id'  => ['required', 'integer', 'distinct'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:999'],
            'note'             => ['nullable', 'string', 'max:300'],
        ], ['items.required' => 'Choose what the guest wants.'], ['stay_id' => 'room', 'items.*.quantity' => 'quantity']);
        $this->requests->ask($business, (int) $data['stay_id'], $data['items'], $data['note'] ?? null, $this->by($request));

        return $this->answer($request, $business);
    }

    public function accept(Request $request, int $guestRequest): JsonResponse
    {
        $business = $this->staff($request);
        // Food and tours have their own window; an older app does not know it and answers here
        match (HotelGuestRequest::where('business_id', $business->id)->whereKey($guestRequest)->value('kind')) {
            HotelGuestRequest::FOOD => $this->food->accept($business, $guestRequest, $this->by($request)),
            HotelGuestRequest::TOUR => $this->tours->accept($business, $guestRequest, [], $this->today($request), $this->by($request)),
            default => $this->requests->accept($business, $guestRequest, $this->by($request)),
        };

        return $this->answer($request, $business);
    }

    public function give(Request $request, int $guestRequest): JsonResponse
    {
        $business = $this->staff($request);
        $this->requests->give($business, $guestRequest, $this->by($request));

        return $this->answer($request, $business);
    }

    public function finish(Request $request, int $guestRequest): JsonResponse
    {
        $business = $this->staff($request);
        $data = $request->validate([
            'price'    => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999'],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:999'],
        ]);
        $this->requests->finish($business, $guestRequest, $data, $this->today($request), $this->by($request));

        return $this->answer($request, $business);
    }

    public function lost(Request $request, int $guestRequest): JsonResponse
    {
        $business = $this->staff($request);
        $data = $request->validate([
            'price'    => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999'],
            'quantity' => ['required', 'integer', 'min:1', 'max:999'],
        ]);
        $this->requests->lose($business, $guestRequest, (float) $data['price'], (int) $data['quantity'], $this->today($request), $this->by($request));

        return $this->answer($request, $business);
    }

    public function cancel(Request $request, int $guestRequest): JsonResponse
    {
        $business = $this->staff($request);
        $this->requests->cancel($business, $guestRequest, $this->by($request));

        return $this->answer($request, $business);
    }

    private function staff(Request $request): Business
    {
        return $this->business($request, 'hotel_front_desk');
    }

    private function answer(Request $request, Business $business): JsonResponse
    {
        $page = $this->perPage($request) ? $this->pageOf($this->requests->closed($business, mb_substr(trim((string) $request->input('q')), 0, 120)), $request) : null;
        $done = $page?->getCollection() ?? $this->requests->closed($business)->limit(HotelGuestRequestService::DONE_SHOWN)->get();

        return response()->json(['data' => [
            'waiting' => $this->requests->open($business, 'waiting')->map($this->format(...))->values(),
            'given'   => $this->requests->open($business, 'given')->map($this->format(...))->values(),
            'done'    => $done->map($this->format(...))->values(),
            'done_meta' => $page ? $this->pageMeta($page) : null,
            'rooms'   => $this->requests->stays($business)->map(fn (HotelStay $s) => [
                'stay_id' => (int) $s->id,
                'booking_id' => $s->booking_id,
                'name'    => $s->room_name,
                'floor'   => $s->room?->floor,
                'guest'   => $s->guestName(),
            ]),
            'items' => HotelChargeItem::where('business_id', $business->id)->orderBy('name')->get()
                ->map(fn (HotelChargeItem $i) => ['id' => (int) $i->id, 'name' => $i->name, 'kind' => $i->kind, 'price' => (float) $i->price, 'stock' => $i->inStock()]),
        ]]);
    }

    /** @return array<string, mixed> */
    private function format(HotelGuestRequest $r): array
    {
        return [
            'id'         => (int) $r->id,
            'booking_id' => $r->booking_id,
            'room_name'  => $r->roomName(),
            'floor'      => $r->stay?->room?->floor,
            'guest'      => (string) ($r->booking->customer?->name ?? $r->booking->guest_name),
            'guest_left' => $r->booking->status !== 'checked_in',
            'name'       => $r->name,
            'kind'       => $r->kind,
            'price'      => (float) $r->price,
            'quantity'   => $r->quantity,
            'stock'      => $r->item?->inStock(), // null: not tracked
            'note'       => $r->note,
            'status'     => $r->status,
            'charged'    => $r->charged === null ? null : (float) $r->charged,
            'food'       => $r->kind === HotelGuestRequest::FOOD ? $this->food->lines($r) : null,
            'tour'       => $r->kind === HotelGuestRequest::TOUR ? $this->tours->lines($r) : null,
            'from_guest' => (bool) $r->from_guest, // sent from the guest page
            'is_new'     => $r->isNew(), // to accept or decline
            'asked_by'   => $r->asked_by,
            'asked_at'   => $r->created_at?->toIso8601String(),
            'given_by'   => $r->given_by,
            'given_at'   => $r->given_at?->toIso8601String(),
            'closed_by'  => $r->closed_by,
            'closed_at'  => $r->closed_at?->toIso8601String(),
        ];
    }
}
