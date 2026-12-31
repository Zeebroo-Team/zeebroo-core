<?php

namespace Modules\Hotel\Services;

use Illuminate\Validation\ValidationException;
use Modules\Business\Models\Business;
use Modules\Hotel\Models\HotelBooking;
use Modules\Hotel\Models\HotelPayment;

/**
 * Payments in USD and EUR. Prices, bills and reports stay in the hotel's own currency; a payment
 * keeps the foreign amount and the rate next to its own amount. Off until the hotel enters a rate.
 *
 * The desktop works out the same amounts while the user types: js/hotel-currency.js.
 */
class HotelCurrencyService
{
    public const CODES = ['USD', 'EUR'];

    /** The biggest note. Nobody gives a whole note more than needed, so more than that is a typing mistake. */
    private const BIGGEST_NOTE = ['USD' => 100, 'EUR' => 500];

    private const KEY = 'hotel.currencies';

    /** Today's rates. @return array<string, float> code => own currency for 1 */
    public function rates(Business $business): array
    {
        $saved = $business->getSetting(self::KEY, []);
        $saved = is_array($saved) ? $saved : [];
        $rates = [];
        foreach ($this->codes($business) as $code) {
            if ((float) ($saved[$code] ?? 0) > 0) {
                $rates[$code] = (float) $saved[$code];
            }
        }

        return $rates;
    }

    /** @param array<string, float|string|null> $rates an empty one switches the currency off */
    public function save(Business $business, array $rates): void
    {
        $business->setSetting(self::KEY, array_map(fn ($v) => round((float) $v, 4),
            array_filter(array_intersect_key($rates, array_flip($this->codes($business))), fn ($v) => (float) $v > 0)));
    }

    /** What the hotel can take besides its own currency. @return list<string> */
    public function codes(Business $business): array
    {
        return array_values(array_diff(self::CODES, [strtoupper(trim((string) $business->getSetting('business.currency', '')))]));
    }

    /**
     * Rates to show a bill in. A finished bill keeps the rate that the guest paid with, so
     * a copy printed later is the same.
     *
     * @return array<string, float>
     */
    public function billRates(Business $business, HotelBooking $booking): array
    {
        $rates = $this->rates($business);
        if (! $booking->billIsOpen()) {
            foreach ($booking->payments->sortBy('id')->filter(fn (HotelPayment $p) => $p->currency && $p->foreign_amount > 0) as $p) {
                $rates[$p->currency] = (float) $p->rate;
            }
        }

        return $rates;
    }

    /**
     * Money the guest pays now, at today's rate.
     *
     * @param float $due what is left to pay. The whole of it in USD is never exact to the cent, so that amount counts as all of it
     * @param float|string|null $seen the rate on the user's screen
     * @return array{amount: float, foreign: ?array{currency: string, foreign_amount: float, rate: float}}
     */
    public function taken(Business $business, float $amount, ?string $currency, float|string|null $seen, float $due, string $field = 'amount'): array
    {
        $amount = round($amount, 2);
        if (! $currency || $amount <= 0) {
            return ['amount' => $amount, 'foreign' => null];
        }
        $rate = $this->rates($business)[$currency] ?? null;
        if ($rate === null) {
            $this->fail('rate', "The hotel does not take $currency any more. Choose another currency.");
        }
        if (abs($rate - (float) $seen) >= 0.00005) {
            $this->fail('rate', "The $currency rate was changed while this window was open. Check the amount and try again.");
        }
        $own = $due > 0 && $this->same($due / $rate, $amount) ? $due : round($amount * $rate, 2);
        if ($own <= 0) {
            $this->fail($field, 'This amount is too small.');
        }

        return ['amount' => $own, 'foreign' => ['currency' => $currency, 'foreign_amount' => $amount, 'rate' => $rate]];
    }

