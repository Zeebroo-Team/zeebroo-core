<?php

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Pos\Http\Middleware\EnsureFeatureInPlan;
use Modules\Pos\Http\Middleware\EnsureSubscriptionSettled;

require_once __DIR__.'/../Support/pos_tables.php';

const HBK_API = '/api/v1/pos/hotel';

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
    hbkActAs(1);
});

function hbkActAs(int $id): void
{
    $user = new User();
    $user->id = $id;
    test()->actingAs($user, 'sanctum');
}

/** Two nights in one double room for two people, 10 to 12 January. */
function hbk(array $over = []): array
{
    return $over + [
        'check_in' => '2027-01-10', 'check_out' => '2027-01-12',
        'lines' => [['room_type_id' => 1, 'rooms' => 1, 'guests' => 2]],
        'package_id' => null, 'total' => 200, 'guest' => ['name' => 'Nimal', 'phone' => '0771'],
        'advance_amount' => 0, 'advance_method' => null, 'notes' => null,
    ];
}

function hbkLines(int $rooms, int $guests, int $type = 1): array
{
    return [['room_type_id' => $type, 'rooms' => $rooms, 'guests' => $guests]];
}

it('books rooms, numbers the booking and saves the guest as a customer', function () {
    $guest = ['name' => 'Nimal', 'phone' => '0771', 'email' => 'n@example.com', 'id_number' => '901234567V'];
    $res = $this->postJson(HBK_API.'/bookings', hbk(['guest' => $guest, 'advance_amount' => 50, 'advance_method' => 'cash']))->assertCreated();
    expect($res->json('data.reference'))->toBe('BK-0001')
        ->and($res->json('data.guest.id_number'))->toBe('901234567V')
        ->and($res->json('data.paid_total'))->toEqual(50);

    // Same name and phone: the same customer. An empty detail does not wipe the saved one.
    $second = $this->postJson(HBK_API.'/bookings', hbk())->assertCreated()->assertJsonPath('data.reference', 'BK-0002');
    expect($second->json('data.guest.email'))->toBe('n@example.com')->and(DB::table('pos_customers')->count())->toBe(1);

    expect($this->getJson(HBK_API.'/guests?q=9012')->json('data.*.name'))->toBe(['Nimal'])
        ->and($this->getJson(HBK_API.'/guests?q=%25')->json('data'))->toBe([]);
});

it('saves the optional details for the registration card', function () {
    $more = ['nationality' => 'Sri Lankan', 'birth_date' => '1990-02-28', 'address' => '12 Beach Road, Mirissa'];
    $guest = ['name' => 'Nimal', 'phone' => '0771'];
    $first = $this->postJson(HBK_API.'/bookings', hbk(['guest' => $guest + $more, 'vehicle_number' => 'CAB-1234']))->assertCreated()
        ->assertJsonPath('data.vehicle_number', 'CAB-1234');
    expect(array_intersect_key($first->json('data.guest'), $more))->toEqual($more);

    // The same guest again: the details are there, the vehicle is not
    $this->postJson(HBK_API.'/bookings', hbk())->assertCreated()->assertJsonPath('data.guest.birth_date', '1990-02-28')
        ->assertJsonPath('data.guest.address', $more['address'])->assertJsonPath('data.vehicle_number', null);
    expect($this->getJson(HBK_API.'/guests?q=Nimal')->json('data.0.nationality'))->toBe('Sri Lankan');

    // An app that does not know the vehicle keeps it; an empty one removes it
    $url = HBK_API.'/bookings/'.$first->json('data.id');
    $this->putJson($url, hbk())->assertOk()->assertJsonPath('data.vehicle_number', 'CAB-1234');
    $this->putJson($url, hbk(['vehicle_number' => null]))->assertOk()->assertJsonPath('data.vehicle_number', null);

    foreach (['2999-01-01', '28/02/1990'] as $bad) {
        $this->postJson(HBK_API.'/bookings', hbk(['guest' => $guest + ['birth_date' => $bad]]))->assertJsonValidationErrors(['guest.birth_date' => 'Check the date of birth.']);
    }
});

