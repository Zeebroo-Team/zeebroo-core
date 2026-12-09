<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Modules\Business\Models\Business;
use Modules\Mail\Mail\ComposedMail;
use Modules\Mail\Models\ScheduledMail;
use Modules\Mail\Services\MailAttachmentService;
use Modules\Mail\Services\ScheduledMailService;

beforeEach(function () {
    Storage::fake('local');

    Schema::create('businesses', function (Blueprint $t) {
        $t->id();
        $t->string('name')->nullable();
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
    Schema::dropIfExists('mail_scheduled');
    Schema::dropIfExists('businesses');
});

it('decodes base64 attachments and sanitises file names', function () {
    $files = app(MailAttachmentService::class)->decode([
        ['name' => '../../etc/invoice.pdf', 'mime' => 'application/pdf', 'data' => base64_encode('%PDF-1')],
        ['name' => 'photo.png', 'data' => base64_encode('png-bytes')],
    ]);

    expect($files)->toHaveCount(2)
        ->and($files[0]['name'])->toBe('invoice.pdf')
        ->and($files[0]['data'])->toBe('%PDF-1')
        ->and($files[1]['mime'])->toBeNull();
});

it('rejects invalid base64 and oversize totals', function () {
    $svc = app(MailAttachmentService::class);

    expect(fn () => $svc->decode([['name' => 'x.txt', 'data' => '***not base64***']]))
        ->toThrow(ValidationException::class);

    $big = base64_encode(str_repeat('a', MailAttachmentService::MAX_TOTAL_BYTES + 1));
    expect(fn () => $svc->decode([['name' => 'big.bin', 'data' => $big]]))
        ->toThrow(ValidationException::class);
});

it('attaches in-memory files to the composed mail', function () {
    $mail = new ComposedMail('Hi', 'Body', files: [
        ['name' => 'a.txt', 'mime' => 'text/plain', 'data' => 'hello'],
        ['name' => 'b.csv', 'mime' => null, 'data' => 'x,y'],
    ]);

    expect($mail->attachments())->toHaveCount(2);
});

it('stores scheduled attachments and removes them on cancel', function () {
    // Unsaved model: scheduling only reads the id, and saving a Business fires settings observers.
    $business     = new Business();
    $business->id = 1;
    $svc      = app(ScheduledMailService::class);
    $files    = app(MailAttachmentService::class)->decode([
        ['name' => 'quote.pdf', 'mime' => 'application/pdf', 'data' => base64_encode('%PDF-1')],
    ]);

    $scheduled = $svc->schedule($business, [
        'to'           => 'a@example.com',
        'subject'      => 'Later',
        'body'         => 'Body',
        'scheduled_at' => now()->addHour(),
        'files'        => $files,
    ]);

    $stored = $scheduled->fresh()->attachments;
    expect($stored)->toHaveCount(1)
        ->and($stored[0]['name'])->toBe('quote.pdf');
    Storage::disk('local')->assertExists($stored[0]['path']);

    expect((new ComposedMail('S', 'B', files: $stored))->attachments())->toHaveCount(1);

    expect($svc->cancel($scheduled))->toBeTrue();
    Storage::disk('local')->assertMissing($stored[0]['path']);
    expect($scheduled->fresh()->status)->toBe(ScheduledMail::STATUS_CANCELLED);
});

it('stores a scheduled time sent with an offset as the matching app-timezone instant', function () {
    $business     = new Business();
    $business->id = 1;

    // 14:00 in Sri Lanka (+05:30) is 08:30 UTC.
    $scheduled = app(ScheduledMailService::class)->schedule($business, [
        'to'           => 'a@example.com',
        'subject'      => 'Later',
        'body'         => 'Body',
        'scheduled_at' => '2030-01-15T14:00:00+05:30',
    ]);

    expect($scheduled->fresh()->scheduled_at->copy()->utc()->format('Y-m-d H:i'))->toBe('2030-01-15 08:30');

    // The desktop sends the UTC ISO form produced by Date#toISOString().
    $utc = app(ScheduledMailService::class)->schedule($business, [
        'to'           => 'a@example.com',
        'subject'      => 'Later',
        'body'         => 'Body',
        'scheduled_at' => '2030-01-15T08:30:00.000Z',
    ]);

    expect($utc->fresh()->scheduled_at->copy()->utc()->format('Y-m-d H:i'))->toBe('2030-01-15 08:30');
});
