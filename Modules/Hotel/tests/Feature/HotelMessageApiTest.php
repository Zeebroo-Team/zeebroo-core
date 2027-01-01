<?php

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Mail;
use Modules\Business\Models\Business;
use Modules\Hotel\Models\HotelBooking;
use Modules\Hotel\Services\HotelBillPdfService;
use Modules\Hotel\Support\HotelMessageTexts;
use Modules\Mail\Mail\ComposedMail;
use Modules\Mail\Services\BusinessMailerService;
use Modules\Pos\Http\Middleware\EnsureFeatureInPlan;
use Modules\Pos\Http\Middleware\EnsureSubscriptionSettled;

require_once __DIR__.'/../Support/pos_tables.php';

const HMS_API = '/api/v1/pos/hotel';

beforeEach(function () {
    $this->travelTo('2026-12-30 08:00:00');
    Schema::create('users', function (Blueprint $t) {
        $t->id();
        $t->string('name');
        $t->timestamps();
        $t->softDeletes();
    });
    Schema::create('businesses', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('user_id');
        $t->string('name');
        $t->json('settings')->nullable();
        $t->timestamps();
    });
    Schema::create('hr_employees', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('user_id')->nullable();
        $t->unsignedBigInteger('business_id');
        $t->string('full_name')->nullable();
        $t->timestamps();
        $t->softDeletes();
    });
    Schema::create('business_members', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('user_id')->nullable();
        $t->unsignedBigInteger('business_id');
        $t->string('role')->nullable();
        $t->json('permissions')->nullable();
        $t->string('status')->nullable();
        $t->timestamp('deactivated_at')->nullable();
        $t->timestamps();
        $t->softDeletes();
    });
    hotelPosTables();
    foreach ([
        'Hotel/database/migrations/2026_12_30_100000_create_hotel_rooms_table.php',
        'Hotel/database/migrations/2026_12_30_110000_add_hotel_room_types_and_rates.php',
        'Pos/database/migrations/2026_06_02_100000_create_pos_customers_table.php',
        'Pos/database/migrations/2026_12_30_115000_add_id_number_to_pos_customers_table.php',
        'Pos/database/migrations/2026_11_05_100000_add_normalized_phone_to_pos_customers_table.php',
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
        'Hotel/database/migrations/2026_12_30_140000_create_hotel_bill_tables.php',
        'Hotel/database/migrations/2027_01_01_100000_add_stock_to_hotel_charge_items.php',
        'Hotel/database/migrations/2027_01_01_120000_add_cost_to_hotel_stock.php',
        'Hotel/database/migrations/2026_12_30_150000_create_hotel_payments_table.php',
        'Hotel/database/migrations/2026_12_31_150000_add_currency_to_hotel_payments.php',
        'Hotel/database/migrations/2026_12_31_160000_add_change_to_hotel_payments.php',
        'Hotel/database/migrations/2026_12_30_160000_add_service_charge_and_tax_to_hotel_bookings.php',
        'Hotel/database/migrations/2026_12_30_170000_create_hotel_restaurant_bills_table.php',
        'Hotel/database/migrations/2026_12_30_180000_create_hotel_cleanings_table.php',
        'Hotel/database/migrations/2026_12_30_200000_create_hotel_messages_table.php',
    ] as $file) {
        (require base_path("Modules/$file"))->up();
    }

    DB::table('users')->insert([['id' => 1, 'name' => 'Owner'], ['id' => 2, 'name' => 'Other'], ['id' => 5, 'name' => 'Kamal'], ['id' => 6, 'name' => 'Old Staff']]);
    DB::table('businesses')->insert([['id' => 3, 'user_id' => 1, 'name' => 'Sea View'], ['id' => 4, 'user_id' => 2, 'name' => 'Hill Top']]);
    DB::table('hr_employees')->insert([['business_id' => 3, 'full_name' => 'Sunil'], ['business_id' => 3, 'full_name' => 'kamal'], ['business_id' => 4, 'full_name' => 'Hidden']]);
    DB::table('business_members')->insert([
        ['user_id' => 5, 'business_id' => 3, 'role' => 'cashier', 'permissions' => json_encode(['hotel_housekeeping']), 'status' => 'active', 'deactivated_at' => null],
        ['user_id' => 6, 'business_id' => 3, 'role' => 'cashier', 'permissions' => json_encode(['hotel_front_desk']), 'status' => 'active', 'deactivated_at' => '2026-12-01 00:00:00'],
    ]);
    DB::table('hotel_room_types')->insert([
        ['id' => 1, 'business_id' => 3, 'name' => 'Double', 'max_guests' => 2, 'price_per_night' => 100],
        ['id' => 2, 'business_id' => 3, 'name' => 'Family', 'max_guests' => 4, 'price_per_night' => 200],
    ]);
    DB::table('hotel_rooms')->insert([
        ['id' => 1, 'business_id' => 3, 'name' => '101', 'room_type_id' => 1, 'condition' => 'clean'],
        ['id' => 2, 'business_id' => 3, 'name' => '102', 'room_type_id' => 1, 'condition' => 'dirty'],
        ['id' => 3, 'business_id' => 3, 'name' => '201', 'room_type_id' => 2, 'condition' => 'dirty'],
        ['id' => 4, 'business_id' => 3, 'name' => '202', 'room_type_id' => 2, 'condition' => 'out_of_order'],
        ['id' => 9, 'business_id' => 4, 'name' => '1', 'room_type_id' => null, 'condition' => 'dirty'],
    ]);
    $this->withoutMiddleware([EnsureSubscriptionSettled::class, EnsureFeatureInPlan::class]);
    $this->withHeader('X-Business-Id', '3');
    hmsActAs(1);
});

