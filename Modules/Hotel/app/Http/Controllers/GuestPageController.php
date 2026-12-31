<?php

namespace Modules\Hotel\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Modules\Hotel\Models\HotelRoom;
use Modules\Hotel\Models\HotelStay;
use Modules\Hotel\Services\HotelGuestPageService;

/** The page a guest opens with the QR code in the room. No login: the guest enters the code from reception. */
class GuestPageController extends Controller
{
    private const COOKIE = 'hotel_stay';

    private const COOKIE_MINUTES = 60 * 24 * 30;

    public function __construct(private readonly HotelGuestPageService $page) {}

    public function show(string $token): Response
    {
        $room = $this->page->room($token);

        return response()->view('hotel::guest-page', ['info' => $room ? $this->page->publicInfo($room) : null, 'base' => $room ? route('hotel.guest-page', $token, false) : null], $room ? 200 : 404)
            ->withHeaders(['Referrer-Policy' => 'no-referrer', 'X-Robots-Tag' => 'noindex, nofollow', 'X-Frame-Options' => 'DENY', 'Cache-Control' => 'no-store, private']);
    }

    public function state(Request $request, string $token): JsonResponse
    {
        return $this->answer($room = $this->room($token), $this->page->stayOf($room, $request->cookie(self::COOKIE)));
    }

    public function unlock(Request $request, string $token): JsonResponse
    {
        $room = $this->room($token);
        $code = $request->validate(['code' => ['required', 'string', 'regex:/^[0-9]{4}$/']], ['code.*' => 'Enter the 4 numbers of your code.'])['code'];
        $stay = $this->page->unlock($room, $code);

        // Only for the page of this room, and scripts cannot read it
        return $this->answer($room, $stay)->withCookie(cookie(self::COOKIE, $this->page->pass($stay), self::COOKIE_MINUTES,
            route('hotel.guest-page', $token, false), null, $request->isSecure(), true, false, 'lax'));
    }

    public function ask(Request $request, string $token): JsonResponse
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

    public function report(Request $request, string $token): JsonResponse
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
