<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Modules\Business\Models\Business;
use Modules\Business\Models\BusinessPageComplaint;
use Modules\Business\Models\BusinessPublicPage;
use Modules\Business\Services\BusinessPageCustomerService;
use Modules\Business\Services\BusinessPublicPageService;
use Modules\Pos\Models\Customer;
use Modules\Product\Models\Product;

// Customer accounts on the public business page: sign up / in with name, phone
// and password, profile, password, member (loyalty) prices and complaints.
// Builds only the tables it touches (the full migration set has MySQL-only
// statements that SQLite can't run).
beforeEach(function () {
    $files = [
        'database/migrations/0001_01_01_000000_create_users_table.php',
        'Modules/Business/database/migrations/2026_04_30_103500_create_businesses_table.php',
        'Modules/Business/database/migrations/2026_05_02_120000_create_branches_table.php',
        'Modules/Business/database/migrations/2026_05_03_120000_add_logo_path_to_businesses_table.php',
        'Modules/Business/database/migrations/2026_05_04_100000_add_brand_fields_to_businesses_table.php',
        'Modules/Settings/database/migrations/2026_04_30_181900_create_settings_table.php',
        'Modules/FileManager/database/migrations/2026_05_17_100000_create_file_manager_folders_table.php',
        'Modules/FileManager/database/migrations/2026_05_17_100100_create_file_manager_files_table.php',
        'Modules/Purchase/database/migrations/2026_05_21_100100_create_purchases_table.php',
        'Modules/Purchase/database/migrations/2026_05_21_100200_create_purchase_items_table.php',
        'Modules/Purchase/database/migrations/2026_05_23_100000_create_goods_receive_notes_table.php',
        'Modules/Purchase/database/migrations/2026_05_23_100100_create_goods_receive_note_items_table.php',
    ];
    foreach ($files as $file) {
        (require base_path($file))->up();
    }

    $productMigrations = glob(base_path('Modules/Product/database/migrations/*.php'));
    sort($productMigrations);
    foreach ($productMigrations as $file) {
        if (str_contains($file, 'stock_transfer_line_id')) {
            continue;
        }
        (require $file)->up();
    }

    foreach ([
        '2026_06_02_100000_create_pos_customers_table.php',
        '2026_07_21_140000_add_customer_type_to_pos_customers_table.php',
        '2026_10_12_110000_add_client_uuid_to_pos_customers_and_bills.php',
        '2026_11_05_100000_add_normalized_phone_to_pos_customers_table.php',
        '2026_12_04_130000_add_password_to_pos_customers_table.php',
        '2026_09_03_100000_create_pos_notifications_table.php',
        '2026_09_03_110000_add_dismissed_at_to_pos_notifications_table.php',
        '2026_10_07_100000_add_user_id_to_pos_notifications_table.php',
        '2026_11_07_100000_add_action_url_to_pos_notifications_table.php',
    ] as $file) {
        (require base_path('Modules/Pos/database/migrations/' . $file))->up();
    }
    (require base_path('Modules/CRM/database/migrations/2026_11_02_100000_create_crm_settings_table.php'))->up();
    (require base_path('Modules/CRM/database/migrations/2026_11_05_100400_add_quotation_stock_check_to_crm_settings_table.php'))->up();

    foreach ([
        '2026_12_03_100000_create_business_public_pages_table.php',
        '2026_12_03_110000_add_theme_colors_to_business_public_pages_table.php',
        '2026_12_03_120000_make_opening_hours_text_on_business_public_pages_table.php',
        '2026_12_04_100000_add_layout_to_business_public_pages_table.php',
        '2026_12_04_140000_create_business_page_complaints_table.php',
        '2026_12_04_140100_add_customer_accounts_to_business_public_pages_table.php',
        '2026_12_04_150000_create_business_page_complaint_messages_table.php',
    ] as $file) {
        (require base_path('Modules/Business/database/migrations/' . $file))->up();
    }
});

function bpcPage(string $name = 'Abc Solution', array $attrs = []): BusinessPublicPage
{
    $userId = DB::table('users')->insertGetId([
        'name' => 'Owner', 'email' => 'owner'.uniqid().'@example.test', 'password' => 'x',
    ]);
    $id   = DB::table('businesses')->insertGetId(['user_id' => $userId, 'name' => $name, 'category' => 'retail']);
    $svc  = app(BusinessPublicPageService::class);
    $page = $svc->forBusiness(Business::findOrFail($id));

    return $svc->update($page, $attrs + ['is_published' => true]);
}

