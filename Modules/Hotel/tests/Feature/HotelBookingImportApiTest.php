<?php

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Pos\Http\Middleware\EnsureFeatureInPlan;
use Modules\Pos\Http\Middleware\EnsureSubscriptionSettled;

require_once __DIR__.'/../Support/pos_tables.php';

const HIM_API = '/api/v1/pos/hotel';

beforeEach(function () {
    $this->travelTo('2026-12-30 08:00:00');
    Schema::create('businesses', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('user_id');
        $t->string('name');
        $t->timestamps();
    });
    foreach (['hr_employees', 'business_members'] as $name) {
        Schema::create($name, function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->unsignedBigInteger('business_id');
            $t->string('role')->nullable();
            $t->json('permissions')->nullable();
            $t->string('status')->nullable();
            $t->timestamps();
        });
    }
    hotelPosTables();
    foreach ([
        'Hotel/database/migrations/2026_12_30_100000_create_hotel_rooms_table.php',
        'Hotel/database/migrations/2026_12_30_110000_add_hotel_room_types_and_rates.php',
        'Pos/database/migrations/2026_06_02_100000_create_pos_customers_table.php',
        'Pos/database/migrations/2026_12_30_115000_add_id_number_to_pos_customers_table.php',
        'Pos/database/migrations/2026_11_05_100000_add_normalized_phone_to_pos_customers_table.php', // filled by the CRM on save
        'CRM/database/migrations/2026_11_02_100000_create_crm_settings_table.php',
        'CRM/database/migrations/2026_11_05_100400_add_quotation_stock_check_to_crm_settings_table.php',
        'Hotel/database/migrations/2026_12_30_120000_create_hotel_bookings_tables.php',
        'Hotel/database/migrations/2026_12_31_100000_create_hotel_companies_tables.php',
        'Hotel/database/migrations/2026_12_31_110000_add_normal_total_to_hotel_booking_lines.php',
        'Hotel/database/migrations/2026_12_31_120000_create_hotel_invoices_tables.php',
        'Hotel/database/migrations/2026_12_31_130000_add_source_to_hotel_bookings.php',
        'Hotel/database/migrations/2026_12_31_140000_create_hotel_website_payouts_tables.php',
        'Hotel/database/migrations/2026_12_30_220000_create_hotel_special_prices_table.php',
        'Hotel/database/migrations/2026_12_30_230000_create_hotel_tours_tables.php',
        'Hotel/database/migrations/2026_12_30_130000_create_hotel_stays_table.php',
        'Hotel/database/migrations/2026_12_31_210000_add_guest_page_to_hotel_rooms.php',
        'Hotel/database/migrations/2026_12_31_190000_add_extra_guest_price_to_hotel.php',
        'Hotel/database/migrations/2026_12_31_200000_add_rooms_added_during_a_hotel_stay.php',
        'Hotel/database/migrations/2026_12_30_180000_create_hotel_cleanings_table.php',
        'Hotel/database/migrations/2026_12_30_140000_create_hotel_bill_tables.php',
        'Hotel/database/migrations/2027_01_01_100000_add_stock_to_hotel_charge_items.php',
        'Hotel/database/migrations/2027_01_01_120000_add_cost_to_hotel_stock.php',
        'Hotel/database/migrations/2026_12_30_150000_create_hotel_payments_table.php',
        'Hotel/database/migrations/2026_12_31_150000_add_currency_to_hotel_payments.php',
        'Hotel/database/migrations/2026_12_31_160000_add_change_to_hotel_payments.php',
        'Hotel/database/migrations/2026_12_30_160000_add_service_charge_and_tax_to_hotel_bookings.php',
        'Hotel/database/migrations/2026_12_30_170000_create_hotel_restaurant_bills_table.php',
        'Hotel/database/migrations/2026_12_30_210000_add_registration_details_to_hotel_guests.php',
    ] as $file) {
        (require base_path("Modules/$file"))->up();
    }

    DB::table('businesses')->insert([['id' => 3, 'user_id' => 1, 'name' => 'Sea View'], ['id' => 4, 'user_id' => 2, 'name' => 'Hill Top']]);
    DB::table('hotel_room_types')->insert([
        ['id' => 1, 'business_id' => 3, 'name' => 'Double', 'max_guests' => 2, 'price_per_night' => 100],
        ['id' => 2, 'business_id' => 3, 'name' => 'Family', 'max_guests' => 4, 'price_per_night' => 200],
        ['id' => 9, 'business_id' => 4, 'name' => 'Double', 'max_guests' => 2, 'price_per_night' => 50],
    ]);
    DB::table('hotel_rooms')->insert([
        ['id' => 1, 'business_id' => 3, 'name' => '101', 'room_type_id' => 1],
        ['id' => 2, 'business_id' => 3, 'name' => '102', 'room_type_id' => 1],
        ['id' => 3, 'business_id' => 3, 'name' => '201', 'room_type_id' => 2],
    ]);
    DB::table('hotel_packages')->insert([
        ['id' => 1, 'business_id' => 3, 'name' => 'Breakfast', 'price' => 10, 'charge_per' => 'person'],
        ['id' => 2, 'business_id' => 3, 'name' => 'Parking', 'price' => 5, 'charge_per' => 'room'],
    ]);
    $this->withoutMiddleware([EnsureSubscriptionSettled::class, EnsureFeatureInPlan::class]);
    $this->withHeader('X-Business-Id', '3');
    himActAs(1);
});