it('corrects the guest details without touching the stay, also after check-in', function () {
    $guest = ['name' => 'Nimal', 'phone' => '0771', 'email' => 'n@example.com', 'address' => 'Gale'];
    $id = $this->postJson(HBK_API.'/bookings', hbk(['guest' => $guest, 'notes' => 'Late']))->assertCreated()->json('data.id');
    $other = $this->postJson(HBK_API.'/bookings', hbk())->assertCreated()->json('data.id');
    $url = HBK_API."/bookings/$id/guest";

    DB::table('hotel_bookings')->where('id', $id)->update(['status' => 'checked_in']);
    // Empty removes, not sent keeps
    $this->putJson($url, ['guest' => ['name' => 'Nimal Perera', 'phone' => '0772', 'email' => null], 'vehicle_number' => 'CAB-1'])->assertOk()
        ->assertJsonPath('data.guest.name', 'Nimal Perera')->assertJsonPath('data.guest.email', null)->assertJsonPath('data.guest.address', 'Gale')
        ->assertJsonPath('data.vehicle_number', 'CAB-1')->assertJsonPath('data.notes', 'Late')
        ->assertJsonPath('data.status', 'checked_in')->assertJsonPath('data.total', 200);
    expect(DB::table('pos_customers')->count())->toBe(1)
        ->and(DB::table('hotel_bookings')->where('id', $other)->value('guest_name'))->toBe('Nimal Perera')
        ->and(DB::table('hotel_bookings')->where('id', $other)->value('vehicle_number'))->toBeNull();

    $this->putJson($url, ['guest' => ['name' => '']])->assertJsonValidationErrors('guest.name');
    $this->putJson($url, ['guest' => ['name' => 'Nimal', 'email' => 'nope']])->assertJsonValidationErrors('guest.email');
    foreach (['checked_out' => 200, 'cancelled' => 422, 'no_show' => 422] as $status => $code) {
        DB::table('hotel_bookings')->where('id', $id)->update(['status' => $status]);
        $this->putJson($url, ['guest' => ['name' => 'Nimal']])->assertStatus($code);
    }

    // The customer was deleted: the guest is saved again
    DB::table('hotel_bookings')->where('id', $id)->update(['status' => 'checked_in', 'pos_customer_id' => null]);
    DB::table('pos_customers')->delete();
    $this->putJson($url, ['guest' => ['name' => 'Kamal']])->assertOk()->assertJsonPath('data.guest.name', 'Kamal');
    expect(DB::table('pos_customers')->pluck('name')->all())->toBe(['Kamal']);

    DB::table('business_members')->insert(['user_id' => 8, 'business_id' => 3, 'role' => 'staff', 'status' => 'active', 'permissions' => json_encode(['hotel_rooms'])]);
    hbkActAs(8);
    $this->putJson($url, ['guest' => ['name' => 'Nimal']])->assertForbidden();
    DB::table('business_members')->update(['permissions' => json_encode(['hotel_front_desk'])]);
    $this->putJson($url, ['guest' => ['name' => 'Nimal']])->assertOk();
    hbkActAs(2);
    $this->withHeader('X-Business-Id', '4')->putJson($url, ['guest' => ['name' => 'Nimal']])->assertNotFound();
});

it('lists the paid services for a price check', function () {
    (require base_path('Modules/Hotel/database/migrations/2026_12_31_170000_add_kind_to_hotel_charge_items.php'))->up();
    DB::table('hotel_charge_items')->insert([
        ['id' => 1, 'business_id' => 3, 'name' => 'Laundry', 'price' => 5, 'kind' => 'paid'],
        ['id' => 2, 'business_id' => 3, 'name' => 'Towel', 'price' => 0, 'kind' => 'free'],
        ['id' => 3, 'business_id' => 3, 'name' => 'Iron', 'price' => 40, 'kind' => 'lend'],
        ['id' => 4, 'business_id' => 4, 'name' => 'Other hotel', 'price' => 9, 'kind' => 'paid'],
    ]);
    $this->getJson(HBK_API.'/price-items')->assertOk()->assertExactJson(['data' => [['id' => 1, 'name' => 'Laundry', 'price' => 5]]]);

    DB::table('business_members')->insert(['user_id' => 8, 'business_id' => 3, 'role' => 'staff', 'status' => 'active', 'permissions' => json_encode(['hotel_rooms'])]);
    hbkActAs(8);
    $this->getJson(HBK_API.'/price-items')->assertForbidden();
});

