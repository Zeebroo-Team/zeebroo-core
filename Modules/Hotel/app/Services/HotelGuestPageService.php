<?php

namespace Modules\Hotel\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Business\Models\Business;
use Modules\Hotel\Models\HotelBooking;
use Modules\Hotel\Models\HotelChargeItem;
use Modules\Hotel\Models\HotelGuestRequest;
use Modules\Hotel\Models\HotelRoom;
use Modules\Hotel\Models\HotelRoomProblem;
use Modules\Hotel\Models\HotelStay;
use Modules\Pos\Services\PosSettingsService;

/**
 * The page behind the QR code in a room. The QR code never changes; the 4-digit code of the guest does,
 * and it stops working at check-out. Before the code is entered the page is the same for every room,
 * so nobody can see from outside which rooms are empty.
 */
class HotelGuestPageService
{
    private const KEY = 'hotel.guest_page';

    /** Wrong codes for one stay: a few in a row, and many in a day. [how many, seconds] */
    private const TRIES = ['short' => [5, 900], 'day' => [30, 86400]];

    /** What one guest can have open at the same time. */
    public const OPEN_MAX = 20;

    private const TEXTS = ['wifi_name', 'wifi_password', 'breakfast', 'phone', 'about'];

    public function __construct(
        private readonly HotelGuestRequestService $requests,
        private readonly HotelRoomProblemService $problems,
        private readonly HotelMessageService $messages,
        private readonly HotelBillPdfService $pdf,
    ) {}

    // ── Settings ────────────────────────────────────────────────────────────

    /** Off until the hotel turns it on. @return array<string, mixed> */
    public function settings(Business $business): array
    {
        $saved = $business->getSetting(self::KEY, []);
        $saved = is_array($saved) ? $saved : [];
        $items = $this->allItems($business);

        return [
            'enabled'  => (bool) ($saved['enabled'] ?? false),
            'requests' => (bool) ($saved['requests'] ?? true),
            'problems' => (bool) ($saved['problems'] ?? true),
            // Paid services are chosen by hand: some, such as a late fee, are not for guests to order
            'item_ids' => array_values(array_intersect($items->pluck('id')->all(), $saved['item_ids'] ?? $items->where('kind', '!=', 'paid')->pluck('id')->all())),
        ] + array_combine(self::TEXTS, array_map(fn (string $k) => $saved[$k] ?? null, self::TEXTS));
    }

    /** @param array<string, mixed> $data */
    public function save(Business $business, array $data): void
    {
        $business->setSetting(self::KEY, [
            'enabled'  => (bool) $data['enabled'],
            'requests' => (bool) $data['requests'],
            'problems' => (bool) $data['problems'],
            'item_ids' => array_values(array_map('intval', $data['item_ids'] ?? [])),
        ] + array_combine(self::TEXTS, array_map(fn (string $k) => $data[$k] ?? null, self::TEXTS)));
    }

    public function isOn(Business $business): bool
    {
        return $this->settings($business)['enabled'];
    }

    /** @return Collection<int, HotelChargeItem> */
    public function allItems(Business $business): Collection
    {
        return HotelChargeItem::where('business_id', $business->id)->orderBy('name')->get();
    }

    // ── QR codes ────────────────────────────────────────────────────────────

    public function url(HotelRoom $room): string
    {
        if (! $room->qr_token) {
            // Only when it is still empty: two PCs that print at the same time must get the same QR code
            HotelRoom::whereKey($room->id)->whereNull('qr_token')->update(['qr_token' => Str::random(32)]);
            $room->refresh();
        }

        return route('hotel.guest-page', $room->qr_token);
    }

    /** The old QR code stops working, for example when somebody copied it. */
    public function renew(HotelRoom $room): string
    {
        $room->forceFill(['qr_token' => Str::random(32)])->save();

        return $this->url($room);
    }

    /** A new code for a guest who is in the room. The old one stops working, on every phone. */
    public function newCode(Business $business, int $stayId): HotelStay
    {
        $stay = HotelStay::with('booking')->whereNull('left_on')
            ->whereHas('booking', fn ($q) => $q->where('business_id', $business->id)->where('status', 'checked_in'))->findOrFail($stayId);
        do {
            $code = HotelStay::makeCode();
        } while ($code === $stay->guest_code);
        $stay->update(['guest_code' => $code]);
        foreach (array_keys(self::TRIES) as $limit) {
            RateLimiter::clear($this->tryKey($limit, $stay->room_id, $stay));
        }

        return $stay;
    }