function himActAs(int $id): void
{
    $user = new User();
    $user->id = $id;
    test()->actingAs($user, 'sanctum');
}

const HIM_HEAD = 'Guest name,Arrival,Departure,Room type,Number of rooms,Number of guests,Package,Phone,Email,ID or passport,Nationality,Booked from,Website booking number,Website price,Paid on website,Notes';

function himRead(string $csv, string $name = 'bookings.csv')
{
    return test()->postJson(HIM_API.'/booking-import/read', ['name' => $name, 'content' => base64_encode($csv)]);
}

/** Read the rows and check or save them, with the rooms as they were matched. */
function himSend(string $csv, string $to = '/check', array $rooms = [], array $row = [])
{
    $read = himRead($csv)->assertOk()->json('data');
    $match = array_map(fn (array $r) => ['name' => $r['name'], 'type_id' => array_key_exists($r['name'], $rooms) ? $rooms[$r['name']] : $r['type_id']], $read['rooms']);

    return test()->postJson(HIM_API.'/booking-import'.$to, ['rows' => array_map(fn (array $r) => $row + $r, $read['rows']), 'rooms' => $match, 'date_order' => $read['date_order'] ?? 'dmy']);
}

it('matches the rooms of the file by name, room number and similar name, and remembers the choice', function () {
    $csv = "Guest name,Arrival,Departure,Room type,Colour\nA,2027-01-10,2027-01-11, double ,x\nB,2027-01-10,2027-01-11,201,x\nC,2027-01-10,2027-01-11,Large Family Room - Sea View,x\nD,2027-01-10,2027-01-11,Penthouse,x\nE,2027-01-12,2027-01-13,DOUBLE,x\n";
    $data = himRead($csv)->assertOk()->json('data');
    expect($data['rooms'])->toBe([
        ['name' => 'double', 'count' => 2, 'type_id' => 1, 'how' => 'same', 'suggestion' => null],
        ['name' => '201', 'count' => 1, 'type_id' => 2, 'how' => 'room', 'suggestion' => null],
        ['name' => 'Large Family Room - Sea View', 'count' => 1, 'type_id' => null, 'how' => null, 'suggestion' => 2],
        ['name' => 'Penthouse', 'count' => 1, 'type_id' => null, 'how' => null, 'suggestion' => null],
    ])->and($data['ignored'])->toBe(['Colour'])->and($data['date_order'])->toBe('dmy');

    // Nothing is remembered or saved by a check
    $rows = himSend($csv, '/check', ['Large Family Room - Sea View' => 1, 'Penthouse' => null])->assertOk()->json('data');
    expect(array_column($rows, 'status'))->toBe(['ready', 'ready', 'ready', 'skipped', 'ready'])
        ->and(DB::table('hotel_bookings')->count())->toBe(0)->and(DB::table('settings')->count())->toBe(0);

    himSend($csv, '', ['Large Family Room - Sea View' => 1, 'Penthouse' => null])->assertOk();
    expect(DB::table('hotel_bookings')->count())->toBe(4)
        ->and(DB::table('hotel_bookings')->where('guest_name', 'B')->value('notes'))->toBe('Room 201')
        ->and(DB::table('hotel_bookings')->where('guest_name', 'A')->value('notes'))->toBeNull();
    expect(array_map(fn ($r) => [$r['type_id'], $r['how']], himRead($csv)->json('data.rooms')))->toBe([[1, 'saved'], [2, 'saved'], [1, 'saved'], [null, 'skip']]);
});

