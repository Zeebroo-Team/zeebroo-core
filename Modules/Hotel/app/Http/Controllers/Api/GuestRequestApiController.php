<?php

namespace Modules\Hotel\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Business\Models\Business;
use Modules\Hotel\Models\HotelChargeItem;
use Modules\Hotel\Models\HotelGuestRequest;
use Modules\Hotel\Models\HotelStay;
use Modules\Hotel\Services\HotelGuestRequestService;

/** Hotel > Guest Requests. Every answer is the whole list. */
class GuestRequestApiController extends HotelApiController
{
    public function __construct(private readonly HotelGuestRequestService $requests) {}

    public function index(Request $request): JsonResponse
    {
        return $this->answer($this->staff($request));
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

        return $this->answer($business);
    }

    public function give(Request $request, int $guestRequest): JsonResponse
    {
        $business = $this->staff($request);
        $this->requests->give($business, $guestRequest, $this->by($request));

        return $this->answer($business);
    }

    public function finish(Request $request, int $guestRequest): JsonResponse
    {
        $business = $this->staff($request);
        $data = $request->validate([
            'price'    => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999'],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:999'],
        ]);
        $this->requests->finish($business, $guestRequest, $data, $this->today($request), $this->by($request));

        return $this->answer($business);
    }

    public function cancel(Request $request, int $guestRequest): JsonResponse
    {
        $business = $this->staff($request);
        $this->requests->cancel($business, $guestRequest, $this->by($request));

        return $this->answer($business);
    }

    private function staff(Request $request): Business
    {
        return $this->business($request, 'hotel_front_desk');
    }

    private function answer(Business $business): JsonResponse
    {
        return response()->json(['data' => [
            'waiting' => $this->requests->open($business, 'waiting')->map($this->format(...))->values(),
            'given'   => $this->requests->open($business, 'given')->map($this->format(...))->values(),
            'done'    => $this->requests->closed($business)->map($this->format(...))->values(),
            'rooms'   => $this->requests->stays($business)->map(fn (HotelStay $s) => [
                'stay_id' => (int) $s->id,
                'name'    => $s->room_name,
                'floor'   => $s->room?->floor,
                'guest'   => $s->guestName(),
            ]),
            'items' => HotelChargeItem::where('business_id', $business->id)->orderBy('name')->get()
                ->map(fn (HotelChargeItem $i) => ['id' => (int) $i->id, 'name' => $i->name, 'kind' => $i->kind, 'price' => (float) $i->price]),
        ]]);
    }

    /** @return array<string, mixed> */
    private function format(HotelGuestRequest $r): array
    {
        return [
            'id'         => (int) $r->id,
            'room_name'  => $r->roomName(),
            'floor'      => $r->stay?->room?->floor,
            'guest'      => (string) ($r->booking->customer?->name ?? $r->booking->guest_name),
            'guest_left' => $r->booking->status !== 'checked_in',
            'name'       => $r->name,
            'kind'       => $r->kind,
            'price'      => (float) $r->price,
            'quantity'   => $r->quantity,
            'note'       => $r->note,
            'status'     => $r->status,
            'charged'    => $r->charged === null ? null : (float) $r->charged,
            'asked_by'   => $r->asked_by,
            'asked_at'   => $r->created_at?->toIso8601String(),
            'given_by'   => $r->given_by,
            'given_at'   => $r->given_at?->toIso8601String(),
            'closed_by'  => $r->closed_by,
            'closed_at'  => $r->closed_at?->toIso8601String(),
        ];
    }
}