function bpcProduct(BusinessPublicPage $page, array $attrs = []): Product
{
    return Product::forceCreate(array_merge([
        'business_id' => $page->business_id, 'name' => 'Polo T-Shirt', 'sku' => uniqid(),
        'unit_price' => 1000, 'stock_quantity' => 5, 'is_active' => true,
    ], $attrs));
}

function bpcRegister(BusinessPublicPage $page, array $data = [])
{
    return test()->post("/{$page->slug}/account/register", $data + [
        'name' => 'Kasun Perera', 'phone' => '077 123 4567', 'password' => 'secret12',
    ]);
}

it('shows a sign in button and the account window to visitors, without member prices', function () {
    $page = bpcPage();
    bpcProduct($page, ['name' => 'Members Mug', 'loyalty_redeemable' => true, 'loyalty_price' => 700]);

    $this->get('/'.$page->slug)->assertOk()
        ->assertSee('class="btn btn-sm btn-o acct-btn', false)
        ->assertSee('Sign in')
        ->assertSee('id="account"', false)
        ->assertSee('Create account')
        ->assertDontSee('Your member prices')
        ->assertDontSee('Members Mug');
});

it('signs a new customer up with name, phone and password and shows member prices', function () {
    $page = bpcPage();
    bpcProduct($page, ['name' => 'Members Mug', 'loyalty_redeemable' => true, 'loyalty_price' => 700]);
    bpcProduct($page, ['name' => 'Free Sticker', 'loyalty_redeemable' => true, 'loyalty_offer_type' => 'free']);
    bpcProduct($page, ['name' => 'Staff Only', 'loyalty_redeemable' => true, 'loyalty_offer_type' => 'not_for_sale']);
    bpcProduct($page, ['name' => 'Plain Cap']);

    bpcRegister($page)->assertRedirect(route('business.public-page', ['slug' => $page->slug]).'#account');

    $customer = Customer::where('business_id', $page->business_id)->firstOrFail();
    expect($customer->name)->toBe('Kasun Perera')
        ->and($customer->phone)->toBe('077 123 4567')
        ->and(Hash::check('secret12', $customer->password))->toBeTrue();

    $this->get('/'.$page->slug)->assertOk()
        ->assertSee('Welcome, Kasun Perera!')
        ->assertSee('Your member prices')
        ->assertSee('Members Mug')
        ->assertSee('700.00')
        ->assertSee('Free Sticker')
        ->assertSee('Free for members')
        ->assertDontSee('Staff Only')
        ->assertDontSee('Plain Cap')
        ->assertSee('Kasun')
        ->assertSee('Sign out');
});

it('claims an existing POS customer by phone and refuses a phone that already has an account', function () {
    $page = bpcPage();
    $pos  = Customer::create(['business_id' => $page->business_id, 'name' => 'Nimal', 'phone' => '+94 77 123 4567']);

    bpcRegister($page, ['name' => 'Nimal S'])->assertRedirect();
    expect(Customer::where('business_id', $page->business_id)->count())->toBe(1)
        ->and($pos->fresh()->password)->not->toBeNull()
        ->and($pos->fresh()->name)->toBe('Nimal');

    $this->post("/{$page->slug}/account/logout");
    bpcRegister($page, ['phone' => '0771234567'])->assertSessionHasErrors(['phone'], null, 'acct');
});

it('signs in with phone and password in any format and rejects a wrong password', function () {
    $page = bpcPage();
    bpcRegister($page);
    $this->post("/{$page->slug}/account/logout");
    $this->get('/'.$page->slug)->assertDontSee('Sign out');

    $this->post("/{$page->slug}/account/login", ['phone' => '0771234567', 'password' => 'wrong-one'])
        ->assertSessionHasErrors(['phone'], null, 'acct');
    $this->followingRedirects()->post("/{$page->slug}/account/login", ['phone' => '0771234567', 'password' => 'wrong-one'])
        ->assertSee('The phone number or password is not correct.')->assertDontSee('Sign out');

    $this->post("/{$page->slug}/account/login", ['phone' => '+94 77 123 4567', 'password' => 'secret12'])->assertRedirect();
    $this->get('/'.$page->slug)->assertSee('Welcome back, Kasun Perera!')->assertSee('Sign out');
});