function hmsActAs(int $id): void
{
    test()->actingAs(User::findOrFail($id), 'sanctum');
}

function hmsBook(array $guest = ['name' => 'Nimal <Perera>', 'email' => 'nimal@example.com', 'phone' => '077 123 4567'], array $more = []): int
{
    return test()->postJson(HMS_API.'/bookings', $more + ['check_in' => '2026-12-30', 'check_out' => '2027-01-01', 'total' => 200,
        'lines' => [['room_type_id' => 1, 'rooms' => 1, 'guests' => 2]], 'guest' => $guest])->assertCreated()->json('data.id');
}

function hmsSend(int $id, array $data)
{
    return test()->postJson(HMS_API."/bookings/$id/messages", $data + ['kind' => 'confirmation', 'channel' => 'email', 'to' => 'nimal@example.com', 'subject' => 'Hi', 'text' => "Hello\n<b>you</b>"]);
}

it('leaves out lines that have nothing to say', function () {
    $text = "Hello {guest},\n\nPackage: {package}\nTotal: {total}\n\n{rules}\n\nBye {nobody}";
    expect(HotelMessageTexts::fill($text, ['guest' => 'Ann', 'total' => '10 LKR']))->toBe("Hello Ann,\n\nTotal: 10 LKR\n\nBye {nobody}");
    foreach (array_keys(HotelMessageTexts::NAMES) as $kind) {
        $first = HotelMessageTexts::first($kind);
        expect(HotelMessageTexts::unknown($first['subject'].$first['text']))->toBe([]);
    }
});

