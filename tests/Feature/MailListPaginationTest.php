<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Business\Models\Business;
use Modules\Mail\Models\MailMessage;
use Modules\Pos\Services\PosMailListService;

beforeEach(function () {
    Schema::create('mail_messages', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('business_id');
        $t->unsignedBigInteger('mailbox_id')->nullable();
        $t->string('direction', 20);
        $t->string('uid')->nullable();
        $t->string('message_id')->nullable();
        $t->string('from_address')->nullable();
        $t->string('from_name')->nullable();
        $t->string('to_address')->nullable();
        $t->string('subject')->nullable();
        $t->text('body_text')->nullable();
        $t->longText('body_html')->nullable();
        $t->boolean('is_read')->default(false);
        $t->timestamp('occurred_at')->nullable();
        $t->timestamps();
    });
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
    Schema::dropIfExists('mail_messages');
    Schema::dropIfExists('mail_scheduled');
});

function listBusiness(): Business
{
    $b     = new Business();
    $b->id = 5;

    return $b;
}

function sentMail(string $to, string $subject, string $at, int $business = 5): void
{
    DB::table('mail_messages')->insert([
        'business_id' => $business,
        'direction'   => MailMessage::DIRECTION_OUTBOUND,
        'from_address'=> 'shop@x.com',
        'to_address'  => $to,
        'subject'     => $subject,
        'body_text'   => 'Body of ' . $subject,
        'is_read'     => true,
        'occurred_at' => $at,
    ]);
}

it('paginates sent threads grouped by recipient, newest first', function () {
    sentMail('a@x.com', 'A1', '2026-12-01 10:00:00');
    sentMail('A@x.com', 'A2', '2026-12-05 10:00:00');
    sentMail('b@x.com', 'B1', '2026-12-04 10:00:00');
    sentMail('c@x.com', 'C1', '2026-12-03 10:00:00');
    sentMail('z@x.com', 'Other shop', '2026-12-09 10:00:00', 6);

    $svc   = app(PosMailListService::class);
    $page1 = $svc->threads(listBusiness(), 'sent', '', '', 1, 2);
    $page2 = $svc->threads(listBusiness(), 'sent', '', '', 2, 2);

    expect($page1['meta'])->toMatchArray(['current_page' => 1, 'last_page' => 2, 'total' => 3, 'from' => 1, 'to' => 2])
        ->and($page1['data']->pluck('contact_email')->all())->toBe(['a@x.com', 'b@x.com'])
        ->and($page1['data'][0]['message_count'])->toBe(2)
        ->and($page1['data'][0]['latest_subject'])->toBe('A2')
        ->and($page2['data']->pluck('contact_email')->all())->toBe(['c@x.com'])
        ->and($page2['meta'])->toMatchArray(['from' => 3, 'to' => 3]);
});

it('counts only threads matching the search', function () {
    sentMail('a@x.com', 'Invoice 1', '2026-12-01 10:00:00');
    sentMail('b@x.com', 'Hello', '2026-12-02 10:00:00');

    $res = app(PosMailListService::class)->threads(listBusiness(), 'sent', 'invoice', '', 1, 20);

    expect($res['meta']['total'])->toBe(1)
        ->and($res['data'][0]['contact_email'])->toBe('a@x.com');
});

it('paginates pending scheduled mail soonest first', function () {
    foreach ([3, 1, 2] as $day) {
        DB::table('mail_scheduled')->insert([
            'business_id'  => 5,
            'to_address'   => "d{$day}@x.com",
            'subject'      => "Day {$day}",
            'body'         => 'x',
            'scheduled_at' => Carbon::parse("2026-12-1{$day} 09:00:00"),
            'status'       => 'pending',
        ]);
    }
    DB::table('mail_scheduled')->insert([
        'business_id' => 5, 'to_address' => 'gone@x.com', 'subject' => 'Cancelled', 'body' => 'x',
        'scheduled_at' => Carbon::parse('2026-12-10 09:00:00'), 'status' => 'cancelled',
    ]);

    $res = app(PosMailListService::class)->scheduled(listBusiness(), 1, 2);

    expect($res['meta'])->toMatchArray(['total' => 3, 'last_page' => 2, 'per_page' => 2])
        ->and($res['data']->pluck('subject')->all())->toBe(['Day 1', 'Day 2']);
});

it('clamps per page to sensible bounds', function () {
    expect(PosMailListService::perPage(null))->toBe(20)
        ->and(PosMailListService::perPage('0'))->toBe(20)
        ->and(PosMailListService::perPage(50))->toBe(50)
        ->and(PosMailListService::perPage(5000))->toBe(100);
});