it('prices each night by its season and adds the package', function () {
    DB::table('hotel_seasons')->insert(['id' => 1, 'business_id' => 3, 'name' => 'Peak', 'start_date' => '2027-01-11', 'end_date' => '2027-01-20']);
    DB::table('hotel_season_prices')->insert(['season_id' => 1, 'room_type_id' => 1, 'price_per_night' => 150]);

    $free = $this->getJson(HBK_API.'/availability?check_in=2027-01-10&check_out=2027-01-12')->assertOk()->json('data.types');
    expect(array_column($free, 'stay_price', 'id'))->toEqual([1 => 250, 2 => 400])->and(array_column($free, 'free', 'id'))->toBe([1 => 2, 2 => 1])
        ->and(array_column($free, 'seasons', 'id'))->toBe([1 => ['Peak'], 2 => []]);

    // 2 rooms x 250 + 3 people x 10 x 2 nights
    $data = ['lines' => hbkLines(2, 3), 'package_id' => 1];
    $this->postJson(HBK_API.'/bookings', hbk($data + ['total' => 500]))->assertJsonValidationErrors('total');
    $id = $this->postJson(HBK_API.'/bookings', hbk($data + ['total' => 560]))->assertCreated()->json('data.id');

    // A new price does not change what was agreed, until the stay itself is changed
    DB::table('hotel_season_prices')->update(['price_per_night' => 300]);
    $this->putJson(HBK_API."/bookings/$id", hbk($data + ['total' => 560, 'notes' => 'Late']))->assertOk()->assertJsonPath('data.notes', 'Late');
    // 2 rooms x 400 + 2 rooms x 5 x 2 nights
    $this->putJson(HBK_API."/bookings/$id", hbk(['package_id' => 2, 'total' => 820] + $data))->assertOk();
});

it('never books more rooms than there are, but allows arrival on a departure day', function () {
    $post = fn (array $over) => $this->postJson(HBK_API.'/bookings', hbk($over));
    $id = $post(['lines' => hbkLines(2, 2), 'total' => 400])->assertCreated()->json('data.id');

    $post(['check_in' => '2027-01-11', 'check_out' => '2027-01-13'])->assertJsonValidationErrors('lines');
    $post(['check_in' => '2027-01-08', 'check_out' => '2027-01-20', 'total' => 1200])->assertJsonValidationErrors('lines');
    $post(['check_in' => '2027-01-12', 'check_out' => '2027-01-14'])->assertCreated();
    $post(['check_in' => '2027-01-08', 'check_out' => '2027-01-10'])->assertCreated();
    $post(['lines' => hbkLines(1, 4, 2), 'total' => 400])->assertCreated(); // another type

    // Its own rooms are not in its way; growing into a full night is refused
    $this->putJson(HBK_API."/bookings/$id", hbk(['lines' => hbkLines(2, 4), 'total' => 400]))->assertOk();
    $this->putJson(HBK_API."/bookings/$id", hbk(['lines' => hbkLines(2, 4), 'check_out' => '2027-01-13', 'total' => 600]))->assertJsonValidationErrors('lines');
});

it('frees the rooms of a cancelled booking and checks them again on restore', function () {
    $full = ['lines' => hbkLines(2, 2), 'total' => 400];
    $id = $this->postJson(HBK_API.'/bookings', hbk($full))->json('data.id');
    $status = fn (string $s) => $this->patchJson(HBK_API."/bookings/$id/status", ['status' => $s]);

    $status('no_show')->assertJsonValidationErrors('status'); // the day has not come
    $status('cancelled')->assertOk();
    $this->putJson(HBK_API."/bookings/$id", hbk($full))->assertJsonValidationErrors('status');
    $other = $this->postJson(HBK_API.'/bookings', hbk())->assertCreated()->json('data.id');
    $status('confirmed')->assertJsonValidationErrors('lines');
    $this->patchJson(HBK_API."/bookings/$other/status", ['status' => 'cancelled'])->assertOk();
    $status('confirmed')->assertOk()->assertJsonPath('data.status', 'confirmed');
});

it('leaves an out of order room out tonight only', function () {
    DB::table('hotel_rooms')->where('id', 1)->update(['condition' => 'out_of_order']);
    $free = fn (string $in, string $out) => $this->getJson(HBK_API."/availability?check_in=$in&check_out=$out")->json('data.types.0.free');
    expect($free('2026-12-30', '2026-12-31'))->toBe(1)->and($free('2026-12-31', '2027-01-02'))->toBe(2);
});

it('checks the booking details', function () {
    $bad = fn (array $over, string $field) => $this->postJson(HBK_API.'/bookings', hbk($over))->assertJsonValidationErrors($field);
    $bad(['check_out' => '2027-01-10'], 'check_out');
    $bad(['check_in' => '2026-12-28', 'check_out' => '2026-12-30'], 'check_in');
    $bad(['check_out' => '2028-06-01'], 'check_out');
    $bad(['lines' => []], 'lines');
    $bad(['lines' => hbkLines(1, 3)], 'lines');  // a double takes 2
    $bad(['lines' => hbkLines(2, 1)], 'lines');  // an empty room
    $bad(['lines' => hbkLines(1, 1, 9)], 'lines'); // another hotel's type
    $bad(['guest' => ['name' => '']], 'guest.name');
    $bad(['advance_amount' => 50], 'advance_method');
    $bad(['advance_amount' => 201, 'advance_method' => 'cash'], 'advance_amount');
    expect(DB::table('pos_customers')->count())->toBe(0);
});

