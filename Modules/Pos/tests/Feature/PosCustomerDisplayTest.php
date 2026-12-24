<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Business\Models\Business;
use Modules\Pos\Services\PosCustomerDisplayService;

// Customer display (second monitor) design: one business setting, cleaned on save,
// pictures and videos on the public disk. Builds only the tables it touches.
beforeEach(function () {
    foreach ([
        'database/migrations/0001_01_01_000000_create_users_table.php',
        'Modules/Business/database/migrations/2026_04_30_103500_create_businesses_table.php',
        'Modules/Settings/database/migrations/2026_04_30_181900_create_settings_table.php',
    ] as $file) {
        (require base_path($file))->up();
    }
    Storage::fake('public');
});

function cdBusiness(): Business
{
    $userId = DB::table('users')->insertGetId([
        'name' => 'Owner', 'email' => 'owner'.uniqid().'@example.test', 'password' => 'x',
    ]);

    return Business::findOrFail(DB::table('businesses')->insertGetId(['user_id' => $userId, 'name' => 'Abc Solution', 'category' => 'retail']));
}

it('gives the default design to a business that never saved one', function () {
    $s = app(PosCustomerDisplayService::class)->forBusiness(cdBusiness());

    expect($s['mode'])->toBe('normal')
        ->and(array_keys($s['screens']))->toBe(['welcome', 'thanks', 'next', 'ready'])
        ->and($s['screens']['thanks']['title'])->toBe('Thank you!')
        ->and($s['screens']['ready']['sound'])->toBeTrue()
        ->and($s['restaurant']['show_kitchen_status'])->toBeTrue()
        ->and($s['slideshow']['items'])->toBe([]);
});

it('keeps the restaurant options and the order ready screen', function () {
    $s = app(PosCustomerDisplayService::class)->update(cdBusiness(), [
        'restaurant' => ['show_kitchen_status' => false, 'show_charges' => '0', 'unknown' => true],
        'screens' => ['ready' => ['title' => 'Order up', 'sound' => false, 'for_dine_in' => 'off', 'duration' => 99, 'template' => 'nope']],
    ]);

    expect($s['restaurant'])->toBe(['show_order_label' => true, 'show_kitchen_status' => false, 'show_charges' => false])
        ->and($s['screens']['ready']['title'])->toBe('Order up')
        ->and($s['screens']['ready']['sound'])->toBeFalse()
        ->and($s['screens']['ready']['for_dine_in'])->toBeFalse()
        ->and($s['screens']['ready']['for_takeaway'])->toBeTrue()
        ->and($s['screens']['ready']['for_delivery'])->toBeTrue()
        ->and($s['screens']['ready']['duration'])->toBe(60)
        ->and($s['screens']['ready']['template'])->toBe('classic');
});

it('cleans bad values and keeps what the owner cleared', function () {
    $svc = app(PosCustomerDisplayService::class);
    $biz = cdBusiness();

    $s = $svc->update($biz, [
        'mode' => 'kiosk',                                     // unknown -> normal
        'theme' => ['accent' => 'red', 'font_scale' => 400],   // bad colour, clamped size
        'cart' => ['footer_text' => '   '],                    // cleared on purpose
        'screens' => [
            'welcome' => ['title' => '<b>Hello</b>', 'design' => 'image', 'image_url' => null],
            'thanks' => ['duration' => 0],
        ],
        'self_order' => ['ask_name' => false, 'require_name' => true, 'category_ids' => ['3', 0, 3, 'x']],
    ]);

    expect($s['mode'])->toBe('normal')
        ->and($s['theme']['accent'])->toBe('#2563eb')
        ->and($s['theme']['font_scale'])->toBe(140)
        ->and($s['cart']['footer_text'])->toBe('')
        ->and($s['screens']['welcome']['title'])->toBe('Hello')
        ->and($s['screens']['welcome']['design'])->toBe('template') // no picture -> designed screen
        ->and($s['screens']['thanks']['duration'])->toBe(2)
        ->and($s['self_order']['require_name'])->toBeFalse()
        ->and($s['self_order']['category_ids'])->toBe([3]);

    // Saved: read back the same
    expect($svc->forBusiness($biz->fresh()))->toBe($s);
});