it('keeps a sign in to the business it was made on', function () {
    $page  = bpcPage();
    $other = bpcPage('Other Shop');
    bpcRegister($page);

    $this->get('/'.$other->slug)->assertOk()->assertDontSee('Sign out');
});

it('updates the profile and changes the password only with the current one', function () {
    $page = bpcPage();
    bpcRegister($page);

    $this->post("/{$page->slug}/account/profile", ['name' => 'Kasun P', 'phone' => '071 999 8888'])->assertRedirect();
    $customer = Customer::firstOrFail();
    expect($customer->name)->toBe('Kasun P')->and($customer->phone)->toBe('071 999 8888');

    $this->post("/{$page->slug}/account/password", ['current_password' => 'nope', 'password' => 'newpass1', 'password_confirmation' => 'newpass1'])
        ->assertSessionHasErrors(['current_password'], null, 'acct');
    $this->post("/{$page->slug}/account/password", ['current_password' => 'secret12', 'password' => 'newpass1', 'password_confirmation' => 'other'])
        ->assertSessionHasErrors(['password'], null, 'acct');
    $this->post("/{$page->slug}/account/password", ['current_password' => 'secret12', 'password' => 'newpass1', 'password_confirmation' => 'newpass1'])
        ->assertSessionHasNoErrors();

    expect(Hash::check('newpass1', $customer->fresh()->password))->toBeTrue();
});

it('lets a signed-in customer send a complaint the owner can move along and reply to', function () {
    $page = bpcPage();

    // Visitors are sent to sign in
    $this->post("/{$page->slug}/account/complaint", ['subject' => 'Late', 'message' => 'Order was late'])->assertRedirect();
    expect(BusinessPageComplaint::count())->toBe(0);

    bpcRegister($page);
    $this->post("/{$page->slug}/account/complaint", ['subject' => '', 'message' => ''])
        ->assertSessionHasErrors(['subject', 'message'], null, 'acct');
    $this->post("/{$page->slug}/account/complaint", ['subject' => 'Wrong size', 'message' => 'I got a medium instead of a large.'])
        ->assertSessionHasNoErrors();

    $complaint = BusinessPageComplaint::firstOrFail();
    expect($complaint->status)->toBe('new')
        ->and($complaint->customer_name)->toBe('Kasun Perera')
        ->and($complaint->business_id)->toBe($page->business_id);

    $svc = app(BusinessPageCustomerService::class);
    expect($svc->complaintCounts($page->business_id))->toMatchArray(['new' => 1, 'open' => 1, 'all' => 1]);

    $svc->updateComplaint($complaint, ['status' => 'in_progress', 'reply' => 'Sorry - we will swap it today.']);
    $this->get('/'.$page->slug)->assertSee('Wrong size')->assertSee('In progress')->assertSee('Sorry - we will swap it today.');

    $svc->updateComplaint($complaint->fresh(), ['status' => 'resolved']);
    expect($complaint->fresh()->resolved_at)->not->toBeNull()
        ->and($svc->complaintCounts($page->business_id))->toMatchArray(['resolved' => 1, 'open' => 0, 'done' => 1])
        ->and($svc->businessComplaints($page->business_id, 'open'))->toHaveCount(0)
        ->and($svc->businessComplaints($page->business_id, 'done'))->toHaveCount(1)
        ->and($svc->fmtComplaint($complaint->fresh())['customer']['name'])->toBe('Kasun Perera');
});