it('uses the date of the hotel when it is a day ahead of the server', function () {
    DB::table('hotel_rooms')->where('id', 1)->update(['condition' => 'out_of_order']);
    $url = HBK_API.'/availability?check_in=2026-12-31&check_out=2027-01-01';
    expect($this->getJson("$url&today=2026-12-31")->json('data.types.0.free'))->toBe(1)
        ->and($this->getJson("$url&today=2030-01-01")->json('data.types.0.free'))->toBe(2); // not believable
});

it('lists bookings and draws the calendar', function () {
    $this->postJson(HBK_API.'/bookings', hbk())->assertCreated();
    $gone = $this->postJson(HBK_API.'/bookings', hbk(['guest' => ['name' => 'Kamal']]))->json('data.id');
    $this->patchJson(HBK_API."/bookings/$gone/status", ['status' => 'cancelled'])->assertOk();

    $list = $this->getJson(HBK_API.'/bookings')->assertOk();
    expect($list->json('data.*.guest.name'))->toBe(['Nimal'])
        ->and($list->json('meta.counts'))->toBe(['upcoming' => 1, 'past' => 0, 'cancelled' => 1, 'all' => 2])
        ->and($this->getJson(HBK_API.'/bookings?view=all&q=bk-0002')->json('data.*.guest.name'))->toBe(['Kamal']);

    $cal = $this->getJson(HBK_API.'/calendar?from=2027-01-09&days=4')->assertOk();
    expect($cal->json('data.types.0.free'))->toBe([2, 1, 1, 2])->and($cal->json('data.bookings'))->toHaveCount(1);
});

it('keeps a booked room in its type', function () {
    $this->postJson(HBK_API.'/bookings', hbk(['lines' => hbkLines(2, 2), 'total' => 400]))->assertCreated();
    $this->deleteJson(HBK_API.'/rooms/1')->assertStatus(422);
    $this->putJson(HBK_API.'/rooms/1', ['name' => '101', 'room_type_id' => 2])->assertJsonValidationErrors('room_type_id');
    $this->putJson(HBK_API.'/rooms/1', ['name' => '105', 'room_type_id' => 1])->assertOk();
    $this->deleteJson(HBK_API.'/rooms/3')->assertOk();
});

it('keeps hotels apart and needs its own permission', function () {
    $id = $this->postJson(HBK_API.'/bookings', hbk())->json('data.id');
    DB::table('pos_customers')->insert(['id' => 90, 'business_id' => 4, 'name' => 'Other']);
    $this->postJson(HBK_API.'/bookings', hbk(['guest' => ['customer_id' => 90, 'name' => 'Other']]))->assertJsonValidationErrors('guest.customer_id');

    DB::table('business_members')->insert(['user_id' => 8, 'business_id' => 3, 'role' => 'staff', 'status' => 'active', 'permissions' => json_encode(['hotel_rooms'])]);
    hbkActAs(8);
    foreach (['bookings', "bookings/$id", 'calendar?from=2027-01-01&days=7', 'guests?q=a', 'availability?check_in=2027-01-01&check_out=2027-01-02'] as $path) {
        $this->getJson(HBK_API."/$path")->assertForbidden();
    }
    $this->postJson(HBK_API.'/bookings', hbk())->assertForbidden();
    DB::table('business_members')->update(['permissions' => json_encode(['hotel_bookings'])]);
    $this->getJson(HBK_API.'/bookings')->assertOk();

    hbkActAs(2);
    $this->withHeader('X-Business-Id', '4');
    $this->getJson(HBK_API."/bookings/$id")->assertNotFound();
    $this->putJson(HBK_API."/bookings/$id", hbk())->assertNotFound();
    $this->patchJson(HBK_API."/bookings/$id/status", ['status' => 'cancelled'])->assertNotFound();
});

it('gives as many bookings on a page as the app asks for', function () {
    $get = fn (string $query) => $this->getJson(HBK_API."/bookings?view=all$query")->assertOk()->json('meta.per_page');
    expect($get(''))->toBe(50)->and($get('&per_page=20'))->toBe(20)->and($get('&per_page=100'))->toBe(100);
    $this->getJson(HBK_API.'/bookings?per_page=7')->assertJsonValidationErrors('per_page');
});
