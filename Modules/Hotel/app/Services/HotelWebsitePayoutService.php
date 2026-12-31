<?php

namespace Modules\Hotel\Services;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Modules\Business\Models\Business;
use Modules\Hotel\Models\HotelBooking;
use Modules\Hotel\Models\HotelWebsitePayout;
use Modules\Hotel\Models\HotelWebsitePayoutLine;

/**
 * What Booking.com and other websites owe the hotel for guests who paid there, and the money that arrives.
 *
 * The income is counted in the sale of the booking (check-out, or a closed booking that the website
 * still pays), so a payout never adds income: it moves the deposit account, and what the website
 * kept is its commission.
 */
class HotelWebsitePayoutService
{
    public function __construct(private readonly HotelPaymentService $payments) {}

    /**
     * Finished bookings whose money has not arrived, per website, the most money first.
     *
     * @return list<array{key: string, source: string, name: string, total: float, bookings: list<array<string, mixed>>}>
     */
    public function waiting(Business $business): array
    {
        return $this->unpaid($business->id)->groupBy(fn (HotelBooking $b) => $this->keyOf($b))
            ->map(fn (Collection $own, string $key) => [
                'key' => $key, 'source' => $own->first()->source, 'name' => $own->first()->sourceName(),
                'total' => round((float) $own->sum(fn (HotelBooking $b) => $b->websitePart()), 2),
                'bookings' => $own->map(fn (HotelBooking $b) => $this->booking($b, $b->websitePart()))->values()->all(),
            ])->sortByDesc('total')->values()->all();
    }

    /** The newest first. Found by website, date (30 Dec 2026) or note, as they are on the screen. */
    public function list(Business $business, string $q = ''): Builder
    {
        $own = HotelWebsitePayout::where('business_id', $business->id);
        $ids = $q === '' ? null : (clone $own)->get(['id', 'source_name', 'paid_at', 'note'])->filter(function (HotelWebsitePayout $p) use ($q): bool {
            $date = $p->paid_at->format('j M Y');

            return mb_stripos("$p->source_name $date ".str_replace('Sep', 'Sept', $date)." $p->note", $q) !== false; // the app writes Sept
        })->modelKeys();

        return $own->withCount('lines')->when($ids !== null, fn (Builder $w) => $w->whereIn('id', $ids))->orderByDesc('paid_at')->orderByDesc('id');
    }

    /** @param Collection<int, HotelWebsitePayout> $payouts @return list<array<string, mixed>> */
    public function rows(Collection $payouts): array
    {
        return $payouts->map(fn (HotelWebsitePayout $p) => $this->row($p))->values()->all();
    }

    /** @return array<string, mixed> */
    public function details(HotelWebsitePayout $payout): array
    {
        $payout->loadCount('lines')->load('lines.booking.customer');

        return $this->row($payout) + [
            'lines' => $payout->lines->map(fn (HotelWebsitePayoutLine $l) => $this->booking($l->booking, (float) $l->owed) + ['received' => (float) $l->amount])->all(),
        ];
    }

    /**
     * The money for these bookings arrived. What is missing is the commission of the website.
     *
     * @param array{booking_ids: list<int>, owed: float|string, amount: float|string, method: string, paid_on: string, note?: ?string} $data owed: the total on the user's screen, so one payment sent twice is taken once
     */
    public function receive(Business $business, array $data, User $user, ?string $by): HotelWebsitePayout
    {
        return DB::transaction(function () use ($business, $data, $user, $by): HotelWebsitePayout {
            Business::whereKey($business->id)->lockForUpdate()->first();
            $bookings = $this->unpaid($business->id)->whereIn('id', $data['booking_ids'])->values();
            $parts = $bookings->map(fn (HotelBooking $b) => $b->websitePart())->all();
            $owed = round(array_sum($parts), 2);
            if ($bookings->count() !== count(array_unique($data['booking_ids'])) || abs($owed - (float) $data['owed']) >= 0.01) {
                $this->fail('owed', 'These bookings were changed or marked as received meanwhile. Check the list and try again.');
            }
            if ($bookings->map($this->keyOf(...))->unique()->count() > 1) {
                $this->fail('booking_ids', 'Choose the bookings of one website only.');
            }
            $amount = round((float) $data['amount'], 2);
            if ($amount > $owed) {
                $this->fail('amount', 'The amount cannot be more than what the guests paid there.');
            }
            $first = $bookings->first();
            $payout = HotelWebsitePayout::create([
                'business_id' => $business->id, 'source' => $first->source, 'source_name' => $first->sourceName(), 'owed' => $owed, 'amount' => $amount,
                'method' => $data['method'], 'paid_at' => CarbonImmutable::parse($data['paid_on'])->startOfDay(), 'note' => $data['note'] ?? null, 'user_name' => $by,
            ]);
            foreach (HotelSourceService::share($amount, $parts) as $i => $part) {
                $payout->lines()->create(['booking_id' => $bookings[$i]->id, 'owed' => $parts[$i], 'amount' => $part]);
                $this->log($bookings[$i], "Received from {$payout->source_name}: ".number_format($part, 2).', commission '.number_format($parts[$i] - $part, 2), $payout->note, $by);
            }
            $this->moveAccount($business, $user, $payout, $amount);

            return $payout;
        });
    }