it('turns a complaint into a chat that rings the desktop bell and tracks unread on both sides', function () {
    $page = bpcPage();
    bpcRegister($page);
    $this->post("/{$page->slug}/account/complaint", ['subject' => 'Late', 'message' => 'Order was late']);
    $c   = BusinessPageComplaint::firstOrFail();
    $svc = app(BusinessPageCustomerService::class);

    // A new complaint shows in the bell and counts as unread for the owner
    $bell = Modules\Pos\Models\PosNotification::where('type', 'page_complaint')->sole();
    expect($bell->title)->toBe('New complaint from Kasun Perera')
        ->and($bell->payload['complaint_id'])->toBe($c->id)
        ->and($svc->fmtComplaint($svc->ownerComplaint($page->business_id, $c->id))['unread'])->toBe(1)
        ->and($svc->complaintCounts($page->business_id)['unread'])->toBe(1);

    // The owner opens it (read) and writes back: new -> in progress
    $svc->markRead($c, 'business');
    $svc->addMessage($c, 'business', 'Sorry - on its way now.');
    expect($c->fresh()->status)->toBe('in_progress')
        ->and($svc->complaintCounts($page->business_id)['unread'])->toBe(0);

    // The customer sees one unread message, reads the thread over JSON and writes again
    expect($svc->customerComplaints(Customer::firstOrFail())->first()->unread_messages)->toBe(1);
    $this->getJson("/{$page->slug}/account/complaints/{$c->id}/messages")->assertOk()
        ->assertJsonPath('data.0.body', 'Order was late')
        ->assertJsonPath('data.1.sender', 'business');
    $this->travel(2)->seconds();
    $this->postJson("/{$page->slug}/account/complaints/{$c->id}/messages", ['body' => ''])->assertStatus(422);
    $this->postJson("/{$page->slug}/account/complaints/{$c->id}/messages", ['body' => 'Still not here'])->assertCreated()
        ->assertJsonPath('data.sender', 'customer');

    // The bell row re-surfaces (one row per complaint) and the owner has one unread message
    expect(Modules\Pos\Models\PosNotification::where('type', 'page_complaint')->sole()->title)->toBe('New message from Kasun Perera')
        ->and($svc->fmtComplaint($svc->ownerComplaint($page->business_id, $c->id)))->toMatchArray(['unread' => 1, 'last_message' => 'Still not here', 'last_sender' => 'customer']);

    // Polling with `after` returns only the new message
    $lastBusinessId = $c->messages()->where('sender', 'business')->value('id');
    expect(collect($svc->thread($c, $lastBusinessId))->pluck('body')->all())->toBe(['Still not here']);

    // Writing on a resolved complaint puts it back on the to-do list
    $svc->updateComplaint($c->fresh(), ['status' => 'resolved']);
    $svc->addMessage($c->fresh(), 'customer', 'It broke again');
    expect($c->fresh())->status->toBe('in_progress')->resolved_at->toBeNull();

    // Nobody else can read the chat
    $this->post("/{$page->slug}/account/logout");
    $this->getJson("/{$page->slug}/account/complaints/{$c->id}/messages")->assertStatus(401);
});

it('gives the owner the customer behind a complaint with their complaints and purchases', function () {
    // Minimal sales tables (the real migrations need the whole POS chain)
    Illuminate\Support\Facades\Schema::create('pos_sales', function ($t) {
        $t->id(); $t->unsignedBigInteger('business_id'); $t->unsignedBigInteger('branch_id')->nullable();
        $t->unsignedBigInteger('pos_customer_id')->nullable(); $t->string('sale_number')->nullable();
        $t->string('status'); $t->string('payment_method'); $t->string('channel')->nullable();
        $t->decimal('total', 12, 2); $t->decimal('amount_paid', 12, 2); $t->timestamp('sold_at')->nullable(); $t->timestamps();
    });
    Illuminate\Support\Facades\Schema::create('pos_sale_items', function ($t) {
        $t->id(); $t->unsignedBigInteger('pos_sale_id'); $t->string('product_name'); $t->string('selling_unit_label')->nullable();
        $t->decimal('quantity', 12, 3); $t->decimal('unit_sell_price', 12, 2); $t->decimal('line_total', 12, 2);
        $t->integer('sort_order')->default(0); $t->timestamps();
    });

    $page = bpcPage();
    bpcRegister($page);
    $kasun = Customer::where('name', 'Kasun Perera')->firstOrFail();
    $this->post("/{$page->slug}/account/complaint", ['subject' => 'Late', 'message' => 'Order was late']);
    $this->post("/{$page->slug}/account/complaint", ['subject' => 'Wrong size', 'message' => 'Medium not large']);

    $base = ['business_id' => $page->business_id, 'pos_customer_id' => $kasun->id, 'payment_method' => 'credit', 'created_at' => now(), 'updated_at' => now()];
    $s1 = DB::table('pos_sales')->insertGetId($base + ['sale_number' => 'S-1', 'status' => 'completed', 'total' => 1500, 'amount_paid' => 1000, 'sold_at' => now()->subDay()]);
    DB::table('pos_sales')->insert($base + ['sale_number' => 'S-2', 'status' => 'void', 'total' => 900, 'amount_paid' => 0, 'sold_at' => now()]);
    DB::table('pos_sales')->insert(['pos_customer_id' => $kasun->id, 'business_id' => $page->business_id + 99] + $base + ['sale_number' => 'OTHER', 'status' => 'completed', 'total' => 5, 'amount_paid' => 5]);
    DB::table('pos_sale_items')->insert(['pos_sale_id' => $s1, 'product_name' => 'Polo T-Shirt', 'quantity' => 2, 'unit_sell_price' => 750, 'line_total' => 1500]);

    $out = app(BusinessPageCustomerService::class)->complaintCustomer(BusinessPageComplaint::firstOrFail());

    expect($out['customer'])->toMatchArray(['id' => $kasun->id, 'name' => 'Kasun Perera', 'has_account' => true, 'exists' => true])
        ->and($out['stats'])->toMatchArray(['sales_count' => 1, 'total_spent' => 1500.0, 'outstanding' => 500.0, 'complaints_count' => 2, 'open_complaints' => 2])
        ->and($out['complaints'])->toHaveCount(2)
        ->and(collect($out['sales'])->pluck('sale_number')->all())->toBe(['S-2', 'S-1'])
        ->and($out['sales'][1]['items'][0])->toMatchArray(['name' => 'Polo T-Shirt', 'quantity' => 2.0]);
});

