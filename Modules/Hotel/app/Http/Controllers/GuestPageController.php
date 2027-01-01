<?php

namespace Modules\Hotel\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Modules\Hotel\Models\HotelRoom;
use Modules\Hotel\Models\HotelStay;
use Modules\Hotel\Services\HotelFoodOrderService;
use Modules\Hotel\Services\HotelGuestPageService;
use Modules\Hotel\Services\HotelTourRequestService;

/** The page a guest opens with the QR code in the room. No login: the guest enters the code from reception. */
class GuestPageController extends Controller
{
    private const COOKIE = 'hotel_stay';

    private const COOKIE_MINUTES = 60 * 24 * 30;

    public function __construct(private readonly HotelGuestPageService $page) {}

    /** The address of the first printed cards. */
    public function old(string $token): Response|RedirectResponse
    {
        $room = $this->page->room($token);

        return $room ? redirect()->to($this->page->url($room)) : $this->show('', '', $token);
    }

    public function show(string $slug, string $name, string $token): Response|RedirectResponse
    {
        $room = $this->page->room($token);
        if ($room && ($path = $this->page->path($room)) !== compact('slug', 'name', 'token')) {
            return redirect()->route('hotel.guest-page', $path); // the business or the room has a new name
        }

        return response()->view('hotel::guest-page', ['info' => $room ? $this->page->publicInfo($room) : null, 'base' => $room ? route('hotel.guest-page', $path, false) : null], $room ? 200 : 404)
            ->withHeaders(['Referrer-Policy' => 'no-referrer', 'X-Robots-Tag' => 'noindex, nofollow', 'X-Frame-Options' => 'DENY', 'Cache-Control' => 'no-store, private']);
    }

    public function state(Request $request, string $slug, string $name, string $token): JsonResponse
    {
        return $this->answer($room = $this->room($token), $this->page->stayOf($room, $request->cookie(self::COOKIE)));
    }

    public function unlock(Request $request, string $slug, string $name, string $token): JsonResponse
    {
        $room = $this->room($token);
        $code = $request->validate(['code' => ['required', 'string', 'regex:/^[0-9]{4}$/']], ['code.*' => 'Enter the 4 numbers of your code.'])['code'];
        $stay = $this->page->unlock($room, $code);

        // Only for the page of this room, and scripts cannot read it
        return $this->answer($room, $stay)->withCookie(cookie(self::COOKIE, $this->page->pass($stay), self::COOKIE_MINUTES,
            route('hotel.guest-page', compact('slug', 'name', 'token'), false), null, $request->isSecure(), true, false, 'lax'));
    }

