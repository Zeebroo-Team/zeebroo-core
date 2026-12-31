<?php

namespace Modules\Hotel\Services;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Modules\Business\Models\Business;
use Modules\CRM\Support\LeadImportReader;
use Modules\Hotel\Models\HotelBooking;
use Modules\Hotel\Models\HotelPackage;
use Modules\Hotel\Models\HotelRoom;
use Modules\Hotel\Models\HotelRoomType;

/**
 * Bookings from a CSV or Excel file. One row is one booking of one room type. The rooms in the
 * file are matched to the room types of the hotel by the user, and that choice is remembered.
 *
 * check() saves nothing. save() checks the rows again and adds them one by one through
 * HotelBookingService, so an imported booking follows the same rules as one made in the window.
 */
class HotelBookingImportService
{
    public const MAX_ROWS = 500;

    /** Rows per save() call. */
    public const BATCH = 25;

    private const KEY = 'hotel.import_rooms';

    private const REMEMBER = 300;

    /** A date further away is a typing mistake. */
    private const MAX_YEARS_AHEAD = 3;

    /**
     * Column names in the file, in small letters without spaces and signs. The first one is the
     * name in our sample file: COLUMNS in electron_app/renderer/js/hotel-import.js.
     */
    private const COLUMNS = [
        'guest_name'  => ['guestname', 'guest', 'guestnames', 'name', 'fullname', 'customer', 'customername'],
        'check_in'    => ['arrival', 'arrivaldate', 'checkin', 'checkindate'],
        'check_out'   => ['departure', 'departuredate', 'checkout', 'checkoutdate'],
        'room'        => ['roomtype', 'room', 'roomname', 'roomnumber', 'roomno', 'roomcategory', 'unittype'],
        'rooms'       => ['numberofrooms', 'rooms', 'noofrooms', 'roomcount'],
        'guests'      => ['numberofguests', 'guests', 'noofguests', 'persons', 'people', 'pax'],
        'package'     => ['package', 'mealplan', 'boardtype'],
        'phone'       => ['phone', 'phonenumber', 'telephone', 'mobile', 'mobilenumber'],
        'email'       => ['email', 'emailaddress', 'guestemail'],
        'id_number'   => ['idorpassport', 'idnumber', 'passport', 'passportnumber', 'nic'],
        'nationality' => ['nationality'],
        'source'      => ['bookedfrom', 'source', 'website', 'channel'],
        'ref'         => ['websitebookingnumber', 'bookingnumber', 'booknumber', 'bookingid', 'bookingreference', 'reservationnumber', 'reservationid', 'confirmationnumber'],
        'price'       => ['websiteprice', 'price', 'totalprice', 'total', 'amount'],
        'paid'        => ['paidonwebsite', 'websitepaid', 'amountpaidonwebsite'],
        'notes'       => ['notes', 'note', 'remarks', 'comments', 'specialrequests'],
        'status'      => ['status', 'bookingstatus', 'reservationstatus'], // not in the sample: keeps cancelled bookings out
    ];

    private const REQUIRED = ['guest_name' => 'Guest name', 'check_in' => 'Arrival', 'check_out' => 'Departure', 'room' => 'Room type'];

    private const SOURCES = [
        'direct' => 'direct', 'phone' => 'direct', 'walkin' => 'direct', 'bookingcom' => 'booking_com', 'booking' => 'booking_com', 'agoda' => 'agoda',
        'agodacom' => 'agoda', 'airbnb' => 'airbnb', 'airbnbcom' => 'airbnb', 'expedia' => 'expedia', 'expediacom' => 'expedia', 'hotelscom' => 'expedia',
        'expediahotelscom' => 'expedia', 'tripcom' => 'trip_com', 'ctrip' => 'trip_com', 'hostelworld' => 'hostelworld', 'hostelworldcom' => 'hostelworld',
    ];

    private const MONTHS = ['jan', 'feb', 'mar', 'apr', 'may', 'jun', 'jul', 'aug', 'sep', 'oct', 'nov', 'dec'];

