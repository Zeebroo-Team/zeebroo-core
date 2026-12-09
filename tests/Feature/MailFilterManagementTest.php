<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\Business\Models\Business;
use Modules\Mail\Models\MailFilter;
use Modules\Mail\Services\MailFilterService;

beforeEach(function () {
    Schema::create('businesses', function (Blueprint $t) {
        $t->id();
        $t->string('name')->nullable();
        $t->timestamps();
    });
    Schema::create('mail_filters', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('business_id');
        $t->string('field', 20);
        $t->string('value', 190);
        $t->string('action', 20);
        $t->boolean('is_active')->default(true);
        $t->unsignedInteger('sort_order')->default(0);
        $t->timestamps();
    });
});

afterEach(function () {
    Schema::dropIfExists('mail_filters');
    Schema::dropIfExists('businesses');
});

function makeFilterBusiness(): Business
{
    $b = new Business();
    $b->forceFill(['name' => 'Shop'])->saveQuietly();

    return $b;
}

it('creates filters at the end of the order and reorders them', function () {
    $svc = app(MailFilterService::class);
    $biz = makeFilterBusiness();

    $a = $svc->create($biz, ['field' => 'from', 'value' => 'news@x.com', 'action' => 'delete', 'is_active' => true]);
    $b = $svc->create($biz, ['field' => 'subject', 'value' => 'promo', 'action' => 'mark_read', 'is_active' => true]);

    expect($a->sort_order)->toBe(1)->and($b->sort_order)->toBe(2);

    $svc->reorder($biz, [$b->id, $a->id]);

    expect($svc->listForBusiness($biz)->pluck('id')->all())->toBe([$b->id, $a->id]);
});

it('applies the first matching active filter only', function () {
    $svc = app(MailFilterService::class);
    $biz = makeFilterBusiness();

    $off = $svc->create($biz, ['field' => 'subject', 'value' => 'SALE', 'action' => 'delete', 'is_active' => true]);
    $svc->create($biz, ['field' => 'subject', 'value' => 'sale', 'action' => 'mark_read', 'is_active' => true]);

    expect($svc->resolveAction($biz, 'a@b.com', 'A', 'Big sale today'))->toBe('delete');

    $svc->update($off, ['field' => 'subject', 'value' => 'SALE', 'action' => 'delete', 'is_active' => false]);

    expect($svc->resolveAction($biz, 'a@b.com', 'A', 'Big sale today'))->toBe('mark_read')
        ->and($svc->resolveAction($biz, 'a@b.com', 'A', 'Invoice'))->toBeNull();
});

it('does not let one business touch another business filter', function () {
    $svc = app(MailFilterService::class);
    $mine  = makeFilterBusiness();
    $other = makeFilterBusiness();

    $svc->create($other, ['field' => 'from', 'value' => 'first', 'action' => 'delete']);
    $f = $svc->create($other, ['field' => 'from', 'value' => 'x', 'action' => 'delete']);

    expect($f->sort_order)->toBe(2)
        ->and($svc->filterForBusiness($mine, $f))->toBeNull();

    $svc->reorder($mine, [$f->id]);
    expect(MailFilter::find($f->id)->sort_order)->toBe(2);
});
