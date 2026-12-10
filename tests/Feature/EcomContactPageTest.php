<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Modules\Ecommerce\Models\ContactMessage;
use Modules\Ecommerce\Models\Store;
use Modules\Ecommerce\Services\ContactMessageService;
use Modules\Ecommerce\Services\StoreService;

// Contact page builder (Website Design → Contact page) and the Messages inbox it feeds.
beforeEach(function () {
    Schema::create('ecom_stores', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('business_id');
        $t->string('name');
        $t->string('slug')->unique();
        $t->string('tagline')->nullable();
        $t->text('about')->nullable();
        $t->string('logo_url')->nullable();
        $t->string('banner_url')->nullable();
        $t->string('theme_color', 7)->nullable();
        $t->string('template', 30)->default('classic');
        $t->json('layout')->nullable();
        $t->json('sections')->nullable();
        $t->json('pages')->nullable();
        $t->json('chatbot')->nullable();
        $t->json('contact_page')->nullable();
        $t->string('contact_email')->nullable();
        $t->string('contact_phone')->nullable();
        $t->string('whatsapp_number')->nullable();
        $t->boolean('whatsapp_chat')->default(true);
        $t->string('address')->nullable();
        $t->string('business_hours')->nullable();
        $t->string('map_url')->nullable();
        $t->string('currency')->nullable();
        $t->boolean('is_published')->default(false);
        $t->boolean('cod_enabled')->default(true);
        $t->boolean('bank_transfer_enabled')->default(false);
        $t->text('bank_transfer_details')->nullable();
        $t->decimal('shipping_flat_rate', 12, 2)->default(0);
        $t->decimal('free_shipping_over', 12, 2)->nullable();
        $t->decimal('min_order_amount', 12, 2)->nullable();
        $t->string('announcement')->nullable();
        $t->json('social_links')->nullable();
        $t->string('seo_title')->nullable();
        $t->string('seo_description')->nullable();
        $t->timestamps();
    });
    Schema::create('ecom_contact_messages', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('business_id');
        $t->unsignedBigInteger('store_id')->nullable();
        $t->string('name', 150)->nullable();
        $t->string('email', 150)->nullable();
        $t->string('phone', 40)->nullable();
        $t->string('subject', 200)->nullable();
        $t->text('message')->nullable();
        $t->json('fields')->nullable();
        $t->string('branch', 120)->nullable();
        $t->timestamp('read_at')->nullable();
        $t->string('ip', 45)->nullable();
        $t->timestamps();
    });
});

function contactStore(array $attrs = []): Store
{
    return Store::create(array_merge([
        'business_id' => 1, 'name' => 'ABC Solution', 'slug' => 'abc-' . uniqid(), 'is_published' => true,
        'contact_phone' => '0765566782', 'contact_email' => 'abc@info.com', 'address' => '123/34 B Galle Road Matara',
    ], $attrs));
}

function contactErrors(Store $store, array $given): array
{
    try {
        app(ContactMessageService::class)->submit($store, $given);
    } catch (ValidationException $e) {
        return $e->errors();
    }

    return [];
}

it('starts with the default form, details and map', function () {
    $cp = contactStore()->resolvedContactPage();

    expect(array_column($cp['fields'], 'key'))->toBe(['name', 'email', 'phone', 'subject', 'message'])
        ->and($cp['form_on'])->toBeTrue()
        ->and($cp['show_details'])->toBeTrue()
        ->and($cp['show_map'])->toBeTrue()
        ->and($cp['branches'])->toBe([]);
});