it('fills in the message of a booking', function () {
    $id = hmsBook(more: ['advance_amount' => 50, 'advance_method' => 'cash']);
    $data = $this->getJson(HMS_API."/bookings/$id/messages")->assertOk()->json('data');
    expect(array_column($data['messages'], 'kind'))->toBe(['confirmation', 'changed', 'reminder'])->and($data['email'])->toBe('nimal@example.com')
        ->and($data['messages'][0]['subject'])->toBe('Booking BK-0001 at Sea View')
        ->and($data['messages'][0]['text'])->toContain('Hello Nimal <Perera>,')->toContain('Arrival: Wednesday, 30 December 2026')->toContain('Rooms: 1 x Double')
        ->toContain('Total: 200.00')->toContain('Left to pay: 150.00')->not->toContain('Package')->not->toContain('Check-in from')->not->toContain('{');

    // Cancelled, and the advance is given back
    $this->patchJson(HMS_API."/bookings/$id/status", ['status' => 'cancelled', 'advance' => 'give_back', 'advance_method' => 'cash', 'paid_total' => 50])->assertOk();
    $messages = $this->getJson(HMS_API."/bookings/$id/messages")->json('data.messages');
    expect(array_column($messages, 'kind'))->toBe(['cancelled'])->and($messages[0]['text'])->toContain('Money given back: 50.00')->not->toContain('Advance not given back');
    hmsSend($id, [])->assertJsonValidationErrors('kind'); // a confirmation does not fit any more
});

it('sends an email and writes it down', function () {
    Mail::fake();
    $id = hmsBook(['name' => 'Nimal']);
    hmsSend($id, ['to' => 'no'])->assertJsonValidationErrors('to');
    hmsSend($id, ['subject' => "a\nBcc: x@y.z"])->assertJsonValidationErrors('subject');
    hmsSend($id, [])->assertOk()->assertJsonPath('data.result.status', 'sent')->assertJsonPath('data.history.0.by', 'Owner')
        ->assertJsonPath('data.email', 'nimal@example.com'); // kept on the guest, who had none
    Mail::assertSent(ComposedMail::class, fn (ComposedMail $m) => $m->hasTo('nimal@example.com') && str_contains($m->bodyHtml, '&lt;b&gt;you') && $m->files === []);
});

it('keeps the reason when an email fails', function () {
    $this->mock(BusinessMailerService::class)->shouldReceive('send')->andReturn(['success' => false, 'error' => 'Wrong password']);
    $id = hmsBook(['name' => 'Nimal']);
    hmsSend($id, [])->assertOk()->assertJsonPath('data.result.status', 'failed')->assertJsonPath('data.result.error', 'Wrong password')
        ->assertJsonPath('data.email', null) // an address that failed is not saved on the guest
        ->assertJsonPath('data.history.0.status', 'failed');
});

it('prepares a WhatsApp message', function () {
    $id = hmsBook();
    hmsSend($id, ['channel' => 'whatsapp', 'to' => '12'])->assertJsonValidationErrors('to');
    hmsSend($id, ['channel' => 'whatsapp', 'to' => '077 123 4567', 'subject' => null])->assertOk()
        ->assertJsonPath('data.whatsapp', '94771234567')->assertJsonPath('data.result.status', 'opened');
});

it('emails the bill as a PDF after check-out', function () {
    Mail::fake();
    $id = hmsBook();
    $this->postJson(HMS_API."/bookings/$id/check-in", ['rooms' => [1]])->assertOk();
    $this->postJson(HMS_API."/bookings/$id/charges", ['name' => 'Laundry', 'price' => 12.5, 'quantity' => 2])->assertOk();
    $this->postJson(HMS_API."/bookings/$id/check-out", ['total' => 225, 'paid_total' => 0, 'paid_amount' => 225, 'paid_method' => 'card'])->assertOk();
    expect($this->getJson(HMS_API."/bookings/$id/messages")->json('data.messages.0.has_bill'))->toBeTrue();
    hmsSend($id, ['kind' => 'bill'])->assertOk()->assertJsonPath('data.result.status', 'sent');
    Mail::assertSent(ComposedMail::class, fn (ComposedMail $m) => $m->files[0]['name'] === 'Bill BK-0001.pdf' && str_starts_with($m->files[0]['data'], '%PDF'));

    $html = app(HotelBillPdfService::class)->html(Business::find(3), HotelBooking::with(HotelBooking::PARTS)->find($id));
    expect($html)->toContain('Nimal &lt;Perera&gt;')->toContain('Double, 2 nights')->toContain('Laundry')->toContain('225.00')->toContain('Card')->toContain('101');
});