    /** It was a mistake: the bookings wait for their money again. */
    public function undo(Business $business, int $id, string $reason, User $user, ?string $by): HotelWebsitePayout
    {
        return DB::transaction(function () use ($business, $id, $reason, $user, $by): HotelWebsitePayout {
            Business::whereKey($business->id)->lockForUpdate()->first();
            $payout = HotelWebsitePayout::with('lines.booking')->where('business_id', $business->id)->findOrFail($id);
            if ($payout->cancelled_at) {
                $this->fail('status', 'This was undone already.');
            }
            $payout->update(['cancelled_at' => now(), 'cancel_reason' => $reason]);
            foreach ($payout->lines as $line) {
                $this->log($line->booking, "Not received from {$payout->source_name} after all: ".number_format((float) $line->amount, 2), $reason, $by);
            }
            $this->moveAccount($business, $user, $payout, -(float) $payout->amount);

            return $payout;
        });
    }

    /**
     * Commission of the websites for Home > Expenses, on the day the money arrived.
     *
     * @return array{month: float, to_receive: float, websites: list<array{name: string, month: float, to_receive: float}>}|null null while the Hotel feature is off or no website is used
     */
    public function expenses(Business $business): ?array
    {
        if (! Schema::hasTable('hotel_website_payouts') || ! HotelBooking::where('business_id', $business->id)->where('source', '!=', 'direct')->exists() || ! $business->hasFeature('hotel_management')) {
            return null;
        }
        $month = HotelWebsitePayout::where('business_id', $business->id)->whereNull('cancelled_at')->whereBetween('paid_at', [now()->startOfMonth(), now()->endOfMonth()])->get()
            ->groupBy('source_name')->map(fn (Collection $own) => round((float) $own->sum(fn (HotelWebsitePayout $p) => $p->commission()), 2));
        $waiting = collect($this->waiting($business))->pluck('total', 'name');

        return [
            'month'      => round((float) $month->sum(), 2),
            'to_receive' => round((float) $waiting->sum(), 2),
            'websites'   => $month->keys()->merge($waiting->keys())->unique()->sort()->map(fn (string $name) => [
                'name' => $name, 'month' => (float) ($month[$name] ?? 0), 'to_receive' => (float) ($waiting[$name] ?? 0),
            ])->values()->all(),
        ];
    }

    // ── Helpers ─────────────────────────────────────────────────────────────

    /** Finished bookings with money at a website, not marked as received. A bill that is opened again waits until it is closed. */
    private function unpaid(int $businessId): Collection
    {
        return HotelBooking::with(HotelBooking::PARTS)->where('business_id', $businessId)->where('source', '!=', 'direct')->whereNotNull('pos_sale_id')
            ->where(fn (Builder $q) => $q->where(fn (Builder $o) => $o->where('status', 'checked_out')->where('source_paid', '>', 0))
                ->orWhere(fn (Builder $o) => $o->whereIn('status', ['cancelled', 'no_show'])->where('source_kept', '>', 0)))
            ->whereNotIn('id', HotelWebsitePayoutLine::whereHas('payout', fn (Builder $p) => $p->where('business_id', $businessId)->whereNull('cancelled_at'))->select('booking_id'))
            ->orderBy('check_out')->orderBy('id')->get()->filter(fn (HotelBooking $b) => $b->websitePart() > 0)->values();
    }

    /** "Vrbo" and "vrbo" are the same website. */
    private function keyOf(HotelBooking $b): string
    {
        return $b->source === 'other' ? 'other:'.mb_strtolower(trim($b->sourceName())) : $b->source;
    }

    /** @return array<string, mixed> */
    private function booking(HotelBooking $b, float $owed): array
    {
        return [
            'id' => (int) $b->id, 'reference' => HotelBooking::reference($b->number), 'ref' => $b->source_ref, 'guest' => $b->customer?->name ?? $b->guest_name,
            'check_in' => $b->check_in->format('Y-m-d'), 'check_out' => $b->check_out->format('Y-m-d'), 'status' => $b->status, 'owed' => $owed,
        ];
    }

    /** @return array<string, mixed> */
    private function row(HotelWebsitePayout $p): array
    {
        return [
            'id' => (int) $p->id, 'name' => $p->source_name, 'bookings' => (int) $p->lines_count, 'owed' => (float) $p->owed, 'amount' => (float) $p->amount, 'commission' => $p->commission(),
            'method' => $p->method, 'paid_on' => $p->paid_at->format('Y-m-d'), 'note' => $p->note, 'by' => $p->user_name,
            'undone_at' => $p->cancelled_at?->toIso8601String(), 'undo_reason' => $p->cancel_reason,
        ];
    }

    private function moveAccount(Business $business, User $user, HotelWebsitePayout $payout, float $amount): void
    {
        $this->payments->moveAccount($business, $user, $payout, $amount, ['booking_website' => $payout->source_name], 'hotel_website', 'hotel_website_undone');
    }

    private function log(HotelBooking $booking, string $text, ?string $reason, ?string $by): void
    {
        $booking->billEvents()->create(['text' => $text, 'reason' => $reason, 'user_name' => $by]);
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