it('cleans fields: known types, labels and dropdown options required, keys kept', function () {
    $out = Store::normalizeContactFields([
        ['key' => 'name', 'label' => 'Full name', 'type' => 'text', 'width' => 'half'],
        ['label' => '', 'type' => 'text'],
        ['label' => 'Colour', 'type' => 'rainbow'],
        ['label' => 'Topic', 'type' => 'select', 'options' => ['Order', ' Order ', 'Other', '']],
        ['label' => 'Empty', 'type' => 'select', 'options' => []],
        ['label' => 'Order number', 'type' => 'number', 'required' => '1'],
    ]);

    expect(array_column($out, 'label'))->toBe(['Full name', 'Topic', 'Order number'])
        ->and($out[0]['key'])->toBe('name')
        ->and($out[0]['width'])->toBe('half')
        ->and($out[1]['options'])->toBe(['Order', 'Other'])
        ->and($out[2]['key'])->toBe('order_number')
        ->and($out[2]['required'])->toBeTrue();
});

it('falls back to the default form when every field is removed', function () {
    expect(array_column(Store::normalizeContactPage(['fields' => []])['fields'], 'key'))->toBe(['name', 'email', 'phone', 'subject', 'message']);
});

it('turns pasted map embed code and Google Maps links into something it can show', function () {
    $embed = '<iframe src="https://www.google.com/maps/embed?pb=!1m18!1m12" width="600" height="450"></iframe>';

    expect(Store::cleanMap($embed))->toBe('https://www.google.com/maps/embed?pb=!1m18!1m12')
        ->and(Store::cleanMap('https://www.google.com/maps/place/ABC+Solution/@5.9485,80.5353,17z'))->toBe('5.9485,80.5353')
        ->and(Store::cleanMap('https://www.google.com/maps/search/?api=1&query=Matara'))->toBe('Matara')
        ->and(Store::cleanMap('https://maps.app.goo.gl/abc123'))->toBeNull()
        ->and(Store::cleanMap('  Galle Road, Matara '))->toBe('Galle Road, Matara')
        ->and(Store::mapSrc('Galle Road, Matara'))->toBe('https://maps.google.com/maps?q=Galle%20Road%2C%20Matara&z=15&output=embed')
        ->and(Store::mapSrc('https://www.google.com/maps/embed?pb=x'))->toBe('https://www.google.com/maps/embed?pb=x');
});

it('keeps branches with a name or address only', function () {
    $cp = Store::normalizeContactPage(['branches' => [
        ['name' => 'Matara', 'address' => 'Galle Road', 'phone' => '041 222 3333'],
        ['name' => '', 'address' => ''],
        ['address' => 'Main Street, Galle'],
    ]]);

    expect($cp['branches'])->toHaveCount(2)
        ->and($cp['branches'][1]['address'])->toBe('Main Street, Galle');
});

it('saves the contact page through the store service, merging a partial update', function () {
    $store = contactStore();
    $store = app(StoreService::class)->update($store, ['contact_page' => ['heading' => 'Talk to us', 'form_on' => false]]);
    $store = app(StoreService::class)->update($store, ['contact_page' => ['intro' => 'Hi']]);

    expect($store->resolvedContactPage())->toMatchArray(['heading' => 'Talk to us', 'form_on' => false, 'intro' => 'Hi']);
});

it('saves a message and picks name, email, phone, subject and message from the fields', function () {
    $store = contactStore(['contact_page' => ['branches' => [['name' => 'Matara'], ['name' => 'Galle']]]]);
    $msg   = app(ContactMessageService::class)->submit($store, [
        'name' => 'Nimal', 'email' => 'nimal@example.com', 'phone' => '0771234567', 'subject' => 'Price', 'message' => 'How much is the laptop?',
    ], 'Galle', '127.0.0.1');

    expect($msg->fresh())->toMatchArray(['name' => 'Nimal', 'email' => 'nimal@example.com', 'phone' => '0771234567', 'subject' => 'Price', 'message' => 'How much is the laptop?', 'branch' => 'Galle', 'read_at' => null, 'business_id' => 1])
        ->and(collect($msg->fields)->pluck('label')->all())->toBe(['Your name', 'Email', 'Phone', 'Subject', 'Message']);
});