it('adds a booking with every detail of our sample file', function () {
    DB::table('settings')->insert(['scope_id' => 3, 'scope_type' => (new Modules\Business\Models\Business)->getMorphClass(), 'key' => 'business.currency', 'value' => 'LKR', 'value_type' => 'string']);
    $csv = HIM_HEAD."\nNimal,2027-01-10,2027-01-12,Family,1,3,breakfast,+94771234567,n@example.com,901V,Sri Lankan,Booking.com,4711,\"Rs. 50,000.50\",20000,Late\nSaman,2027-01-10,2027-01-12,Double,,,Breakfast,,,,,,,,,\n";
    $rows = himSend($csv, '')->assertOk()->json('data');
    expect($rows[0])->toMatchArray(['status' => 'done', 'reference' => 'BK-0001', 'source' => 'Booking.com', 'total' => 50000.5, 'paid' => 20000, 'guests' => 3, 'guests_assumed' => false])
        // Two guests: 2 nights of 100, breakfast 10 per person
        ->and($rows[1])->toMatchArray(['status' => 'done', 'reference' => 'BK-0002', 'total' => 240, 'guests' => 2, 'guests_assumed' => true, 'source' => null]);
    $this->assertDatabaseHas('hotel_bookings', ['number' => 1, 'source' => 'booking_com', 'source_ref' => '4711', 'source_price' => 50000.5, 'source_paid' => 20000, 'package_id' => 1, 'notes' => 'Late', 'guest_phone' => '+94771234567']);
    $this->assertDatabaseHas('pos_customers', ['name' => 'Nimal', 'email' => 'n@example.com', 'id_number' => '901V', 'nationality' => 'Sri Lankan']);
    expect(DB::table('hotel_payments')->count())->toBe(0);
});

it('uses the own price with service charge when a website booking has no price, like the window', function () {
    $this->putJson(HIM_API.'/billing', ['service_percent' => 10, 'tax_rule_ids' => []])->assertOk();
    $rows = himSend("Guest name,Arrival,Departure,Room type,Booked from\nA,2027-01-10,2027-01-12,Double,Agoda\nB,2027-01-10,2027-01-12,Double,\nC,2027-01-10,2027-01-12,Family,Lanka Stays\n", '')->json('data');
    expect(array_column($rows, 'total'))->toEqual([220, 220, 440])->and(array_column($rows, 'source'))->toBe(['Agoda', null, 'Lanka Stays']);
});

it('never gives the last room to two rows, and other rows still go in', function () {
    $csv = "Guest name,Arrival,Departure,Room type\nA,2027-01-10,2027-01-12,Family\nB,2027-01-11,2027-01-13,Family\nC,2027-01-12,2027-01-13,Family\n";
    $check = himSend($csv)->json('data');
    expect(array_column($check, 'status'))->toBe(['ready', 'problem', 'ready'])
        ->and($check[1]['reason'])->toBe('Family: no rooms are free on the night of 11 Jan 2027.');
    expect(array_column(himSend($csv, '')->json('data'), 'status'))->toBe(['done', 'problem', 'done']);
});

