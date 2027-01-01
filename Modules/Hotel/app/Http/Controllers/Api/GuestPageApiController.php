<?php

namespace Modules\Hotel\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Business\Models\Business;
use Modules\Hotel\Models\HotelChargeItem;
use Modules\Hotel\Models\HotelGuestRequest;
use Modules\Hotel\Models\HotelRoom;
use Modules\Hotel\Services\HotelFoodOrderService;
use Modules\Hotel\Services\HotelGuestPageService;
use Modules\Hotel\Services\HotelTourRequestService;
use Modules\Hotel\Support\GuestPageCatalog;
use Modules\Pos\Services\PosSettingsService;

/** The guest page behind the QR code in a room: its settings, the QR codes, and what guests just sent. */
class GuestPageApiController extends HotelApiController
{
    public function __construct(private readonly HotelGuestPageService $page, private readonly HotelFoodOrderService $food, private readonly HotelTourRequestService $tours) {}

    public function show(Request $request): JsonResponse
    {
        return $this->answer($this->business($request, 'hotel_rooms'));
    }

    public function update(Request $request): JsonResponse
    {
        $business = $this->business($request, 'hotel_rooms');
        $this->page->save($business, $this->settings($request));

        return $this->answer($business);
    }

    /** Unsaved changes as HTML, for the live preview in the desktop window. */
    public function preview(Request $request): JsonResponse
    {
        $business = $this->business($request, 'hotel_rooms');
        $show = $request->validate(['view' => ['required', Rule::in(['before', 'after'])], 'tab' => ['nullable', 'string', 'max:20']]);

        return response()->json(['data' => ['html' => view('hotel::guest-page', $this->page->preview($business, $this->settings($request), $show['view'], $show['tab'] ?? null))->render()]]);
    }

    /** @return array<string, mixed> */
    private function settings(Request $request): array
    {
        return $request->validate([
            'enabled'       => ['required', 'boolean'],
            'requests'      => ['required', 'boolean'],
            'problems'      => ['required', 'boolean'],
            'food'          => ['sometimes', 'boolean'],
            'tours'         => ['sometimes', 'boolean'],
            'bill'          => ['sometimes', 'boolean'],
            'timezone'      => ['nullable', 'timezone:all_with_bc'], // of the PC, for the hours of the menus
            'item_ids'      => ['present', 'array', 'max:500'],
            'item_ids.*'    => ['integer'],
            'quick'         => ['sometimes', 'array', 'max:50'],
            'quick.*'       => ['string', 'max:40'],
            'quick_own'     => ['sometimes', 'array:requests,problems'],
            'quick_own.*'   => ['array', 'max:'.GuestPageCatalog::QUICK_OWN_MOST],
            'quick_own.*.*' => ['nullable', 'string', 'max:'.GuestPageCatalog::QUICK_OWN_LENGTH],
            'wifi_name'     => ['nullable', 'string', 'max:80'],
            'wifi_password' => ['nullable', 'string', 'max:80'],
            'breakfast'     => ['nullable', 'string', 'max:120'],
            'phone'         => ['nullable', 'string', 'max:40'],
            'about'         => ['nullable', 'string', 'max:1000'],
            'design'        => ['sometimes', 'nullable', 'array'], // GuestPageCatalog::clean() keeps only what it knows
            'card'          => ['sometimes', 'array'],
        ], [], ['wifi_name' => 'Wi-Fi name', 'wifi_password' => 'Wi-Fi password', 'about' => 'other information', 'quick_own.*' => 'own quick buttons', 'quick_own.*.*' => 'quick button']);
    }

    /** The web address behind the QR code of each chosen room. */
    public function codes(Request $request): JsonResponse
    {
        $business = $this->business($request, 'hotel_rooms');
        $ids = $request->validate(['rooms' => ['required', 'array', 'min:1', 'max:500'], 'rooms.*' => ['integer', 'distinct']], ['rooms.required' => 'Choose at least one room.'])['rooms'];

        return response()->json(['data' => $this->rooms($business)->whereIn('id', $ids)->map(fn (HotelRoom $r) => ['id' => (int) $r->id, 'name' => $r->name, 'url' => $this->page->url($r)])->values()]);
    }

    public function renew(Request $request, int $room): JsonResponse
    {
        $business = $this->business($request, 'hotel_rooms');
        $found = HotelRoom::where('business_id', $business->id)->findOrFail($room);

        return response()->json(['data' => ['id' => (int) $found->id, 'name' => $found->name, 'url' => $this->page->renew($found)]]);
    }

    /** A new code for the guest in a room. */
    public function newCode(Request $request, int $stay): JsonResponse
    {
        $changed = $this->page->newCode($this->business($request, 'hotel_front_desk'), $stay);

        return response()->json(['data' => ['id' => (int) $changed->id, 'room_name' => $changed->room_name, 'guest_code' => $changed->guest_code]]);
    }

    /** What guests just sent, for the sound and the pop-up. Staff only get the parts they may open. */
    public function news(Request $request): JsonResponse
    {
        $business = $this->business($request, 'hotel_front_desk', 'hotel_housekeeping', 'rst_pos', 'hotel_tours');
        $member = $this->resolveMember($request, $business); // null: the owner
        $may = fn (string $p) => $member === null || $member->hasPermission($p);
        $on = $this->page->isOn($business);
        $food = $on && ($may('hotel_front_desk') || $may('rst_pos')) ? $this->page->newRequests($business, HotelGuestRequest::FOOD) : [];
        $tours = $on && ($may('hotel_front_desk') || $may('hotel_tours')) ? $this->page->newRequests($business, HotelGuestRequest::TOUR) : [];

        return response()->json(['data' => [
            'enabled' => $on,
            'food'    => count($food), // for the button in the Restaurant POS
            'tours'   => count($tours), // for the button in Tours & Taxi
            'news'    => $on ? [...$food, ...$tours, ...($may('hotel_front_desk') ? $this->page->newRequests($business) : []), ...($may('hotel_housekeeping') ? $this->page->newProblems($business) : [])] : [],
        ]]);
    }

    private function rooms(Business $business)
    {
        return HotelRoom::where('business_id', $business->id)->get()->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE);
    }

    private function answer(Business $business): JsonResponse
    {
        return response()->json(['data' => [
            'settings' => $this->page->settings($business),
            'has_restaurant' => $this->food->available($business),
            'has_tours' => $this->tours->hasOffers($business),
            'options'  => GuestPageCatalog::options(),
            'hotel'    => ['name' => $business->name, 'has_logo' => (bool) $business->getSetting(PosSettingsService::KEY_RECEIPT_LOGO_URL, '')],
            'items'    => $this->page->allItems($business)->map(fn (HotelChargeItem $i) => ['id' => (int) $i->id, 'name' => $i->name, 'kind' => $i->kind, 'price' => (float) $i->price]),
            'rooms'    => $this->rooms($business)->map(fn (HotelRoom $r) => ['id' => (int) $r->id, 'name' => $r->name, 'floor' => $r->floor])->values(),
        ]]);
    }
}