    // ── The page ────────────────────────────────────────────────────────────

    /** The room of a QR code, while the hotel has the page on and its plan runs. */
    public function room(string $token): ?HotelRoom
    {
        $room = HotelRoom::with('business')->where('qr_token', $token)->first();
        $business = $room?->business;
        if (! $business || ! $this->isOn($business) || ! in_array('hotel_management', $business->effectiveFeatureKeys(), true)) {
            return null;
        }

        return $business->needsPackage() || $business->trialHasExpired() || $business->overdueSubscriptionPayment() || $business->subscriptionHasEnded() ? null : $room;
    }

    /** What everybody with the QR code may see. @return array<string, mixed> */
    public function publicInfo(HotelRoom $room): array
    {
        $business = $room->business;
        $settings = $this->settings($business);
        $house = $this->messages->house($business);
        $time = fn (?string $t) => $t ? CarbonImmutable::parse($t)->format('g:i A') : null;

        return [
            'hotel'     => $business->name,
            'logo'      => (string) $business->getSetting(PosSettingsService::KEY_RECEIPT_LOGO_URL, '') ?: null,
            'room'      => $room->name,
            'phone'     => $settings['phone'],
            'breakfast' => $settings['breakfast'],
            'about'     => $settings['about'],
            'check_in'  => $time($house['check_in_time']),
            'check_out' => $time($house['check_out_time']),
            'rules'     => $house['rules'],
        ];
    }

    /** The guest who is in the room, when the code is right. An empty room answers like a wrong code. */
    public function unlock(HotelRoom $room, string $code): HotelStay
    {
        $stay = $this->current($room);
        foreach (self::TRIES as $limit => [$max]) {
            if (RateLimiter::tooManyAttempts($this->tryKey($limit, $room->id, $stay), $max)) {
                $this->fail('code', 'Too many wrong codes. Wait 15 minutes, or ask reception for a new code.');
            }
        }
        if (! $stay || ! $stay->guest_code || ! hash_equals($stay->guest_code, $code)) {
            foreach (self::TRIES as $limit => [, $seconds]) {
                RateLimiter::hit($this->tryKey($limit, $room->id, $stay), $seconds);
            }
            $this->fail('code', 'This code is not right. Check it, or ask reception.');
        }
        RateLimiter::clear($this->tryKey('short', $room->id, $stay));

        return $stay;
    }

    /** What the phone keeps after the code was right. */
    public function pass(HotelStay $stay): string
    {
        return "{$stay->id}.{$stay->guest_code}";
    }

    /** The guest of a phone that has been let in. Null after check-out, a room change or a new code. */
    public function stayOf(HotelRoom $room, ?string $pass): ?HotelStay
    {
        $stay = $pass ? $this->current($room) : null;

        return $stay?->guest_code && hash_equals($this->pass($stay), (string) $pass) ? $stay : null;
    }

    /** Everything on the page of this guest. No name and no bill. @return array<string, mixed> */
    public function state(HotelRoom $room, HotelStay $stay): array
    {
        $business = $room->business;
        $settings = $this->settings($business);
        $money = fn (float $v) => $this->pdf->money($business, $v);
        $booking = $stay->booking;

        return [
            'wifi'     => $settings['wifi_name'] || $settings['wifi_password'] ? ['name' => $settings['wifi_name'], 'password' => $settings['wifi_password']] : null,
            'leaves'   => $booking->check_out->format('D, j M'),
            'can'      => ['requests' => $settings['requests'], 'problems' => $settings['problems']],
            'items'    => $settings['requests'] ? $this->guestItems($business)->map(fn (HotelChargeItem $i) => [
                'id' => (int) $i->id, 'name' => $i->name, 'kind' => $i->kind,
                'price' => $i->kind !== 'free' && (float) $i->price > 0 ? $money((float) $i->price) : null,
            ])->values() : [],
            'extra_tax' => (float) $booking->service_percent > 0 || ! empty($booking->tax_lines),
            'requests' => HotelGuestRequest::where('stay_id', $stay->id)->where('from_guest', true)->latest('id')->limit(30)->get()->map(fn (HotelGuestRequest $r) => [
                'id'     => (int) $r->id,
                'name'   => $r->quantity > 1 ? "{$r->name} x {$r->quantity}" : $r->name,
                'note'   => $r->note,
                'status' => $this->guestStatus($r),
                'price'  => $this->guestPrice($r, $money),
                'at'     => $r->created_at?->toIso8601String(),
            ]),
            'problems' => HotelRoomProblem::where('stay_id', $stay->id)->latest('id')->limit(20)->get()->map(fn (HotelRoomProblem $p) => [
                'id' => (int) $p->id, 'note' => $p->note, 'status' => $p->fixed_at ? 'fixed' : 'sent', 'at' => $p->created_at?->toIso8601String(),
            ]),
        ];
    }