it('keeps known templates, styles and overlays and drops unknown ones', function () {
    $svc = app(PosCustomerDisplayService::class);
    $biz = cdBusiness();

    $d = $svc->forBusiness($biz);
    expect($d['screens']['thanks']['template'])->toBe('classic')
        ->and($d['cart']['style'])->toBe('standard')
        ->and($d['idle']['template'])->toBe('fullscreen')
        ->and($d['idle']['overlay'])->toBe('none')
        ->and($d['theme']['show_copyright'])->toBeTrue()
        ->and($d['theme']['copyright_text'])->toBeNull();

    $s = $svc->update($biz, [
        'theme' => ['show_copyright' => false, 'copyright_text' => '<i>(c) Abc</i>'],
        'cart' => ['style' => 'receipt'],
        'idle' => ['template' => 'showcase', 'overlay' => 'bar', 'message' => 'Open daily', 'bg_color' => 'blue'],
        'screens' => [
            'welcome' => ['template' => 'minimal'],
            'thanks' => ['template' => 'neon'],   // unknown -> default
            'next' => ['template' => 'clock'],
        ],
    ]);

    expect($s['screens']['welcome']['template'])->toBe('minimal')
        ->and($s['screens']['thanks']['template'])->toBe('classic')
        ->and($s['screens']['next']['template'])->toBe('clock')
        ->and($s['cart']['style'])->toBe('receipt')
        ->and($s['idle']['template'])->toBe('showcase')
        ->and($s['idle']['overlay'])->toBe('bar')
        ->and($s['idle']['message'])->toBe('Open daily')
        ->and($s['idle']['bg_color'])->toBe('#0f172a')
        ->and($s['theme']['show_copyright'])->toBeFalse()
        ->and($s['theme']['copyright_text'])->toBe('(c) Abc');

    $bad = $svc->update($biz, ['cart' => ['style' => 'fancy'], 'idle' => ['template' => 'disco', 'overlay' => 'x']]);
    expect($bad['cart']['style'])->toBe('standard')
        ->and($bad['idle']['template'])->toBe('fullscreen')
        ->and($bad['idle']['overlay'])->toBe('none');
});

it('stores uploads in the business folder and drops links to another business', function () {
    $svc = app(PosCustomerDisplayService::class);
    $biz = cdBusiness();
    $other = cdBusiness();

    $img = $svc->storeMedia($biz, UploadedFile::fake()->image('promo.jpg', 1920, 1080));
    $vid = $svc->storeMedia($biz, UploadedFile::fake()->create('ad.mp4', 500, 'video/mp4'));
    $foreign = $svc->storeMedia($other, UploadedFile::fake()->image('theirs.png'));

    expect($img['type'])->toBe('image')
        ->and($vid['type'])->toBe('video')
        ->and($img['path'])->toStartWith('customer-display/'.$biz->id.'/');
    Storage::disk('public')->assertExists($img['path']);

    $s = $svc->update($biz, ['slideshow' => ['items' => [$img, $vid, $foreign, ['url' => 'javascript:alert(1)']]]]);

    expect(array_column($s['slideshow']['items'], 'url'))->toBe([$img['url'], $vid['url']]);
});

it('deletes a picture once the saved design no longer uses it', function () {
    $svc = app(PosCustomerDisplayService::class);
    $biz = cdBusiness();

    $a = $svc->storeMedia($biz, UploadedFile::fake()->image('a.jpg'));
    $b = $svc->storeMedia($biz, UploadedFile::fake()->image('b.jpg'));
    $svc->update($biz, [
        'slideshow' => ['items' => [$a]],
        'screens' => ['thanks' => ['design' => 'image', 'image_url' => $b['url']]],
    ]);

    // Slide removed, thank-you picture kept
    $s = $svc->update($biz, ['slideshow' => ['items' => []], 'screens' => ['thanks' => ['design' => 'image', 'image_url' => $b['url']]]]);

    Storage::disk('public')->assertMissing($a['path']);
    Storage::disk('public')->assertExists($b['path']);
    expect($s['screens']['thanks']['design'])->toBe('image');
});
