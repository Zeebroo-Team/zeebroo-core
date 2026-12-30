<?php

namespace Modules\Hotel\Support;

/** The messages a hotel can send, their first texts, and the words in {brackets} that are filled in. */
final class HotelMessageTexts
{
    public const NAMES = [
        'confirmation' => 'Booking confirmation',
        'changed'      => 'Booking changed',
        'cancelled'    => 'Booking cancelled',
        'reminder'     => 'Reminder before arrival',
        'bill'         => 'Thank you and bill',
    ];

    /** Which messages make sense for a booking, by its status. */
    public const FOR_STATUS = [
        'confirmed'   => ['confirmation', 'changed', 'reminder'],
        'checked_in'  => ['confirmation', 'changed'],
        'checked_out' => ['bill'],
        'cancelled'   => ['cancelled'],
        'no_show'     => [],
    ];

    /** What each word is, as shown in the message settings. */
    public const WORDS = [
        'guest'          => 'Guest name',
        'hotel'          => 'Hotel name',
        'address'        => 'Hotel address',
        'booking'        => 'Booking number',
        'arrival'        => 'Arrival date',
        'departure'      => 'Departure date',
        'nights'         => 'Nights',
        'guests'         => 'Number of guests',
        'rooms'          => 'Room types',
        'package'        => 'Package',
        'total'          => 'Total',
        'paid'           => 'Paid',
        'balance'        => 'Left to pay',
        'given_back'     => 'Money given back',
        'kept'           => 'Advance kept',
        'check_in_time'  => 'Check-in time',
        'check_out_time' => 'Check-out time',
        'rules'          => 'Hotel rules',
    ];

    private const STAY = <<<'TXT'
        Booking number: {booking}
        Arrival: {arrival}
        Departure: {departure}
        Nights: {nights}
        Guests: {guests}
        Rooms: {rooms}
        Package: {package}
        Total: {total}
        Paid: {paid}
        Left to pay: {balance}
        Check-in from: {check_in_time}
        Check-out until: {check_out_time}
        TXT;

    /** @return array{subject: string, text: string} */
    public static function first(string $kind): array
    {
        $stay = self::STAY;
        $end = "{hotel}\n{address}";

        return match ($kind) {
            'confirmation' => ['subject' => 'Booking {booking} at {hotel}', 'text' => "Hello {guest},\n\nThank you for your booking at {hotel}. Your booking is confirmed.\n\n$stay\n\n{rules}\n\nWe look forward to seeing you.\n\n$end"],
            'changed'      => ['subject' => 'Your booking {booking} was changed', 'text' => "Hello {guest},\n\nYour booking at {hotel} was changed. These are the new details.\n\n$stay\n\n$end"],
            'cancelled'    => ['subject' => 'Your booking {booking} was cancelled', 'text' => "Hello {guest},\n\nYour booking at {hotel} was cancelled.\n\nBooking number: {booking}\nArrival: {arrival}\nDeparture: {departure}\nMoney given back: {given_back}\nAdvance not given back: {kept}\n\nWe hope to see you another time.\n\n$end"],
            'reminder'     => ['subject' => 'See you soon at {hotel}', 'text' => "Hello {guest},\n\nThis is a reminder of your stay at {hotel}.\n\nBooking number: {booking}\nArrival: {arrival}\nDeparture: {departure}\nRooms: {rooms}\nCheck-in from: {check_in_time}\nLeft to pay: {balance}\n\n{rules}\n\nWe look forward to seeing you.\n\n$end"],
            'bill'         => ['subject' => 'Thank you for staying at {hotel}', 'text' => "Hello {guest},\n\nThank you for staying with us.\n\nBooking number: {booking}\nTotal: {total}\nPaid: {paid}\nLeft to pay: {balance}\n\nWe hope to see you again.\n\n$end"],
        };
    }

    /** The words in a text that do not exist. @return list<string> */
    public static function unknown(string $text): array
    {
        preg_match_all('/\{([a-z_]+)\}/i', $text, $m);

        return array_values(array_unique(array_diff($m[1], array_keys(self::WORDS))));
    }

    /**
     * Put the values in. A line whose words are all empty is left out, so "Package: {package}" is
     * not there when the guest has no package.
     *
     * @param array<string, string> $values
     */
    public static function fill(string $text, array $values): string
    {
        $lines = [];
        foreach (preg_split('/\R/', $text) as $line) {
            preg_match_all('/\{([a-z_]+)\}/i', $line, $m);
            $known = array_intersect($m[1], array_keys(self::WORDS));
            if ($known && ! array_filter($known, fn (string $w) => trim($values[$w] ?? '') !== '')) {
                continue;
            }
            $lines[] = preg_replace_callback('/\{([a-z_]+)\}/i', fn (array $w) => isset(self::WORDS[$w[1]]) ? $values[$w[1]] ?? '' : $w[0], $line);
        }

        return trim(preg_replace('/\n{3,}/', "\n\n", implode("\n", $lines)));
    }
}