it('checks required fields, email and phone', function () {
    $store = contactStore();

    expect(contactErrors($store, []))->toHaveKeys(['fields.name', 'fields.email', 'fields.message'])
        ->and(contactErrors($store, ['name' => 'A', 'email' => 'not-an-email', 'message' => 'Hi']))->toHaveKey('fields.email')
        ->and(contactErrors($store, ['name' => 'A', 'email' => 'a@b.co', 'phone' => 'call me', 'message' => 'Hi']))->toHaveKey('fields.phone')
        ->and(contactErrors($store, ['name' => 'A', 'email' => 'a@b.co', 'message' => 'Hi']))->toBe([]);
});

it('refuses messages when the form is off and ignores unknown branches', function () {
    expect(contactErrors(contactStore(['contact_page' => ['form_on' => false]]), ['name' => 'A', 'email' => 'a@b.co', 'message' => 'Hi']))->toHaveKey('form');

    $msg = app(ContactMessageService::class)->submit(contactStore(), ['name' => 'A', 'email' => 'a@b.co', 'message' => 'Hi'], 'Nowhere');
    expect($msg->branch)->toBeNull();
});

it('accepts a message on the public route and drops spam caught by the trap field', function () {
    $store = contactStore();

    $this->postJson("/shop/{$store->slug}/contact", ['fields' => ['name' => 'Kamal', 'email' => 'k@example.com', 'message' => 'Do you deliver to Galle?']])
        ->assertCreated()->assertJsonPath('data.message', Store::CONTACT_DEFAULTS['success']);
    $this->postJson("/shop/{$store->slug}/contact", ['fields' => ['name' => 'Bot', 'email' => 'b@example.com', 'message' => 'spam'], 'website' => 'http://spam'])
        ->assertOk();
    $this->postJson("/shop/{$store->slug}/contact", ['fields' => ['name' => 'Kamal']])
        ->assertStatus(422)->assertJsonValidationErrors(['fields.email', 'fields.message']);

    expect(ContactMessage::count())->toBe(1)
        ->and(ContactMessage::first()->name)->toBe('Kamal');
});

it('renders the contact page in every layout with the form, map and branches', function () {
    foreach (array_keys(Store::SECTIONS['contact']['variants']) as $variant) {
        $store = contactStore([
            'layout'       => ['contact' => $variant],
            'contact_page' => [
                'heading'  => 'Visit or contact us',
                'branches' => [['name' => 'Matara branch', 'address' => 'Galle Road'], ['name' => 'Galle branch', 'address' => 'Main Street']],
                'fields'   => [...Store::DEFAULT_CONTACT_FIELDS, ['label' => 'Order number', 'type' => 'text']],
            ],
        ]);
        $html = view('ecommerce::storefront', [
            'store'      => $store,
            'template'   => 'classic',
            'layout'     => $store->resolvedLayout(),
            'products'   => collect(),
            'slides'     => collect(),
            'payMethods' => [['key' => 'cod', 'label' => 'Cash on delivery', 'online' => false]],
            'pages'      => [],
        ])->render();

        expect($html)->toContain("ct-{$variant}")
            ->and($html)->toContain('sf-cpage v-' . $variant)
            ->and($html)->toContain('Visit or contact us')
            ->and($html)->toContain('name="order_number"')
            ->and($html)->toContain('Matara branch')
            ->and($html)->toContain('maps.google.com/maps?q=')
            ->and($html)->toContain('id="sf-cf-branch"')
            ->and($html)->not->toContain('—');
    }
});

it('hides the form when it is turned off', function () {
    $store = contactStore(['contact_page' => ['form_on' => false]]);
    $html  = view('ecommerce::storefront', [
        'store' => $store, 'template' => 'classic', 'layout' => $store->resolvedLayout(), 'products' => collect(), 'slides' => collect(),
        'payMethods' => [], 'pages' => [],
    ])->render();

    expect($html)->not->toContain('class="sf-form sf-cform"');
});
