<?php

namespace Modules\Hotel\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Business\Models\Business;
use Modules\Business\Models\BusinessPublicPage;
use Modules\Hotel\Models\HotelBooking;
use Modules\Hotel\Models\HotelChargeItem;
use Modules\Hotel\Models\HotelGuestRequest;
use Modules\Hotel\Models\HotelRoom;
use Modules\Hotel\Models\HotelRoomProblem;
use Modules\Hotel\Models\HotelStay;
use Modules\Hotel\Models\HotelTourService;
use Modules\Hotel\Support\GuestPageCatalog;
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

    /** Letters of the QR token that are in the web address. */
    private const KEY_LENGTH = 8;

    private const TEXTS = ['wifi_name', 'wifi_password', 'breakfast', 'phone', 'about'];

    public function __construct(
        private readonly HotelGuestRequestService $requests,
        private readonly HotelRoomProblemService $problems,
        private readonly HotelMessageService $messages,
        private readonly HotelBillPdfService $pdf,
        private readonly HotelFoodOrderService $food,
        private readonly HotelTourRequestService $tours,
        private readonly HotelGuestBillService $bill,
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
            'food'     => (bool) ($saved['food'] ?? false),
            'tours'    => (bool) ($saved['tours'] ?? false),
            'bill'     => (bool) ($saved['bill'] ?? false),
            // Paid services are chosen by hand: some, such as a late fee, are not for guests to order
            'item_ids' => array_values(array_intersect($items->pluck('id')->all(), $saved['item_ids'] ?? $items->where('kind', '!=', 'paid')->pluck('id')->all())),
            'quick'    => GuestPageCatalog::quick($saved['quick'] ?? null),
            'quick_own' => GuestPageCatalog::quickOwn($saved['quick_own'] ?? null),
            // Null: the standard look, until the hotel chooses a template
            'design'   => is_array($saved['design'] ?? null) ? GuestPageCatalog::clean($saved['design']) : null,
            'card'     => GuestPageCatalog::card($saved['card'] ?? null),
        ] + array_combine(self::TEXTS, array_map(fn (string $k) => $saved[$k] ?? null, self::TEXTS));
    }

    /** An older desktop app sends no design: then the saved one stays. @param array<string, mixed> $data */
    public function save(Business $business, array $data): void
    {
        $design = array_key_exists('design', $data) ? $data['design'] : $this->settings($business)['design'];
        $saved = $business->getSetting(self::KEY, []);
        $business->setSetting(self::KEY, [
            'design'   => is_array($design) ? GuestPageCatalog::clean($design) : null,
            'card'     => GuestPageCatalog::card($data['card'] ?? $saved['card'] ?? null),
            'enabled'  => (bool) $data['enabled'],
            'requests' => (bool) $data['requests'],
            'problems' => (bool) $data['problems'],
            'food'     => (bool) ($data['food'] ?? $saved['food'] ?? false),
            'tours'    => (bool) ($data['tours'] ?? $saved['tours'] ?? false),
            'bill'     => (bool) ($data['bill'] ?? $saved['bill'] ?? false),
            // The clock of the menus and taxis, when the business has no timezone of its own
            'timezone' => $data['timezone'] ?? $saved['timezone'] ?? null,
            'item_ids' => array_values(array_map('intval', $data['item_ids'] ?? [])),
            'quick'    => GuestPageCatalog::quick($data['quick'] ?? $saved['quick'] ?? null), // an older desktop app does not send it
            'quick_own' => GuestPageCatalog::quickOwn($data['quick_own'] ?? $saved['quick_own'] ?? null),
        ] + array_combine(self::TEXTS, array_map(fn (string $k) => $data[$k] ?? null, self::TEXTS)));
    }

    public function isOn(Business $business): bool
    {
        return $this->settings($business)['enabled'];
    }

    /** Guests can order food: it is turned on, and the plan has the restaurant. */
    public function hasFood(Business $business): bool
    {
        return $this->settings($business)['food'] && $this->food->available($business);
    }

    /** Guests can ask for a tour or taxi: it is turned on, and there is something to choose. */
    public function hasTours(Business $business): bool
    {
        return $this->settings($business)['tours'] && $this->tours->hasOffers($business);
    }

    /** @return Collection<int, HotelChargeItem> */
    public function allItems(Business $business): Collection
    {
        return HotelChargeItem::where('business_id', $business->id)->orderBy('name')->get();
    }

    // ── QR codes ────────────────────────────────────────────────────────────

    public function url(HotelRoom $room): string
    {
        return route('hotel.guest-page', $this->path($room));
    }

    /** The parts of the web address: the same business name as its public page, the room, and the key. @return array{slug: string, name: string, token: string} */
    public function path(HotelRoom $room): array
    {
        if (! $room->qr_token) {
            // Only when it is still empty: two PCs that print at the same time must get the same QR code
            HotelRoom::whereKey($room->id)->whereNull('qr_token')->update(['qr_token' => Str::random(32)]);
            $room->refresh();
        }

        return [
            'slug'  => BusinessPublicPage::where('business_id', $room->business_id)->value('slug') ?: (Str::slug((string) $room->business->name) ?: 'my'),
            'name'  => Str::slug($room->name) ?: 'room',
            'token' => strtolower(substr($room->qr_token, 0, self::KEY_LENGTH)),
        ];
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
        $stay->update(['guest_code' => HotelStay::makeCode([$stay->guest_code, ...$stay->usedCodes()])]);
        foreach (array_keys(self::TRIES) as $limit) {
            RateLimiter::clear($this->tryKey($limit, $stay->room_id, $stay));
        }

        return $stay;
    }

    // ── The page ────────────────────────────────────────────────────────────

    /** The room of a QR code (its key, or the whole token of an old card), while the hotel has the page on and its plan runs. */
    public function room(string $token): ?HotelRoom
    {
        $room = HotelRoom::with('business')->where('qr_token', 'like', "$token%")->first(); // the routes let only letters and numbers in
        $business = $room?->business;
        if (! $business || ! $this->isOn($business) || ! in_array('hotel_management', $business->effectiveFeatureKeys(), true)) {
            return null;
        }

        return $business->needsPackage() || $business->trialHasExpired() || $business->overdueSubscriptionPayment() || $business->subscriptionHasEnded() ? null : $room;
    }

    /** What everybody with the QR code may see. @return array<string, mixed> */
    public function publicInfo(HotelRoom $room): array
    {
        return $this->info($room->business, $room->name, $this->settings($room->business));
    }

    /**
     * The page with changes that are not saved yet, for the desktop window. It shows examples, never a real guest.
     *
     * @param  array<string, mixed>  $data  the settings, as in save()
     * @param  string  $view  before or after the guest enters the code
     * @param  string|null  $tab  the part to show open, such as info. Otherwise the first one
     * @return array<string, mixed> what guest-page.blade.php needs
     */
    public function preview(Business $business, array $data, string $view, ?string $tab = null): array
    {
        $data['design'] = is_array($data['design'] ?? null) ? GuestPageCatalog::clean($data['design']) : null;
        $room = HotelRoom::where('business_id', $business->id)->orderBy('id')->value('name') ?? '101';
        $items = $data['requests'] ? $this->offered($business, $data['item_ids'] ?? []) : [];

        return ['info' => $this->info($business, $room, $data), 'base' => null, 'preview' => $view, 'sample' => [
            'wifi'     => array_filter(['Wi-Fi' => $data['wifi_name'] ?? null, 'Password' => $data['wifi_password'] ?? null]),
            'leaves'   => now()->addDays(2)->format('D, j M'),
            'can'      => ['requests' => (bool) $data['requests'], 'problems' => (bool) $data['problems'], 'food' => ! empty($data['food']) && $this->food->available($business),
                'tours' => ! empty($data['tours']) && $this->tours->hasOffers($business), 'bill' => ! empty($data['bill'])],
            'tab'      => $tab,
            'services' => empty($data['tours']) ? [] : $this->tours->offered($business)->take(4)->map(fn (HotelTourService $s) => ['name' => $s->name,
                'price' => $this->pdf->money($business, (float) $s->price).($s->charge_per === 'person' ? ' per person' : '')])->values()->all(),
            'money'    => fn (float $v) => $this->pdf->money($business, $v),
            'items'    => $items,
            'mine'     => array_values(array_filter([
                $data['requests'] ? ['name' => 'Wake-up call at 6 AM', 'tone' => 'warn', 'status' => 'Sent'] : null,
                $data['requests'] && $items ? ['name' => $items[0]['name'], 'tone' => 'ok', 'status' => 'Accepted'] : null,
                $data['problems'] ? ['name' => 'Problem', 'tone' => 'ok', 'status' => 'Fixed'] : null,
            ])),
        ]];
    }

    /** @param array<string, mixed> $settings @return array<string, mixed> */
    private function info(Business $business, string $roomName, array $settings): array
    {
        $head = $settings['design']['header'] ?? null;
        $logo = (string) $business->getSetting(PosSettingsService::KEY_RECEIPT_LOGO_URL, '');
        $house = $this->messages->house($business);
        $time = fn (?string $t) => $t ? CarbonImmutable::parse($t)->format('g:i A') : null;

        return [
            'hotel'     => ($head['name'] ?? '') ?: $business->name,
            'show_name' => $head['show_name'] ?? true,
            'welcome'   => ($head['welcome'] ?? '') ?: null,
            'logo'      => $logo === '' || ! ($head['show_logo'] ?? true) ? null : (str_starts_with($logo, '/') ? url($logo) : $logo),
            'look'      => GuestPageCatalog::look($settings['design'] ?? null),
            'room'      => $roomName,
            'phone'     => $settings['phone'] ?? null,
            'breakfast' => $settings['breakfast'] ?? null,
            'about'     => $settings['about'] ?? null,
            'check_in'  => $time($house['check_in_time']),
            'check_out' => $time($house['check_out_time']),
            'rules'     => $house['rules'],
            'quick'     => ['ask' => GuestPageCatalog::quickOf('requests', $settings['quick'] ?? null, $settings['quick_own'] ?? null), 'problem' => GuestPageCatalog::quickOf('problems', $settings['quick'] ?? null, $settings['quick_own'] ?? null)],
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

    /** Everything on the page of this guest. No name; the bill is asked for apart. @return array<string, mixed> */
    public function state(HotelRoom $room, HotelStay $stay): array
    {
        $business = $room->business;
        $settings = $this->settings($business);
        $money = fn (float $v) => $this->pdf->money($business, $v);
        $booking = $stay->booking;
        $requests = HotelGuestRequest::where('stay_id', $stay->id)->where('from_guest', true)->latest('id')->limit(30)->get();
        $food = $this->food->progress($requests);
        $tours = $this->tours->progress($business, $requests);

        return [
            'wifi'     => $settings['wifi_name'] || $settings['wifi_password'] ? ['name' => $settings['wifi_name'], 'password' => $settings['wifi_password']] : null,
            'leaves'   => $booking->check_out->format('D, j M'),
            'can'      => ['requests' => $settings['requests'], 'problems' => $settings['problems'], 'food' => $this->hasFood($business), 'tours' => $this->hasTours($business), 'bill' => $settings['bill']],
            'items'    => $settings['requests'] ? $this->offered($business, $settings['item_ids']) : [],
            'extra_tax' => (float) $booking->service_percent > 0 || ! empty($booking->tax_lines),
            'requests' => $requests->map(fn (HotelGuestRequest $r) => [
                'id'     => (int) $r->id,
                'name'   => $r->quantity > 1 ? "{$r->name} x {$r->quantity}" : $r->name,
                'note'   => $r->note,
                'status' => $food[$r->id]['status'] ?? $tours[$r->id]['status'] ?? $this->guestStatus($r),
                'price'  => isset($food[$r->id]) ? ($food[$r->id]['status'] === 'declined' ? null : $money($food[$r->id]['total'])) : $this->guestPrice($r, $money),
                'food'   => $r->kind === HotelGuestRequest::FOOD ? array_map(fn (array $l) => "{$l['quantity']} x {$l['name']}".($l['options'] ? " ({$l['options']})" : ''), $this->food->lines($r)) : null,
                'tour'   => $tours[$r->id]['lines'] ?? null,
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

    /** What the guest can order now. @return array<string, mixed> */
    public function menu(HotelRoom $room): array
    {
        $this->ensureFood($room->business);

        return $this->food->menu($room->business, $this->timezone($room->business));
    }

    /** @param list<array<string, mixed>> $lines */
    public function order(HotelRoom $room, HotelStay $stay, array $lines, ?string $note): void
    {
        $this->ensureFood($room->business);
        $this->food->place($room->business, $stay, $lines, $note, $this->timezone($room->business));
    }

    /** What the guest can choose, and until which day. @return array<string, mixed> */
    public function tours(HotelRoom $room, HotelStay $stay): array
    {
        $this->ensureTours($room->business);

        return $this->tours->choices($room->business, $stay, $this->timezone($room->business));
    }

    /** @param array<string, mixed> $data see HotelTourRequestService::place() */
    public function askTour(HotelRoom $room, HotelStay $stay, array $data): void
    {
        $this->ensureTours($room->business);
        $this->tours->place($room->business, $stay, $data, $this->timezone($room->business));
    }

    /** @return array<string, mixed> */
    public function bill(HotelRoom $room, HotelStay $stay): array
    {
        if (! $this->settings($room->business)['bill']) {
            $this->fail('bill', 'The bill is not shown here. Please ask reception.');
        }

        return $this->bill->make($room->business, $stay->booking);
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

    /** Requests that nobody has accepted yet. @param string|null $kind food, tour, or all the others @return list<array<string, mixed>> */
    public function newRequests(Business $business, ?string $kind = null): array
    {
        if ($kind === HotelGuestRequest::TOUR) {
            return $this->tours->waiting($business)->map(fn (HotelGuestRequest $r) => ['key' => "r{$r->id}", 'kind' => 'tour', 'id' => (int) $r->id, 'room' => $r->roomName(),
                'text' => $r->name.', '.$this->tours->lines($r)[0]])->all();
        }
        if ($kind === HotelGuestRequest::FOOD) {
            return $this->food->waiting($business)->map(fn (HotelGuestRequest $r) => ['key' => "r{$r->id}", 'kind' => 'food', 'id' => (int) $r->id, 'room' => $r->roomName(),
                'text' => implode(', ', array_map(fn (array $l) => "{$l['quantity']} x {$l['name']}", $this->food->lines($r)))])->all();
        }

        return HotelGuestRequest::with('stay')->where('business_id', $business->id)->whereNotIn('kind', [HotelGuestRequest::FOOD, HotelGuestRequest::TOUR])->fromRoomAndNew()->orderBy('id')->limit(50)->get()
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

    private function ensureFood(Business $business): void
    {
        if (! $this->hasFood($business)) {
            $this->fail('items', 'Food orders are turned off. Please call reception.');
        }
    }

    private function ensureTours(Business $business): void
    {
        if (! $this->hasTours($business)) {
            $this->fail('service_id', 'Tours and taxis are turned off. Please call reception.');
        }
    }

    private function timezone(Business $business): ?string
    {
        return ((array) $business->getSetting(self::KEY, []))['timezone'] ?? null;
    }

    /** @param list<int> $ids @return list<array{id: int, name: string, kind: string, price: string|null, left: int|null}> left: null when there is no limit */
    private function offered(Business $business, array $ids): array
    {
        return $this->allItems($business)->whereIn('id', $ids)->map(fn (HotelChargeItem $i) => [
            'id' => (int) $i->id, 'name' => $i->name, 'kind' => $i->kind,
            'price' => $i->kind !== 'free' && (float) $i->price > 0 ? $this->pdf->money($business, (float) $i->price) : null,
            'left' => $i->inStock() === null ? null : min(20, $i->inStock()),
        ])->values()->all();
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