    /** @param list<array{id: int, quantity: int}> $items */
    public function ask(HotelRoom $room, HotelStay $stay, array $items, ?string $note): void
    {
        $settings = $this->settings($room->business);
        if (! $settings['requests']) {
            $this->fail('items', 'Requests are turned off. Please call reception.');
        }
        if (! $items && ! $note) {
            $this->fail('items', 'Choose what you need, or write it down.');
        }
        if (array_diff(array_column($items, 'id'), $settings['item_ids'])) {
            $this->fail('items', 'One of these is not offered any more. Reload the page and try again.');
        }
        $this->requests->askFromRoom($room->business, $stay->id, array_map(fn (array $i) => ['item_id' => $i['id'], 'quantity' => $i['quantity']], $items), $note, self::OPEN_MAX);
    }

    public function report(HotelRoom $room, HotelStay $stay, string $note): void
    {
        if (! $this->settings($room->business)['problems']) {
            $this->fail('note', 'This is turned off. Please call reception.');
        }
        if (HotelRoomProblem::where('stay_id', $stay->id)->whereNull('fixed_at')->count() >= self::OPEN_MAX) {
            $this->fail('note', 'You have reported many problems already. Please call reception.');
        }
        $this->problems->report($room->business, $room->id, $note, false, now()->format('Y-m-d'), 'Guest', $stay->id);
    }

    // ── News for the staff ──────────────────────────────────────────────────

    /** Requests that nobody has accepted yet. @return list<array<string, mixed>> */
    public function newRequests(Business $business): array
    {
        return HotelGuestRequest::with('stay')->where('business_id', $business->id)->fromRoomAndNew()->orderBy('id')->limit(50)->get()
            ->map(fn (HotelGuestRequest $r) => ['key' => "r{$r->id}", 'kind' => 'request', 'room' => $r->roomName(), 'text' => $r->name === HotelGuestRequestService::OTHER ? (string) $r->note : $r->name])->all();
    }

    /** Problems that guests reported in the last day. @return list<array<string, mixed>> */
    public function newProblems(Business $business): array
    {
        return HotelRoomProblem::where('business_id', $business->id)->whereNull('fixed_at')->whereNotNull('stay_id')->where('created_at', '>', now()->subDay())
            ->orderBy('id')->limit(50)->get()
            ->map(fn (HotelRoomProblem $p) => ['key' => "p{$p->id}", 'kind' => 'problem', 'room' => $p->room_name, 'text' => $p->note])->all();
    }

    // ── Helpers ─────────────────────────────────────────────────────────────

    /** @return Collection<int, HotelChargeItem> */
    private function guestItems(Business $business): Collection
    {
        return $this->allItems($business)->whereIn('id', $this->settings($business)['item_ids']);
    }

    private function current(HotelRoom $room): ?HotelStay
    {
        return HotelStay::with('booking')->where('room_id', $room->id)->whereNull('left_on')
            ->whereHas('booking', fn ($q) => $q->where('business_id', $room->business_id)->where('status', 'checked_in'))->latest('id')->first();
    }

    private function guestStatus(HotelGuestRequest $r): string
    {
        return match ($r->status) {
            'waiting'   => $r->accepted_at ? 'accepted' : 'sent',
            'given'     => 'given',
            'cancelled' => 'declined',
            default     => 'done',
        };
    }

    private function guestPrice(HotelGuestRequest $r, \Closure $money): ?string
    {
        if ($r->status === 'cancelled') {
            return null;
        }
        $amount = (float) ($r->charged ?? ($r->kind === 'paid' ? $r->price * $r->quantity : 0));

        return $amount > 0 ? $money($amount) : null;
    }

    private function tryKey(string $limit, ?int $roomId, ?HotelStay $stay): string
    {
        return "hotel-guest-code:$limit:$roomId:".($stay?->id ?? 0);
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