it('skips a website number that is in the system and asks about a booking that looks the same', function () {
    $csv = "Guest name,Arrival,Departure,Room type,Booked from,Website booking number,Website price\nA,2027-01-10,2027-01-12,Double,Agoda,x1,100\nA,2027-02-10,2027-02-12,Double,,,\n";
    himSend($csv, '')->assertOk();
    $again = himSend(str_replace('x1', 'X1', $csv))->json('data');
    expect($again[0])->toMatchArray(['status' => 'added', 'reason' => 'Is in the system as BK-0001.'])
        ->and($again[1])->toMatchArray(['status' => 'same', 'reason' => 'Same guest, dates and room as BK-0002.']);

    expect(array_column(himSend($csv, '')->json('data'), 'status'))->toBe(['added', 'same'])->and(DB::table('hotel_bookings')->count())->toBe(2);
    expect(array_column(himSend($csv, '', [], ['accept' => true])->json('data'), 'status'))->toBe(['added', 'done'])->and(DB::table('hotel_bookings')->count())->toBe(3);

    // Twice in one file. Another website number makes it another booking
    $file = "Guest name,Arrival,Departure,Room type,Booked from,Website booking number,Website price\nB,2027-03-10,2027-03-12,Double,Agoda,y1,100\nB,2027-03-10,2027-03-12,Double,Agoda,y2,100\nB,2027-03-10,2027-03-12,Family,Agoda,y1,100\nB,2027-03-10,2027-03-12,Double,,,\n";
    expect(array_column(himSend($file)->json('data'), 'status'))->toBe(['ready', 'ready', 'added', 'problem']);
});

it('tells what is wrong with a row', function (string $cells, string $reason) {
    $head = 'Guest name,Arrival,Departure,Room type,Number of rooms,Number of guests,Package,Phone,Email,Booked from,Website booking number,Website price,Paid on website,Status';
    $row = himSend("$head\n$cells\n")->assertOk()->json('data.0');
    expect($row['status'])->toBeIn(['problem', 'skipped'])->and($row['reason'])->toContain($reason);
})->with([
    [',2027-01-10,2027-01-12,Double', 'guest name is empty'],
    ['A,2027-01-10,2027-01-12,', 'room type is empty'],
    ['A,2027-01-10,2027-01-12,Penthouse', 'skip "Penthouse"'],
    ['A,2026-12-29,2027-01-12,Double', 'has passed'],
    ['A,2027-01-10,2027-01-10,Double', 'after the arrival'],
    ['A,2027-02-30,2027-03-02,Double', 'not a date'],
    ['A,2072-01-10,2072-01-12,Double', 'years ahead'],
    ['A,2027-01-10,2027-01-12,Double,1,3', 'enter from 1 to 2 guests'],
    ['A,2027-01-10,2027-01-12,Double,3', 'only 2 rooms are free'],
    ['A,2027-01-10,2027-01-12,Double,two', 'number of rooms'],
    ['A,2027-01-10,2027-01-12,Double,1,1,Dinner', 'no package called "Dinner"'],
    ['A,2027-01-10,2027-01-12,Double,1,1,,9.47712E+10', 'Excel changed the phone number'],
    ['A,2027-01-10,2027-01-12,Double,1,1,,,wrong', 'email'],
    ['A,2027-01-10,2027-01-12,Double,1,1,,,,,,500', 'Booked from'],
    ['A,2027-01-10,2027-01-12,Double,1,1,,,,Agoda,,100 USD', 'is in USD'],
    ['A,2027-01-10,2027-01-12,Double,1,1,,,,Agoda,,abc', 'not a number'],
    ['A,2027-01-10,2027-01-12,Double,1,1,,,,Agoda,,100,200', 'cannot be more than the price'],
    ['A,2027-01-10,2027-01-12,Double,1,1,,,,Agoda,,100,,cancelled_by_guest', 'cancelled_by_guest'],
]);