    public function __construct(
        private readonly LeadImportReader $reader,
        private readonly HotelAvailabilityService $availability,
        private readonly HotelBookingService $bookings,
        private readonly HotelSettingsService $settings,
        private readonly HotelSourceService $sources,
    ) {}

    // ── Read ────────────────────────────────────────────────────────────────

    /**
     * The rows of the file, its room names with the room type that fits, and how its dates are written.
     *
     * @return array<string, mixed>
     */
    public function read(Business $business, string $path, string $extension): array
    {
        $types = HotelRoomType::where('business_id', $business->id)->orderBy('name')->get();
        if ($types->isEmpty()) {
            $this->fail('No room types yet. Add your rooms in Rooms & Rates first.');
        }
        ['headers' => $headers, 'rows' => $table] = $this->reader->read($path, $extension, 'bookings');
        if (count($table) > self::MAX_ROWS) {
            $this->fail('The file has '.count($table).' bookings. Upload '.self::MAX_ROWS.' at most, and split it into smaller files.');
        }

        $names = array_map(fn (string $h) => $this->letters($h), $headers);
        $at = [];
        foreach (self::COLUMNS as $key => $known) {
            foreach ($known as $name) {
                if (($i = array_search($name, $names, true)) !== false) {
                    $at[$key] = $i;
                    break;
                }
            }
        }
        if ($missing = array_diff_key(self::REQUIRED, $at)) {
            $this->fail((count($missing) === 1 ? 'This column is missing: ' : 'These columns are missing: ').implode(', ', $missing).'. Use the column names of our sample file.');
        }

        $rows = [];
        foreach ($table as $line => $cells) {
            $rows[] = ['line' => $line] + array_map(fn (int $i) => $cells[$i], $at);
        }
        $rows = $this->clean($rows);
        [$order, $example] = $this->dateOrder($rows);

        return [
            'rows'         => $rows,
            'rooms'        => $this->roomNames($business, $rows, $types),
            'types'        => $types->map(fn (HotelRoomType $t) => ['id' => (int) $t->id, 'name' => $t->name])->all(),
            'date_order'   => $order, // null: ask the user
            'date_example' => $example,
            // "Reason" is in our own list of skipped rows
            'ignored'      => array_values(array_filter($headers, fn (string $h, int $i) => ! in_array($i, $at, true) && $names[$i] !== 'reason' && ! str_starts_with($h, 'Column '), ARRAY_FILTER_USE_BOTH)),
        ];
    }