    public function ask(Request $request, string $slug, string $name, string $token): JsonResponse
    {
        [$room, $stay] = $this->guest($request, $token);
        $data = $request->validate([
            'items'            => ['nullable', 'array', 'max:20'],
            'items.*.id'       => ['required', 'integer', 'distinct'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:20'],
            'note'             => ['nullable', 'string', 'max:300'],
        ]);
        $this->page->ask($room, $stay, array_map(fn (array $i) => ['id' => (int) $i['id'], 'quantity' => (int) $i['quantity']], $data['items'] ?? []), trim((string) ($data['note'] ?? '')) ?: null);

        return $this->answer($room, $stay);
    }

    /** The dishes on sale now. Only for a guest who has been let in. */
    public function menu(Request $request, string $slug, string $name, string $token): JsonResponse
    {
        [$room] = $this->guest($request, $token);

        return response()->json(['data' => $this->page->menu($room)])->header('Cache-Control', 'no-store, private');
    }

    public function order(Request $request, string $slug, string $name, string $token): JsonResponse
    {
        [$room, $stay] = $this->guest($request, $token);
        $data = $request->validate([
            'items'                              => ['required', 'array', 'min:1', 'max:30'],
            'items.*.id'                         => ['required', 'integer'],
            'items.*.quantity'                   => ['required', 'integer', 'min:1', 'max:'.HotelFoodOrderService::QUANTITY_MAX],
            'items.*.option_ids'                 => ['nullable', 'array', 'max:60'],
            'items.*.option_ids.*'               => ['string', 'max:36'],
            'items.*.combo_picks'                => ['nullable', 'array', 'max:10'],
            'items.*.combo_picks.*.group_id'     => ['required', 'string', 'max:36'],
            'items.*.combo_picks.*.menu_item_id' => ['required', 'integer'],
            'note'                               => ['nullable', 'string', 'max:300'],
        ], ['items.required' => 'Choose what you want to eat.']);
        $this->page->order($room, $stay, array_map(fn (array $i) => [
            'id' => (int) $i['id'], 'quantity' => (int) $i['quantity'], 'option_ids' => array_values($i['option_ids'] ?? []),
            'combo_picks' => array_map(fn (array $p) => ['group_id' => $p['group_id'], 'menu_item_id' => (int) $p['menu_item_id']], array_values($i['combo_picks'] ?? [])),
        ], array_values($data['items'])), trim((string) ($data['note'] ?? '')) ?: null);

        return $this->answer($room, $stay);
    }

    /** The tours and taxis of the hotel, and the days to choose from. */
    public function tours(Request $request, string $slug, string $name, string $token): JsonResponse
    {
        return response()->json(['data' => $this->page->tours(...$this->guest($request, $token))])->header('Cache-Control', 'no-store, private');
    }

    public function askTour(Request $request, string $slug, string $name, string $token): JsonResponse
    {
        [$room, $stay] = $this->guest($request, $token);
        $data = $request->validate([
            'service_id' => ['required', 'integer'],
            'date'       => ['required', 'date_format:Y-m-d'],
            'time'       => ['required', 'date_format:H:i'],
            'people'     => ['required', 'integer', 'min:1', 'max:'.HotelTourRequestService::PEOPLE_MAX],
            'price'      => ['required', 'numeric'], // what the guest saw
            'pickup'     => ['nullable', 'string', 'max:150'],
            'note'       => ['nullable', 'string', 'max:300'],
        ], ['service_id.*' => 'Choose a tour or taxi.', 'date.*' => 'Choose the day.', 'time.*' => 'Choose the time.']);
        $this->page->askTour($room, $stay, [
            'service_id' => (int) $data['service_id'], 'date' => $data['date'], 'time' => $data['time'], 'people' => (int) $data['people'], 'price' => (float) $data['price'],
            'pickup' => trim((string) ($data['pickup'] ?? '')) ?: null, 'note' => trim((string) ($data['note'] ?? '')) ?: null,
        ]);

        return $this->answer($room, $stay);
    }

    /** Only to look at, and only for a guest who has been let in. */
    public function bill(Request $request, string $slug, string $name, string $token): JsonResponse
    {
        return response()->json(['data' => $this->page->bill(...$this->guest($request, $token))])->header('Cache-Control', 'no-store, private');
    }

    public function report(Request $request, string $slug, string $name, string $token): JsonResponse
    {
        [$room, $stay] = $this->guest($request, $token);
        $this->page->report($room, $stay, $request->validate(['note' => ['required', 'string', 'max:300']], ['note.required' => 'Write what is wrong.'])['note']);

        return $this->answer($room, $stay);
    }

    private function room(string $token): HotelRoom
    {
        return $this->page->room($token) ?? abort(404);
    }

    /** @return array{HotelRoom, HotelStay} */
    private function guest(Request $request, string $token): array
    {
        $room = $this->room($token);

        return [$room, $this->page->stayOf($room, $request->cookie(self::COOKIE)) ?? abort(403, 'Enter your code again.')];
    }

    /** data is null while the phone has not been let in. */
    private function answer(HotelRoom $room, ?HotelStay $stay): JsonResponse
    {
        return response()->json(['data' => $stay ? $this->page->state($room, $stay) : null])->header('Cache-Control', 'no-store, private');
    }
}