it('reads dates in many forms and asks when day and month are not clear', function () {
    $read = fn (string ...$dates) => himRead("Guest;Check-in;Check-out;Room\n".implode("\n", array_map(fn ($d) => "A;$d;$d;Double", $dates)))->assertOk()->json('data');
    expect($read('02/01/2027', '15/01/2027')['date_order'])->toBe('dmy')
        ->and($read('02/01/2027', '01/15/2027')['date_order'])->toBe('mdy')
        ->and($read('02/01/2027'))->toMatchArray(['date_order' => null, 'date_example' => '02/01/2027'])
        ->and($read('13/01/2027', '01/13/2027', '02/01/2027')['date_order'])->toBeNull();

    $service = app(Modules\Hotel\Services\HotelBookingImportService::class);
    $date = fn (string $text, string $order = 'dmy') => (fn () => $this->date($text, $order))->call($service);
    foreach (['2/1/2027', '02-01-27', '02.01.2027', '2027/01/02', '2027-01-02 14:00:00', '2027-01-02T14:00', '2 Jan 2027', '2nd January, 2027', '02-Jan-27', 'Sat, 2 Jan 2027', 'January 2, 2027', '46389', '46389.58'] as $text) {
        expect($date($text))->toBe('2027-01-02', $text);
    }
    expect($date('1/2/2027', 'mdy'))->toBe('2027-01-02')->and($date('02.01.2027', 'mdy'))->toBe('2027-01-02')->and($date('soon'))->toBeNull();

    $money = fn (string $text) => (fn () => $this->money($text, 'price', 'LKR'))->call($service);
    foreach (['11000.5' => 11000.5, '11,000.50' => 11000.5, '11.000,50' => 11000.5, '11000,5' => 11000.5, '11.000' => 11000.0, '11,000' => 11000.0, '1,10,000' => 110000.0, 'Rs. 11000' => 11000.0, '11 000 LKR' => 11000.0, '' => null] as $text => $value) {
        expect($money((string) $text))->toBe($value, (string) $text);
    }
});

it('reads an Excel file', function () {
    $sheet = new PhpOffice\PhpSpreadsheet\Spreadsheet();
    $sheet->getActiveSheet()->fromArray([['Guest name', 'Arrival', 'Departure', 'Room type'], ['A', 46397, 46399, 'Double']]);
    $sheet->getActiveSheet()->getStyle('B2:C2')->getNumberFormat()->setFormatCode('dd/mm/yyyy');
    $path = tempnam(sys_get_temp_dir(), 'him');
    (new PhpOffice\PhpSpreadsheet\Writer\Xlsx($sheet))->save($path);
    $rows = himRead(file_get_contents($path), 'Book.XLSX')->assertOk()->json('data.rows');
    unlink($path);
    $res = $this->postJson(HIM_API.'/booking-import/check', ['rows' => $rows, 'rooms' => [['name' => 'Double', 'type_id' => 1]], 'date_order' => 'dmy'])->assertOk();
    expect($res->json('data.0'))->toMatchArray(['status' => 'ready', 'check_in' => '2027-01-10', 'check_out' => '2027-01-12']);
});

it('refuses files it cannot use', function () {
    himRead("Guest name,Arrival\nA,2027-01-10\n")->assertUnprocessable()->assertJsonPath('errors.file.0', 'These columns are missing: Departure, Room type. Use the column names of our sample file.');
    himRead('x', 'photo.png')->assertUnprocessable();
    himRead("Guest name,Arrival,Departure,Room type\n")->assertJsonPath('errors.file.0', 'The file has a header row but no bookings.');
    himRead("Guest name,Arrival,Departure,Room type\n".str_repeat("A,2027-01-10,2027-01-12,Double\n", 501))->assertUnprocessable();
});

it('does not add a booking at another price than the user saw', function () {
    $csv = "Guest name,Arrival,Departure,Room type\nA,2027-01-10,2027-01-12,Double\n";
    expect(himSend($csv, '', [], ['seen' => 180])->json('data.0'))->toMatchArray(['status' => 'problem', 'total' => 200])
        ->and(DB::table('hotel_bookings')->count())->toBe(0);
    expect(himSend($csv, '', [], ['seen' => 200])->json('data.0.status'))->toBe('done');
});

it('keeps hotels apart and needs the bookings permission', function () {
    // A room type of another hotel
    expect(himSend("Guest name,Arrival,Departure,Room type\nA,2027-01-10,2027-01-12,X\n", '/check', ['X' => 9])->json('data.0.status'))->toBe('problem');
    DB::table('business_members')->insert(['user_id' => 5, 'business_id' => 3, 'role' => 'staff', 'permissions' => json_encode(['hotel_front_desk']), 'status' => 'active']);
    himActAs(5);
    himRead('x')->assertForbidden();
    $this->postJson(HIM_API.'/booking-import', [])->assertForbidden();
});