    /** Every known column as text; the app sends the rows back in this shape. @param array<int, array<string, mixed>> $rows @return list<array<string, mixed>> */
    public function clean(array $rows): array
    {
        $text = fn (mixed $v): string => is_scalar($v) ? trim(mb_substr((string) $v, 0, 2000)) : '';

        return array_values(array_map(fn (array $row) => [
            'line'   => (int) (is_scalar($row['line'] ?? null) ? $row['line'] : 0),
            'accept' => ($row['accept'] ?? false) === true, // add it although it looks like another booking
            'seen'   => is_numeric($row['seen'] ?? null) ? (float) $row['seen'] : null, // the total the user saw
        ] + array_map(fn (string $key) => $text($row[$key] ?? ''), array_combine(array_keys(self::COLUMNS), array_keys(self::COLUMNS))), $rows));
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @param Collection<int, HotelRoomType> $types
     * @return list<array{name: string, count: int, type_id: ?int, how: ?string, suggestion: ?int}>
     */
    private function roomNames(Business $business, array $rows, Collection $types): array
    {
        $saved = $this->remembered($business);
        $byName = $types->mapWithKeys(fn (HotelRoomType $t) => ['n'.$this->name($t->name) => (int) $t->id]);
        $rooms = HotelRoom::where('business_id', $business->id)->whereNotNull('room_type_id')->get()
            ->mapWithKeys(fn (HotelRoom $r) => ['n'.$this->name($r->name) => (int) $r->room_type_id]);
        $names = [];
        foreach ($rows as $row) {
            if ($row['room'] !== '') {
                $key = 'n'.$this->name($row['room']);
                $names[$key] ??= ['name' => $row['room'], 'count' => 0];
                $names[$key]['count']++;
            }
        }

        return array_values(array_map(function (array $n, string $key) use ($saved, $byName, $rooms, $types): array {
            $before = $saved[$key] ?? null;
            [$type, $how] = match (true) {
                $before === 0 => [null, 'skip'],
                $before !== null && $types->contains('id', $before) => [$before, 'saved'],
                isset($byName[$key]) => [$byName[$key], 'same'],
                isset($rooms[$key]) => [$rooms[$key], 'room'],
                default => [null, null],
            };

            return $n + ['type_id' => $type, 'how' => $how, 'suggestion' => $how ? null : $this->similar($n['name'], $types)];
        }, $names, array_keys($names)));
    }

    /** A room type whose name is in the text, else one that is written almost the same. @param Collection<int, HotelRoomType> $types */
    private function similar(string $text, Collection $types): ?int
    {
        $text = $this->name($text);
        $words = preg_split('/[^\p{L}\p{N}]+/u', $text, -1, PREG_SPLIT_NO_EMPTY);
        $best = null;
        $score = 70.0;
        foreach ($types as $type) {
            $name = $this->name($type->name);
            $own = preg_split('/[^\p{L}\p{N}]+/u', $name, -1, PREG_SPLIT_NO_EMPTY);
            similar_text($text, $name, $percent);
            $now = $own && ! array_diff($own, $words) ? 100 + mb_strlen($name) : $percent;
            if ($now > $score) {
                [$best, $score] = [(int) $type->id, $now];
            }
        }

        return $best;
    }

    /** @return array<string, int> room type id per name in the file, 0 for "skip". The names start with n: "101" would become a number. */
    private function remembered(Business $business): array
    {
        $saved = $business->getSetting(self::KEY, []);

        return is_array($saved) ? array_map(intval(...), $saved) : [];
    }

    /** @param list<array{name: string, type_id?: ?int}> $rooms */
    private function remember(Business $business, array $rooms): void
    {
        $saved = $this->remembered($business);
        $new = [];
        foreach ($rooms as $room) {
            $new['n'.$this->name($room['name'])] = (int) ($room['type_id'] ?? 0);
        }
        $all = array_slice($new + $saved, 0, self::REMEMBER, true);
        if ($all != $saved) {
            $business->setSetting(self::KEY, $all);
        }
    }

    // ── Check and save ──────────────────────────────────────────────────────

    /**
     * What would happen with every row. Nothing is saved.
     *
     * status: ready, same (looks like another booking: the user decides), added (is in the system
     * already), skipped (its room is not imported) or problem.
     *
     * @param list<array<string, mixed>> $rows from clean()
     * @param list<array{name: string, type_id?: ?int}> $rooms
     * @return list<array<string, mixed>>
     */
    public function check(Business $business, array $rows, array $rooms, string $order, string $today): array
    {
        return array_map(function (array $plan): array {
            unset($plan['data']);

            return $plan;
        }, $this->plan($business, $rows, $rooms, $order, $today));
    }

    /**
     * Add the rows that are ready, and the ones the user accepted. A row that fails does not stop the others.
     *
     * @param list<array<string, mixed>> $rows from clean()
     * @param list<array{name: string, type_id?: ?int}> $rooms
     * @return list<array<string, mixed>> as check(), with status "done" and the reference of the new booking
     */
    public function save(Business $business, array $rows, array $rooms, string $order, string $today, User $user): array
    {
        $plans = $this->plan($business, $rows, $rooms, $order, $today);
        $this->remember($business, $rooms);

        return array_map(function (array $plan, array $row) use ($business, $today, $user): array {
            $data = $plan['data'] ?? null;
            unset($plan['data']);
            if ($plan['status'] !== 'ready' && ! ($plan['status'] === 'same' && $row['accept'])) {
                return $plan;
            }
            if ($row['seen'] !== null && abs($row['seen'] - $plan['total']) >= 0.05) {
                return ['status' => 'problem', 'reason' => 'The price was changed while this window was open. Upload this row again.'] + $plan;
            }
            try {
                $booking = $this->bookings->save($business, $data, $today, $user);
            } catch (ValidationException $e) {
                return ['status' => 'problem', 'reason' => collect($e->errors())->flatten()->first()] + $plan;
            } catch (\Throwable $e) {
                report($e);

                return ['status' => 'problem', 'reason' => 'This booking could not be added. Upload this row again.'] + $plan;
            }

            return ['status' => 'done', 'reason' => null, 'reference' => HotelBooking::reference($booking->number)] + $plan;
        }, $plans, $rows);
    }

    /** @return list<array<string, mixed>> one per row, with the data for HotelBookingService::save() when it can be added */
    private function plan(Business $business, array $rows, array $rooms, string $order, string $today): array
    {
        $typeOf = [];
        foreach ($rooms as $room) {
            $typeOf['n'.$this->name($room['name'])] = (int) ($room['type_id'] ?? 0);
        }
        $context = [
            'types'    => HotelRoomType::where('business_id', $business->id)->pluck('name', 'id'),
            'numbers'  => HotelRoom::where('business_id', $business->id)->pluck('name')->mapWithKeys(fn (string $n) => ['n'.$this->name($n) => true]),
            'packages' => HotelPackage::where('business_id', $business->id)->get()->keyBy(fn (HotelPackage $p) => 'n'.$this->name($p->name)),
            'currency' => strtoupper(trim((string) $business->getSetting('business.currency', ''))),
            'typeOf'   => $typeOf,
            'order'    => $order,
            'today'    => $today,
        ];

        $plans = array_map(function (array $row) use ($context, $order): array {
            $plan = ['line' => $row['line'], 'status' => 'ready', 'reason' => null, 'guest_name' => $row['guest_name'], 'check_in' => null, 'check_out' => null];
            try {
                return $this->parse($row, $context) + $plan;
            } catch (ValidationException $e) {
                return ['status' => $e->errors()['skip'] ?? false ? 'skipped' : 'problem', 'reason' => collect($e->errors())->flatten()->first(),
                    'check_in' => $this->date($row['check_in'], $order), 'check_out' => $this->date($row['check_out'], $order)] + $plan;
            }
        }, $rows);

        $good = array_filter($plans, fn (array $p) => isset($p['data']));
        if (! $good) {
            return $plans;
        }
        $from = min(array_column($good, 'check_in'));
        $to = max(array_column($good, 'check_out'));
        $types = $this->availability->byType($business->id, $from, $to, $today);
        $rates = $this->settings->rates($business);
        $refs = $this->savedRefs($business, $good);
        $stays = $this->savedStays($business, $from, $to);

        foreach ($good as $i => $plan) {
            $data = $plan['data'];
            $ref = $data['source']['ref'] ?? null;
            $refKey = $ref ? $data['source']['key'].'|'.mb_strtolower($ref) : null;
            if ($refKey && isset($refs[$refKey])) {
                $plans[$i] = ['status' => 'added', 'reason' => $refs[$refKey]] + $plan;
                unset($plans[$i]['data']);

                continue;
            }
            try {
                $plan = $this->price($business, $plan, $types, $rates);
            } catch (ValidationException $e) {
                $plans[$i] = ['status' => 'problem', 'reason' => collect($e->errors())->flatten()->first()] + $plan;
                unset($plans[$i]['data']);

                continue;
            }
            $stayKey = $this->stayKey($plan['guest_name'], $plan['check_in'], $plan['check_out'], $data['lines'][0]['room_type_id']);
            // Two bookings with their own website number are two bookings
            $twin = collect($stays[$stayKey] ?? [])->first(fn (array $s) => ! $refKey || ! $s['ref']);
            if ($twin) {
                $plan = ['status' => 'same', 'reason' => "Same guest, dates and room as {$twin['text']}."] + $plan;
            } else {
                // The next rows find these rooms taken
                foreach ($this->availability->nights($plan['check_in'], $plan['check_out']) as $night) {
                    $types[$data['lines'][0]['room_type_id']]['nights'][$night]['free'] -= $data['lines'][0]['rooms'];
                }
            }
            if ($refKey) {
                $refs[$refKey] = "Same booking number as row {$plan['line']} of the file. Add other rooms with Change in that booking.";
            }
            $stays[$stayKey][] = ['ref' => $ref, 'text' => "row {$plan['line']} of the file"];
            $plans[$i] = $plan;
        }

        return $plans;
    }

    /**
     * Read one row. Throws with the first thing that is wrong.
     *
     * @param array<string, mixed> $row
     * @param array<string, mixed> $context
     * @return array<string, mixed>
     */
    private function parse(array $row, array $context): array
    {
        if (preg_match('/cancel|no[\s_-]?show/i', $row['status'])) {
            $this->fail("The status in the file is \"{$row['status']}\".", 'skip');
        }
        foreach (['guest_name' => 'guest name', 'check_in' => 'arrival', 'check_out' => 'departure', 'room' => 'room type'] as $key => $label) {
            if ($row[$key] === '') {
                $this->fail("The $label is empty.");
            }
        }
        $roomKey = 'n'.$this->name($row['room']);
        if (! isset($context['typeOf'][$roomKey])) {
            $this->fail("Choose a room type for \"{$row['room']}\".");
        }
        $typeId = $context['typeOf'][$roomKey];
        if ($typeId === 0) {
            $this->fail("You chose to skip \"{$row['room']}\".", 'skip');
        }
        if (! isset($context['types'][$typeId])) {
            $this->fail('This room type was deleted. Match the rooms again.');
        }

        foreach (['phone' => 'phone number', 'ref' => 'website booking number', 'id_number' => 'ID or passport number'] as $key => $label) {
            if (preg_match('/^\d(?:[.,]\d+)?E\+?\d+$/i', $row[$key])) {
                $this->fail("Excel changed the $label to {$row[$key]}. Format that column as text and enter it again.");
            }
        }
        Validator::make($row, [
            'guest_name' => ['max:120'], 'phone' => ['max:40'], 'email' => ['email', 'max:160'],
            'id_number' => ['max:60'], 'nationality' => ['max:80'], 'ref' => ['max:60'],
        ], [], ['guest_name' => 'guest name', 'phone' => 'phone number', 'id_number' => 'ID or passport number', 'ref' => 'website booking number'])->validate();

        $dates = [];
        foreach (['check_in' => 'arrival', 'check_out' => 'departure'] as $key => $label) {
            $dates[$key] = $this->date($row[$key], $context['order']) ?? $this->fail("The $label date \"{$row[$key]}\" is not a date. Write it like 2027-01-31.");
        }
        if ($dates['check_in'] < $context['today']) {
            $this->fail('The arrival date has passed.');
        }
        if ($dates['check_in'] > CarbonImmutable::parse($context['today'])->addYears(self::MAX_YEARS_AHEAD)->format('Y-m-d')) {
            $this->fail('The arrival is more than '.self::MAX_YEARS_AHEAD.' years ahead. Check the date.');
        }
        if ($dates['check_out'] <= $dates['check_in']) {
            $this->fail('The departure must be after the arrival.');
        }
        if (CarbonImmutable::parse($dates['check_in'])->diffInDays($dates['check_out']) > HotelBooking::MAX_NIGHTS) {
            $this->fail('A stay can be '.HotelBooking::MAX_NIGHTS.' nights at most.');
        }

        $package = null;
        if (! in_array($this->letters($row['package']), ['', 'none', 'no', 'nopackage', 'roomonly'], true) || isset($context['packages']['n'.$this->name($row['package'])])) {
            $package = $context['packages']['n'.$this->name($row['package'])] ?? $this->fail("You have no package called \"{$row['package']}\".");
        }
        $notes = trim((isset($context['numbers'][$roomKey]) && $this->name($context['types'][$typeId]) !== $this->name($row['room']) ? "Room {$row['room']}\n" : '').$row['notes']);
        if (mb_strlen($notes) > 1000) {
            $this->fail('The notes are longer than 1000 letters.');
        }

        return $dates + [
            'guest_name' => $row['guest_name'],
            'data' => $dates + [
                'lines'      => [['room_type_id' => $typeId, 'rooms' => $this->count($row['rooms'], 'rooms') ?? 1, 'guests' => $this->count($row['guests'], 'guests')]],
                'package'    => $package,
                'package_id' => $package?->id,
                'company_id' => null,
                'source'     => $this->source($row, $context['currency']),
                'guest'      => ['name' => $row['guest_name']] + array_map(fn (string $v) => $v === '' ? null : $v,
                    ['phone' => $row['phone'], 'email' => $row['email'], 'id_number' => $row['id_number'], 'nationality' => $row['nationality']]),
                'notes'      => $notes === '' ? null : $notes,
            ],
        ];
    }

    /** @param array<string, mixed> $row @return array{key: string, name: ?string, ref: ?string, price: ?float, paid: float} price null: the hotel's own */
    private function source(array $row, string $currency): array
    {
        $key = $row['source'] === '' ? 'direct' : (self::SOURCES[$this->letters($row['source'])] ?? 'other');
        $price = $this->money($row['price'], 'website price', $currency);
        $paid = $this->money($row['paid'], 'amount paid on the website', $currency) ?? 0.0;
        if ($key === 'direct') {
            if ($price || $paid > 0 || $row['ref'] !== '') {
                $this->fail('The row has a website price, payment or booking number. Write the website under Booked from.');
            }

            return ['key' => 'direct', 'name' => null, 'ref' => null, 'price' => null, 'paid' => 0.0];
        }
        if ($key === 'other' && ($this->letters($row['source']) === 'other' || mb_strlen($row['source']) > 60)) {
            $this->fail('Write the name of the website under Booked from.');
        }

        return ['key' => $key, 'name' => $key === 'other' ? $row['source'] : null, 'ref' => $row['ref'] === '' ? null : $row['ref'], 'price' => $price, 'paid' => $paid];
    }

    /**
     * Check the free rooms and guests, and work out the price like HotelBookingService::save() does.
     *
     * @param array<string, mixed> $plan
     * @param array<int, array<string, mixed>> $types for all rows
     * @param array<string, mixed> $rates
     * @return array<string, mixed>
     */
    private function price(Business $business, array $plan, array $types, array $rates): array
    {
        $data = $plan['data'];
        $package = $data['package'];
        unset($data['package']);
        $line = &$data['lines'][0];
        $typeId = $line['room_type_id'];
        $nights = $this->availability->nights($plan['check_in'], $plan['check_out']);
        $own = [$typeId => ['nights' => array_intersect_key($types[$typeId]['nights'], array_flip($nights))] + $types[$typeId]];
        $assumed = $line['guests'] === null;
        $line['guests'] ??= $line['rooms'] * min(2, $types[$typeId]['type']->max_guests); // as the booking window starts with
        $line['charge_extra'] = ! $assumed; // no charge for guests that the file does not mention
        $this->availability->ensureFree([$typeId => $line['rooms']], $own);
        $lines = $this->bookings->priceLines([$typeId => $line], $own);
        ['rooms' => $rooms, 'guests' => $guests] = $line;
        unset($line); // the reference
        $packageTotal = $this->bookings->packageTotal($package, $lines, count($nights));

        $booking = new HotelBooking(['business_id' => $business->id] + $rates);
        if ($data['source']['key'] !== 'direct' && ! $data['source']['price']) {
            $total = round($lines[0]['total'] + $packageTotal, 2);
            $data['source']['price'] = round($total + array_sum(array_column($booking->addOns($total), 'amount')), 2);
        }
        $this->sources->set($booking, $data['source']);
        $this->sources->price($booking, $lines, $packageTotal);
        $data += ['total' => (float) $booking->total, 'bill_total' => $booking->bill()['total']];

        return ['data' => $data] + $plan + [
            'type_name'      => $types[$typeId]['type']->name,
            'rooms'          => $rooms,
            'guests'         => $guests,
            'guests_assumed' => $assumed, // the file does not say how many
            'package_name'   => $package?->name,
            'source'         => $booking->fromWebsite() ? $booking->sourceName() : null,
            'ref'            => $booking->source_ref,
            'total'          => $data['bill_total'],
            'paid'           => (float) $booking->source_paid,
        ];
    }

    // ── Bookings that are in the system already ─────────────────────────────

    /** @param array<int, array<string, mixed>> $plans @return array<string, string> why it is not added, per website and booking number */
    private function savedRefs(Business $business, array $plans): array
    {
        $refs = array_values(array_unique(array_filter(array_map(fn (array $p) => mb_strtolower((string) $p['data']['source']['ref']), $plans))));

        return $refs === [] ? [] : HotelBooking::where('business_id', $business->id)->whereIn(DB::raw('LOWER(source_ref)'), $refs)->get()->mapWithKeys(fn (HotelBooking $b) => [
            $b->source.'|'.mb_strtolower($b->source_ref) => 'Is in the system as '.HotelBooking::reference($b->number)
                .match ($b->status) { 'cancelled' => ' (cancelled)', 'no_show' => ' (did not come)', default => '' }.'.',
        ])->all();
    }

    /** @return array<string, list<array{ref: ?string, text: string}>> */
    private function savedStays(Business $business, string $from, string $to): array
    {
        $stays = [];
        $bookings = HotelBooking::with('lines')->where('business_id', $business->id)->whereIn('status', ['confirmed', 'checked_in'])
            ->whereDate('check_in', '>=', $from)->whereDate('check_in', '<', $to)->get();
        foreach ($bookings as $b) {
            foreach ($b->lines as $line) {
                $stays[$this->stayKey($b->guest_name, $b->check_in->format('Y-m-d'), $b->check_out->format('Y-m-d'), (int) $line->room_type_id)][]
                    = ['ref' => $b->source_ref, 'text' => HotelBooking::reference($b->number)];
            }
        }

        return $stays;
    }

    private function stayKey(string $guest, string $in, string $out, int $typeId): string
    {
        return implode('|', [$this->name($guest), $in, $out, $typeId]);
    }

    // ── Reading what people type ────────────────────────────────────────────

    private function name(string $text): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $text)));
    }

    private function letters(string $text): string
    {
        return preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower($text));
    }

    private function count(string $text, string $what): ?int
    {
        if ($text === '') {
            return null;
        }
        if (! preg_match('/^\d{1,4}$/', $text) || (int) $text < 1) {
            $this->fail("The number of $what \"$text\" is not a number from 1.");
        }

        return (int) $text;
    }

    /** "11,000.50", "11.000,50", "Rs 11000" and "11000 LKR". Another currency is refused: its number would be a wrong price. */
    private function money(string $text, string $what, string $currency): ?float
    {
        $text = preg_replace('/[\s\x{00A0}\x{202F}]+/u', '', $text);
        if ($text === '') {
            return null;
        }
        $bad = fn () => $this->fail("The $what \"$text\" is not a number.");
        if (! preg_match('/^([^\d.,-]*\.?)(\d[\d.,]*)([^\d]*)$/u', $text, $m)) {
            $bad();
        }
        $sign = strtoupper(trim($m[1].$m[3], './-'));
        $own = array_filter([$currency, ['USD' => '$', 'EUR' => '€', 'GBP' => '£', 'LKR' => 'RS', 'INR' => 'RS', 'PKR' => 'RS', 'NPR' => 'RS'][$currency] ?? '', $currency === 'INR' ? '₹' : '']);
        if ($sign !== '' && ! in_array($sign, $own, true)) {
            $this->fail("The $what is in $sign. Change it to ".($currency ?: 'your own currency').' first.');
        }
        $number = match (1) {
            preg_match('/^[1-9]\d{0,2}(\.\d{3})+$/', $m[2]) => str_replace('.', '', $m[2]), // 11.000 is eleven thousand
            preg_match('/^(\d+|\d{1,3}(,\d{2,3})*,\d{3})(\.\d+)?$/', $m[2]) => str_replace(',', '', $m[2]),
            preg_match('/^(\d+|\d{1,3}(\.\d{3})+)(,\d{1,2})$/', $m[2]) => strtr($m[2], ['.' => '', ',' => '.']),
            default => $bad(),
        };
        if ((float) $number > 99999999) {
            $this->fail("The $what is too high.");
        }

        return round((float) $number, 2);
    }

    /**
     * How dates like 02/01/2027 are written: a number over 12 tells it. Null when it can be both,
     * with an example to ask the user about.
     *
     * @param list<array<string, mixed>> $rows
     * @return array{0: ?string, 1: ?string}
     */
    private function dateOrder(array $rows): array
    {
        $seen = ['dmy' => false, 'mdy' => false];
        $example = null;
        foreach ($rows as $row) {
            foreach ([$row['check_in'], $row['check_out']] as $text) {
                if (! preg_match('#^(\d{1,2})([/\- ])(\d{1,2})\2(\d{4}|\d{2})$#', $this->dayOnly($text), $m)) {
                    continue;
                }
                $seen['dmy'] = $seen['dmy'] || $m[1] > 12;
                $seen['mdy'] = $seen['mdy'] || $m[3] > 12;
                if ($m[1] <= 12 && $m[3] <= 12 && ($example === null || $m[1] !== $m[3])) {
                    $example ??= $m[0];
                }
            }
        }
        if ($seen['dmy'] !== $seen['mdy']) {
            return [$seen['dmy'] ? 'dmy' : 'mdy', null];
        }

        return $example === null ? ['dmy', null] : [null, $example];
    }

    private function dayOnly(string $text): string
    {
        return trim(preg_replace('/[T\s]+\d{1,2}:\d{2}.*$/i', '', trim($text)));
    }

    /** Y-m-d, or null when it is not a date. */
    private function date(string $text, string $order): ?string
    {
        $text = $this->dayOnly($text);
        if (preg_match('/^[2-9]\d{4}(\.\d+)?$/', $text)) { // how Excel stores a date
            return CarbonImmutable::create(1899, 12, 30)->addDays((int) $text)->format('Y-m-d');
        }
        $month = fn (string $word) => ($i = array_search(strtolower(substr($word, 0, 3)), self::MONTHS, true)) === false ? 0 : $i + 1;
        [$y, $m, $d] = match (1) {
            preg_match('#^(\d{4})[-/.](\d{1,2})[-/.](\d{1,2})$#', $text, $p) => [$p[1], $p[2], $p[3]],
            preg_match('#^(\d{1,2})\.(\d{1,2})\.(\d{4}|\d{2})$#', $text, $p) => [$p[3], $p[2], $p[1]], // with dots the day is first
            preg_match('#^(\d{1,2})([/\- ])(\d{1,2})\2(\d{4}|\d{2})$#', $text, $p) => $order === 'dmy' ? [$p[4], $p[3], $p[1]] : [$p[4], $p[1], $p[3]],
            preg_match('#^(?:[a-z]{3,9},?\s+)?(\d{1,2})(?:st|nd|rd|th)?[\s/-]+([a-z]{3,9})\.?,?[\s/-]+(\d{4}|\d{2})$#i', $text, $p) => [$p[3], $month($p[2]), $p[1]],
            preg_match('#^(?:[a-z]{3,9},?\s+)?([a-z]{3,9})\.?\s+(\d{1,2})(?:st|nd|rd|th)?,?\s+(\d{4})$#i', $text, $p) => [$p[3], $month($p[1]), $p[2]],
            default => [0, 0, 0],
        };
        $y = (int) $y + (strlen((string) $y) === 2 ? 2000 : 0);

        return checkdate((int) $m, (int) $d, $y) ? sprintf('%04d-%02d-%02d', $y, $m, $d) : null;
    }

    private function fail(string $message, string $key = 'file'): never
    {
        throw ValidationException::withMessages([$key => $message]);
    }
}
