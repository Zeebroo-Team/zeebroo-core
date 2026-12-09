<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Modules\Business\Models\Business;
use Modules\Mail\Models\ScheduledMail;
use Modules\Pos\Services\PosMailComposeService;

beforeEach(function () {
    Storage::fake('local');

    Schema::create('mail_scheduled', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('business_id');
        $t->string('to_address', 190);
        $t->string('subject', 200);
        $t->text('body');
        $t->json('attachments')->nullable();
        $t->timestamp('scheduled_at');
        $t->string('status', 20)->default('pending');
        $t->timestamp('sent_at')->nullable();
        $t->text('error')->nullable();
        $t->timestamps();
    });
});

afterEach(function () {
    Schema::dropIfExists('mail_scheduled');
});

it('merges to and recipients into a de-duplicated lower-case list', function () {
    $list = app(PosMailComposeService::class)->normalizeRecipients(
        'Owner@Shop.com',
        ['a@x.com', ' owner@shop.com ', 'B@x.com', '', 'a@X.com'],
    );

    expect($list)->toBe(['owner@shop.com', 'a@x.com', 'b@x.com']);
});

it('previews with generic wording when there is no recipient', function () {
    $business       = new Business();
    $business->id   = 7;
    $business->name = 'abc solution';

    // No settings table in this test DB: stub the sender config.
    $config = Mockery::mock(\Modules\Mail\Services\BusinessMailConfig::class);
    $config->shouldReceive('get')->andReturn(['from_name' => null, 'from_address' => null]);
    app()->instance(\Modules\Mail\Services\BusinessMailConfig::class, $config);

    $preview = app(PosMailComposeService::class)->preview($business, null, 'Hello {{first_name}}', 'Dear {{customer_name}}, thanks!');

    expect($preview['known'])->toBeFalse()
        ->and($preview['subject'])->toBe('Hello there')
        ->and($preview['body'])->toBe('Dear Valued Customer, thanks!');
});

it('schedules one separate mail per recipient', function () {
    // Unsaved model: scheduling only reads the id, and saving a Business fires settings observers.
    $business     = new Business();
    $business->id = 7;

    $result = app(PosMailComposeService::class)->deliver(
        $business,
        ['a@x.com', 'b@x.com', 'c@x.com'],
        'Staff notice',
        'The shop opens late tomorrow.',
        [],
        now()->addDay()->toIso8601String(),
    );

    expect($result['sent'])->toHaveCount(3)
        ->and($result['failed'])->toBe([])
        ->and($result['scheduled'])->toBeTrue()
        ->and(ScheduledMail::where('business_id', 7)->pluck('to_address')->all())
            ->toEqualCanonicalizing(['a@x.com', 'b@x.com', 'c@x.com']);
});