    /**
     * The guest hands over more USD or EUR cash than they pay, and gets change in own currency.
     *
     * @param array{amount: float, foreign: ?array<string, mixed>} $payment from taken()
     * @param array{given?: float|string|null, change?: float|string|null} $data what the guest hands over, and the change on the user's screen
     * @return array{amount: float, foreign: ?array<string, mixed>} the same payment, with what the cash drawer needs
     */
    public function withChange(array $payment, array $data, ?string $method): array
    {
        $given = round((float) ($data['given'] ?? 0), 2);
        if ($given <= 0) {
            return $payment;
        }
        $foreign = $payment['foreign'];
        if (! $foreign || $method !== 'cash') {
            $this->fail('given', 'Change is only for a cash payment in USD or EUR.');
        }
        $more = round($given - $foreign['foreign_amount'], 2);
        if ($more < 0) {
            $this->fail('given', 'The guest gives less than the amount. Check both amounts.');
        }
        if ($more >= self::BIGGEST_NOTE[$foreign['currency']]) {
            $this->fail('given', 'The guest gives too much for this amount. Check both amounts.');
        }
        $change = $more > 0 ? max(0, round($given * $foreign['rate'] - $payment['amount'], 2)) : 0.0;
        if (abs($change - (float) ($data['change'] ?? 0)) >= 0.01) {
            $this->fail('given', 'The change is not right any more. Close this window and try again.');
        }
        if ($change > 0) {
            $payment['foreign'] += ['foreign_given' => $given, 'change_amount' => $change];
        }

        return $payment;
    }

    /**
     * A typed amount to give back, at the rate the guest paid with.
     *
     * @return array{amount: float, foreign: ?array{currency: string, foreign_amount: float, rate: float}} above zero
     */
    public function givenBack(HotelBooking $booking, float $amount, ?string $currency): array
    {
        $amount = round($amount, 2);
        if (! $currency) {
            return ['amount' => $amount, 'foreign' => null];
        }
        $held = $this->held($booking, $currency);
        if ($amount > $held['amount']) {
            $this->fail('amount', 'You cannot give back more than '.number_format($held['amount'], 2)." $currency. That is what the guest has paid in $currency.");
        }
        $tooMuch = round($booking->paid() - $booking->guestPart(), 2);
        $own = match (true) {
            $this->same($held['amount'], $amount) => $held['value'],
            $tooMuch > 0 && $this->same($tooMuch / $held['rate'], $amount) => $tooMuch,
            default => round($amount * $held['rate'], 2),
        };
        if ($own <= 0) {
            $this->fail('amount', 'This amount is too small.');
        }

        return ['amount' => min($own, $held['value']), 'foreign' => ['currency' => $currency, 'foreign_amount' => $amount, 'rate' => $held['rate']]];
    }

    /**
     * An amount in own currency that goes back to the guest: first what they paid in the chosen
     * currency, and the rest in own currency.
     *
     * @return list<array{amount: float, foreign: ?array{currency: string, foreign_amount: float, rate: float}}> above zero
     */
    public function split(HotelBooking $booking, float $own, ?string $currency): array
    {
        if (! $currency) {
            return [['amount' => $own, 'foreign' => null]];
        }
        $held = $this->held($booking, $currency);
        $part = min($own, $held['value']);
        $foreign = $this->same($part, $held['value']) ? $held['amount'] : round($part / $held['rate'], 2);
        $rest = round($own - $part, 2);

        return array_values(array_filter([
            ['amount' => $part, 'foreign' => $foreign > 0 ? ['currency' => $currency, 'foreign_amount' => $foreign, 'rate' => $held['rate']] : null],
            $rest > 0 ? ['amount' => $rest, 'foreign' => null] : null,
        ]));
    }

    /** @return array{currency: string, amount: float, value: float, rate: float} */
    private function held(HotelBooking $booking, string $currency): array
    {
        return collect($booking->foreignPaid())->firstWhere('currency', $currency) ?? $this->fail('currency', "The guest has not paid in $currency.");
    }

    private function same(float $a, float $b): bool
    {
        return abs(round($a, 2) - $b) < 0.005;
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