it('lists account holders for the desktop with their open complaints, searchable', function () {
    $page = bpcPage();
    Customer::create(['business_id' => $page->business_id, 'name' => 'Walk In', 'phone' => '0710000000']);
    bpcRegister($page);
    $kasun = Customer::where('name', 'Kasun Perera')->firstOrFail();
    $this->post("/{$page->slug}/account/complaint", ['subject' => 'Late', 'message' => 'Order was late']);
    Customer::create(['business_id' => $page->business_id, 'name' => 'Ayesha Herath', 'phone' => '0776667799', 'password' => 'secret12']);

    $svc  = app(BusinessPageCustomerService::class);
    $rows = $svc->accountHolders($page->business_id);

    expect($rows)->toHaveCount(2)
        ->and($rows->pluck('name')->all())->toBe(['Ayesha Herath', 'Kasun Perera'])
        ->and($rows->firstWhere('id', $kasun->id)['open_complaints'])->toBe(1)
        ->and($rows->firstWhere('name', 'Ayesha Herath')['open_complaints'])->toBe(0)
        ->and($svc->accountHolders($page->business_id, '0776'))->toHaveCount(1)
        ->and($svc->accountHolders($page->business_id, 'Walk'))->toHaveCount(0);
});

it('hides the sign in button and closes the account routes when customer accounts are off', function () {
    $page = bpcPage('Abc Solution', ['customer_accounts' => false]);

    $this->get('/'.$page->slug)->assertOk()->assertDontSee('class="btn btn-sm btn-o acct-btn', false)->assertDontSee('id="account"', false);
    bpcRegister($page)->assertNotFound();
});

it('puts the account button in every header style, for visitors and signed-in customers', function () {
    $page = bpcPage('Abc Solution', ['phone' => '077 000 1111']);
    $svc  = app(BusinessPublicPageService::class);
    $btn  = 'class="btn btn-sm btn-o acct-btn';

    foreach (array_keys(BusinessPublicPage::PARTS['header']['variants']) as $variant) {
        $svc->update($page->fresh(), ['layout' => ['header' => $variant]]);
        $this->get('/'.$page->slug)->assertOk()->assertSee('hdr-'.$variant, false)->assertSee($btn, false)->assertSee('Sign in');
    }

    bpcRegister($page);
    foreach (array_keys(BusinessPublicPage::PARTS['header']['variants']) as $variant) {
        $svc->update($page->fresh(), ['layout' => ['header' => $variant, 'header_cta' => false]]);
        $this->get('/'.$page->slug)->assertOk()->assertSee($btn.' is-in', false)->assertSee('acct-av', false);
    }

    // Editor thumbnails show the button too, but inert (no account window)
    $thumbs = $svc->partPreviews($page->fresh(), 'header');
    expect($thumbs)->toHaveCount(count(BusinessPublicPage::PARTS['header']['variants']));
    foreach ($thumbs as $html) {
        expect($html)->toContain('aria-disabled="true"')->not->toContain('id="account"');
    }
});
