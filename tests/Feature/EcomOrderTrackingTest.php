<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Ecommerce\Models\Store;

// Storefront order tracking: order number + checkout phone, POST /shop/{slug}/track.
beforeEach(function () {
    Schema::create('ecom_stores', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('business_id');
        $t->string('name');
        $t->string('slug')->unique();
        $t->string('template', 30)->default('classic');
        $t->boolean('is_published')->default(false);
        $t->decimal('shipping_flat_rate', 12, 2)->default(0);
        $t->timestamps();
    });
    Schema::create('ecom_orders', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('business_id');
        $t->string('order_no');
        $t->string('access_token')->nullable();
        $t->string('customer_name')->nullable();
        $t->string('customer_phone')->nullable();
        $t->string('status')->default('pending');
        $t->string('payment_method')->default('cod');
        $t->string('payment_status')->default('unpaid');
        $t->string('tracking_no')->nullable();
        $t->decimal('subtotal', 12, 2)->default(0);
        $t->decimal('shipping_fee', 12, 2)->default(0);
        $t->decimal('total', 12, 2)->default(0);
        $t->timestamp('placed_at')->nullable();
        $t->timestamps();
    });
    Schema::create('ecom_order_items', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('order_id');
        $t->string('name');
        $t->decimal('quantity', 12, 3);
        $t->decimal('line_total', 12, 2);
    });

    Store::create(['business_id' => 5, 'name' => 'ABC', 'slug' => 'abc', 'is_published' => true]);
    $id = DB::table('ecom_orders')->insertGetId([
        'business_id' => 5, 'order_no' => 'WEB-0007', 'access_token' => str_repeat('a', 48), 'customer_phone' => '077 123 4567',
        'status' => 'shipped', 'tracking_no' => 'TRK1', 'total' => 25, 'placed_at' => now(),
    ]);
    DB::table('ecom_order_items')->insert(['order_id' => $id, 'name' => 'Mug', 'quantity' => 2, 'line_total' => 25]);
    // Another business's order with the same number must never match.
    DB::table('ecom_orders')->insert(['business_id' => 9, 'order_no' => 'WEB-0008', 'customer_phone' => '0771234567', 'total' => 1]);
});

it('finds an order by number and phone, in any phone format', function () {
    $this->postJson('/shop/abc/track', ['order_no' => 'WEB-0007', 'phone' => '+94 77 123 4567'])
        ->assertOk()
        ->assertJsonPath('data.status', 'shipped')
        ->assertJsonPath('data.tracking_no', 'TRK1')
        ->assertJsonPath('data.payment_method', 'Cash on delivery')
        ->assertJsonPath('data.items.0.name', 'Mug')
        ->assertJsonMissingPath('data.access_token');
});

it('refuses a wrong phone or another store\'s order', function () {
    $this->postJson('/shop/abc/track', ['order_no' => 'WEB-0007', 'phone' => '0779999999'])->assertNotFound();
    $this->postJson('/shop/abc/track', ['order_no' => 'WEB-0008', 'phone' => '0771234567'])->assertNotFound();
    $this->postJson('/shop/abc/track', ['order_no' => 'WEB-0007'])->assertUnprocessable();
});
