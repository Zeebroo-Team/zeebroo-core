<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Business\Models\Business;
use Modules\Ecommerce\Services\ListingService;

// Online products read product categories live from the catalog (no copies).
beforeEach(function () {
    Schema::create('products', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('business_id');
        $t->string('name');
        $t->string('sku')->nullable();
        $t->decimal('unit_price', 12, 2)->default(0);
        $t->decimal('stock_quantity', 12, 2)->default(0);
        $t->boolean('is_active')->default(true);
        $t->unsignedBigInteger('image_file_id')->nullable();
        $t->unsignedBigInteger('parent_product_id')->nullable();
        $t->boolean('has_variants')->default(false);
        $t->timestamps();
    });
    Schema::create('product_categories', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('business_id');
        $t->unsignedBigInteger('parent_id')->nullable();
        $t->string('name');
        $t->integer('sort_order')->default(0);
        $t->boolean('is_active')->default(true);
        $t->timestamps();
    });
    Schema::create('product_product_category', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('product_id');
        $t->unsignedBigInteger('product_category_id');
        $t->timestamps();
    });
    Schema::create('ecom_listings', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('business_id');
        $t->unsignedBigInteger('product_id');
        $t->boolean('is_published')->default(true);
        $t->boolean('is_featured')->default(false);
        $t->decimal('online_price', 12, 2)->nullable();
        $t->decimal('compare_at_price', 12, 2)->nullable();
        $t->string('title')->nullable();
        $t->text('description')->nullable();
        $t->json('variant_ids')->nullable();
        $t->integer('sort_order')->default(0);
        $t->timestamps();
    });

    $now = now();
    DB::table('product_categories')->insert([
        ['id' => 1, 'business_id' => 1, 'parent_id' => null, 'name' => 'Beverages', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
        ['id' => 2, 'business_id' => 1, 'parent_id' => 1,    'name' => 'Tea',       'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
        ['id' => 3, 'business_id' => 1, 'parent_id' => null, 'name' => 'Bakery',    'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
        ['id' => 4, 'business_id' => 2, 'parent_id' => null, 'name' => 'Other biz', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
    ]);
    DB::table('products')->insert([
        ['id' => 10, 'business_id' => 1, 'name' => 'Cola',  'is_active' => true],
        ['id' => 11, 'business_id' => 1, 'name' => 'Green Tea', 'is_active' => true],
        ['id' => 12, 'business_id' => 1, 'name' => 'Bun',   'is_active' => true],
    ]);
    DB::table('product_product_category')->insert([
        ['product_id' => 10, 'product_category_id' => 1],
        ['product_id' => 11, 'product_category_id' => 2],
        ['product_id' => 12, 'product_category_id' => 3],
    ]);
    DB::table('ecom_listings')->insert(['business_id' => 1, 'product_id' => 10]);

    $this->biz = (new Business)->forceFill(['id' => 1]);
    $this->svc = app(ListingService::class);
});

it('counts online and not-yet-online products per category, parents including subcategories', function () {
    $cats = $this->svc->categories($this->biz)->keyBy('id');

    expect($cats->keys()->all())->toBe([3, 1, 2]) // Bakery, Beverages, then its sub Tea
        ->and($cats[1])->toMatchArray(['online' => 1, 'not_online' => 1])
        ->and($cats[2])->toMatchArray(['parent_name' => 'Beverages', 'online' => 0, 'not_online' => 1])
        ->and($cats[3])->toMatchArray(['online' => 0, 'not_online' => 1]);
});

it('filters add-product candidates by category including subcategories', function () {
    expect($this->svc->candidates($this->biz, '', 1)->pluck('id')->all())->toBe([11])
        ->and($this->svc->candidates($this->biz, '', 3)->pluck('id')->all())->toBe([12]);
});

it('shows a listing\'s categories and filters listings by category', function () {
    $list = $this->svc->list($this->biz, ['category_id' => 1]);

    expect($list)->toHaveCount(1)
        ->and($this->svc->format($list->first())['categories'])->toBe([['id' => 1, 'name' => 'Beverages', 'parent_id' => null]])
        ->and($this->svc->list($this->biz, ['category_id' => 3]))->toHaveCount(0);
});