it('saves the texts and checks the words in them', function () {
    $url = HMS_API.'/message-settings';
    $now = $this->getJson($url)->assertOk()->json('data');
    $body = ['check_in_time' => '14:00', 'check_out_time' => '11:30', 'rules' => 'No smoking', 'texts' => $now['texts']];
    $body['texts']['confirmation'] = ['subject' => 'Hi {guest}', 'text' => "From {check_in_time}\nUntil {check_out_time}\n{rules}"];
    $this->putJson($url, $body)->assertOk()->assertJsonPath('data.texts.confirmation.subject', 'Hi {guest}');
    $saved = Business::find(3)->getSetting('hotel.messages');
    expect(array_keys($saved['texts']))->toBe(['confirmation']); // the others follow the first texts

    $id = hmsBook();
    expect($this->getJson(HMS_API."/bookings/$id/messages")->json('data.messages.0.text'))->toBe("From 2:00 PM\nUntil 11:30 AM\nNo smoking");

    $body['texts']['bill']['text'] = 'Hello {gest}';
    $this->putJson($url, $body)->assertStatus(422)->assertJsonValidationErrors('texts.bill');
    $body['texts']['bill']['text'] = '';
    $this->putJson($url, $body)->assertStatus(422);
});

it('checks who may send and who may change the texts', function () {
    $id = hmsBook();
    hmsActAs(5); // housekeeping only
    $this->getJson(HMS_API."/bookings/$id/messages")->assertForbidden();
    hmsSend($id, [])->assertForbidden();
    DB::table('business_members')->where('user_id', 5)->update(['permissions' => json_encode(['hotel_front_desk'])]);
    $this->getJson(HMS_API."/bookings/$id/messages")->assertOk();
    $this->getJson(HMS_API.'/message-settings')->assertForbidden();

    hmsActAs(2);
    $this->withHeader('X-Business-Id', '4')->getJson(HMS_API."/bookings/$id/messages")->assertNotFound();
});

it('emails an own text to a guest who is in the hotel', function () {
    Mail::fake();
    $id = hmsBook(['name' => 'Nimal {room}']);
    $send = fn (array $data = []) => $this->postJson(HMS_API."/bookings/$id/notice", $data + ['to' => 'nimal@example.com', 'subject' => 'Room {room}', 'text' => "Hello {name},\n<b>pool</b> closed"]);
    $send()->assertJsonValidationErrors('to'); // not checked in yet
    $this->postJson(HMS_API."/bookings/$id/check-in", ['rooms' => [1]])->assertOk();

    $send(['to' => 'no'])->assertJsonValidationErrors('to');
    $send(['subject' => "a\nBcc: x@y.z"])->assertJsonValidationErrors('subject');
    $send(['text' => 'Pay {total}'])->assertJsonValidationErrors('text');
    Mail::assertNothingSent();

    $send()->assertOk()->assertJsonPath('data.result.status', 'sent')->assertJsonPath('data.result.subject', 'Room 101')
        ->assertJsonPath('data.result.text', "Hello Nimal {room},\n<b>pool</b> closed"); // a name is never filled in again
    Mail::assertSent(ComposedMail::class, fn (ComposedMail $m) => $m->hasTo('nimal@example.com') && str_contains($m->bodyHtml, '&lt;b&gt;pool'));
    $this->getJson(HMS_API."/bookings/$id/messages")->assertJsonPath('data.history.0.name', 'Message to guests')->assertJsonPath('data.email', 'nimal@example.com');

    hmsActAs(5); // housekeeping only
    $send()->assertForbidden();
    DB::table('business_members')->where('user_id', 5)->update(['permissions' => json_encode(['hotel_front_desk'])]);
    $send()->assertOk();
    hmsActAs(2);
    $this->withHeader('X-Business-Id', '4');
    $send()->assertNotFound();
});
