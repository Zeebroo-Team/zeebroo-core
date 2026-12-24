<?php

namespace Modules\Pos\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Business\Models\Business;

/**
 * Customer display (the second monitor that faces the customer at the till).
 *
 * The design is shared by every till of the business and kept as one business
 * setting (pos.customer_display). Which monitor a till uses, and whether it opens
 * on start, belong to that PC only and stay in the desktop app's own config.
 *
 *  - mode: `normal` (mirror the cashier's cart) or `self_order` (the customer
 *    picks products on a touch screen and sends the order to the till)
 *  - theme: colours, logo and name shown on every screen
 *  - cart: how the cart screen looks in normal mode
 *  - screens: welcome, thank you and next customer - each a designed screen
 *    (one of SCREEN_TEMPLATES, with title, message, colours) or a picture the
 *    business uploads
 *  - slideshow: photos and videos shown while no customer is being served
 *  - idle: how the idle screen is laid out (IDLE_TEMPLATES), its words and colours
 *  - self_order: texts and options for the self order screen
 *  - restaurant: what the cart screen adds on the Restaurant POS (table or
 *    order number, kitchen status, service charge and tax). The `ready` screen
 *    calls a takeaway order once the kitchen has it ready.
 *
 * Pictures and videos are stored on the public disk under
 * customer-display/{business_id}/ and cleaned up when no saved design uses them.
 */
class PosCustomerDisplayService
{
    public const KEY = 'pos.customer_display';

    public const MEDIA_DIR = 'customer-display';

    public const MAX_SLIDES = 30;

    public const MAX_IMAGE_KB = 10240;   // 10 MB

    public const MAX_VIDEO_KB = 102400;  // 100 MB

    public const IMAGE_EXT = ['jpg', 'jpeg', 'png', 'webp', 'gif'];

    public const VIDEO_EXT = ['mp4', 'webm'];

    public const SCREENS = ['welcome', 'thanks', 'next', 'ready'];

    /** Looks for a designed welcome / thank you / next customer screen. */
    public const SCREEN_TEMPLATES = ['classic', 'minimal', 'split', 'card', 'bold', 'elegant', 'clock', 'spotlight', 'banner'];

    /** Looks for the cart screen. */
    public const CART_STYLES = ['standard', 'minimal', 'receipt', 'bold'];

    /**
     * Looks for the idle screen (nobody at the till). fullscreen, ticker, showcase
     * and framed play the photos and videos; brand, clock and minimal are designed.
     */
    public const IDLE_TEMPLATES = ['fullscreen', 'ticker', 'showcase', 'framed', 'brand', 'clock', 'minimal'];

    /** What sits over the photos on the full screen idle template. */
    public const IDLE_OVERLAYS = ['none', 'badge', 'bar'];

    /** Uploads not used by any saved design are kept this long (another till may still be editing). */
    private const ORPHAN_GRACE_SECONDS = 86400;

    private const HEX_RE = '/^#[0-9a-fA-F]{6}$/';

    public function defaults(): array
    {
        return [
            'mode' => 'normal',
            'theme' => [
                'style' => 'dark',
                'accent' => '#2563eb',
                'show_logo' => true,
                'business_name' => null,
                'font_scale' => 100,
                'show_copyright' => true,
                'copyright_text' => null,
            ],
            'cart' => [
                'style' => 'standard',
                'layout' => 'split',
                'show_images' => true,
                'show_savings' => true,
                'side_media' => true,
                'header_text' => 'Your order',
                'footer_text' => 'Thank you for shopping with us',
            ],
            'screens' => [
                'welcome' => [
                    'enabled' => true,
                    'design' => 'template',
                    'template' => 'classic',
                    'image_url' => null,
                    'title' => 'Welcome',
                    'message' => 'We are happy to see you. Your items will show here.',
                    'bg_color' => '#0f172a',
                    'text_color' => '#ffffff',
                    'show_logo' => true,
                    'in_slideshow' => true,
                    'duration' => 8,
                ],
                'thanks' => [
                    'enabled' => true,
                    'design' => 'template',
                    'template' => 'classic',
                    'image_url' => null,
                    'title' => 'Thank you!',
                    'message' => 'Please come again.',
                    'bg_color' => '#14532d',
                    'text_color' => '#ffffff',
                    'show_logo' => true,
                    'show_totals' => true,
                    'duration' => 6,
                ],
                'next' => [
                    'enabled' => true,
                    'design' => 'template',
                    'template' => 'classic',
                    'image_url' => null,
                    'title' => 'Next customer, please',
                    'message' => 'This counter is ready for you.',
                    'bg_color' => '#1e3a8a',
                    'text_color' => '#ffffff',
                    'show_logo' => true,
                    'duration' => 5,
                ],
                // Restaurant POS: a takeaway order the kitchen has ready
                'ready' => [
                    'enabled' => true,
                    'design' => 'template',
                    'template' => 'classic',
                    'image_url' => null,
                    'title' => 'Your order is ready',
                    'message' => 'Please collect it at the counter.',
                    'bg_color' => '#7c2d12',
                    'text_color' => '#ffffff',
                    'show_logo' => true,
                    'sound' => true,
                    // Which orders are called: takeaway number, delivery number, dine in table
                    'for_takeaway' => true,
                    'for_delivery' => true,
                    'for_dine_in' => true,
                    'duration' => 10,
                ],
            ],
            'slideshow' => [
                'enabled' => true,
                'interval' => 8,
                'transition' => 'fade',
                'mute' => true,
                'items' => [],
            ],
            'idle' => [
                'template' => 'fullscreen',
                'overlay' => 'none',
                'title' => 'Welcome',
                'message' => "Ask us about today's offers.",
                'bg_color' => '#0f172a',
                'text_color' => '#ffffff',
            ],
            'self_order' => [
                'title' => 'Order here',
                'start_text' => 'Touch the screen to start your order',
                'show_out_of_stock' => false,
                'ask_name' => true,
                'require_name' => false,
                'category_ids' => [],
                'placed_title' => 'Order sent!',
                'placed_message' => 'Please pay at the counter. Show your order number to the cashier.',
                'inactivity_reset' => 90,
            ],
            'restaurant' => [
                'show_order_label' => true,
                'show_kitchen_status' => true,
                'show_charges' => true,
            ],
        ];
    }

    /** The saved design merged over the defaults (keys added later get their default). */
    public function forBusiness(Business $business): array
    {
        $saved = $business->getSetting(self::KEY, []);

        return $this->sanitize(is_array($saved) ? $saved : []);
    }

    /**
     * Everything the desktop needs in one answer: the design plus the business
     * name, logo and money format the display shows.
     */
    public function payload(Business $business): array
    {
        $pos = app(PosSettingsService::class);
        $logo = '';
        $currency = (string) ($business->getSetting('business.currency', '') ?: '');
        $position = strtolower((string) ($business->getSetting(PosSettingsService::KEY_CURRENCY_POSITION, 'after') ?: 'after'));
        try {
            $settings = $pos->forBusiness($business);
            $logo = (string) ($settings['business_logo_url'] ?? '');
            $currency = (string) ($settings['currency'] ?? $currency);
            $position = (string) ($settings['currency_position'] ?? $position);
        } catch (\Throwable) {
            // The display still works with the plain business record
        }

        return [
            'settings' => $this->forBusiness($business),
            'business' => [
                'name' => (string) $business->name,
                'logo_url' => $logo !== '' ? $logo : null,
                'currency' => $currency,
                'currency_position' => $position === 'before' ? 'before' : 'after',
            ],
            'limits' => [
                'max_slides' => self::MAX_SLIDES,
                'max_image_mb' => (int) (self::MAX_IMAGE_KB / 1024),
                'max_video_mb' => (int) (self::MAX_VIDEO_KB / 1024),
                'image_types' => self::IMAGE_EXT,
                'video_types' => self::VIDEO_EXT,
            ],
        ];
    }

    public function update(Business $business, array $input): array
    {
        $before = $this->forBusiness($business);
        $clean = $this->sanitize($input, $business);
        $business->setSetting(self::KEY, $clean);

        $this->cleanupMedia($business, $before, $clean);

        return $clean;
    }

    /** Stores one uploaded picture or video and returns what a slide or screen keeps. */
    public function storeMedia(Business $business, UploadedFile $file): array
    {
        $ext = strtolower($file->getClientOriginalExtension() ?: $file->extension() ?: '');
        $type = in_array($ext, self::VIDEO_EXT, true) ? 'video' : 'image';
        $dir = self::MEDIA_DIR.'/'.$business->id;
        $name = Str::lower(Str::random(24)).'.'.$ext;

        $path = $file->storeAs($dir, $name, 'public');

        return [
            'id' => Str::lower(Str::random(10)),
            'type' => $type,
            // Absolute: the desktop app and the display window load it from their own origin
            'url' => url(Storage::disk('public')->url($path)),
            'path' => $path,
            'name' => Str::limit((string) $file->getClientOriginalName(), 120, ''),
            'size' => (int) $file->getSize(),
        ];
    }

    // ── Cleaning ────────────────────────────────────────────────────────────

    public function sanitize(array $in, ?Business $business = null): array
    {
        $d = $this->defaults();
        $theme = (array) ($in['theme'] ?? []);
        $cart = (array) ($in['cart'] ?? []);
        $slides = (array) ($in['slideshow'] ?? []);
        $self = (array) ($in['self_order'] ?? []);
        $idle = (array) ($in['idle'] ?? []);
        $rst = (array) ($in['restaurant'] ?? []);

        $out = [
            'mode' => $this->pick($in['mode'] ?? null, ['normal', 'self_order'], $d['mode']),
            'theme' => [
                'style' => $this->pick($theme['style'] ?? null, ['dark', 'light'], $d['theme']['style']),
                'accent' => $this->color($theme['accent'] ?? null, $d['theme']['accent']),
                'show_logo' => $this->bool($theme, 'show_logo', $d['theme']['show_logo']),
                'business_name' => $this->str($theme, 'business_name', 80),
                'font_scale' => $this->int($theme['font_scale'] ?? null, 80, 140, $d['theme']['font_scale']),
                'show_copyright' => $this->bool($theme, 'show_copyright', $d['theme']['show_copyright']),
                'copyright_text' => $this->str($theme, 'copyright_text', 120),
            ],
            'cart' => [
                'style' => $this->pick($cart['style'] ?? null, self::CART_STYLES, $d['cart']['style']),
                'layout' => $this->pick($cart['layout'] ?? null, ['split', 'full'], $d['cart']['layout']),
                'show_images' => $this->bool($cart, 'show_images', $d['cart']['show_images']),
                'show_savings' => $this->bool($cart, 'show_savings', $d['cart']['show_savings']),
                'side_media' => $this->bool($cart, 'side_media', $d['cart']['side_media']),
                'header_text' => $this->str($cart, 'header_text', 60, $d['cart']['header_text']),
                'footer_text' => $this->str($cart, 'footer_text', 160, $d['cart']['footer_text']),
            ],
            'screens' => [],
            'slideshow' => [
                'enabled' => $this->bool($slides, 'enabled', $d['slideshow']['enabled']),
                'interval' => $this->int($slides['interval'] ?? null, 3, 120, $d['slideshow']['interval']),
                'transition' => $this->pick($slides['transition'] ?? null, ['fade', 'slide', 'zoom', 'none'], $d['slideshow']['transition']),
                'mute' => $this->bool($slides, 'mute', $d['slideshow']['mute']),
                'items' => $this->slides((array) ($slides['items'] ?? []), $business),
            ],
            'idle' => [
                'template' => $this->pick($idle['template'] ?? null, self::IDLE_TEMPLATES, $d['idle']['template']),
                'overlay' => $this->pick($idle['overlay'] ?? null, self::IDLE_OVERLAYS, $d['idle']['overlay']),
                'title' => $this->str($idle, 'title', 80, $d['idle']['title']),
                'message' => $this->str($idle, 'message', 200, $d['idle']['message']),
                'bg_color' => $this->color($idle['bg_color'] ?? null, $d['idle']['bg_color']),
                'text_color' => $this->color($idle['text_color'] ?? null, $d['idle']['text_color']),
            ],
            'self_order' => [
                'title' => $this->str($self, 'title', 60, $d['self_order']['title']),
                'start_text' => $this->str($self, 'start_text', 120, $d['self_order']['start_text']),
                'show_out_of_stock' => $this->bool($self, 'show_out_of_stock', $d['self_order']['show_out_of_stock']),
                'ask_name' => $this->bool($self, 'ask_name', $d['self_order']['ask_name']),
                'require_name' => $this->bool($self, 'require_name', $d['self_order']['require_name']),
                'category_ids' => array_values(array_unique(array_filter(array_map('intval', (array) ($self['category_ids'] ?? [])), fn ($v) => $v > 0))),
                'placed_title' => $this->str($self, 'placed_title', 60, $d['self_order']['placed_title']),
                'placed_message' => $this->str($self, 'placed_message', 200, $d['self_order']['placed_message']),
                'inactivity_reset' => $this->int($self['inactivity_reset'] ?? null, 20, 600, $d['self_order']['inactivity_reset']),
            ],
            'restaurant' => [
                'show_order_label' => $this->bool($rst, 'show_order_label', $d['restaurant']['show_order_label']),
                'show_kitchen_status' => $this->bool($rst, 'show_kitchen_status', $d['restaurant']['show_kitchen_status']),
                'show_charges' => $this->bool($rst, 'show_charges', $d['restaurant']['show_charges']),
            ],
        ];
        // A name can only be required when it is asked for
        if (! $out['self_order']['ask_name']) {
            $out['self_order']['require_name'] = false;
        }

        foreach (self::SCREENS as $key) {
            $def = $d['screens'][$key];
            $s = (array) ($in['screens'][$key] ?? []);
            $screen = [
                'enabled' => $this->bool($s, 'enabled', $def['enabled']),
                'design' => $this->pick($s['design'] ?? null, ['template', 'image'], $def['design']),
                'template' => $this->pick($s['template'] ?? null, self::SCREEN_TEMPLATES, $def['template']),
                'image_url' => $this->mediaUrl($s['image_url'] ?? null, $business),
                'title' => $this->str($s, 'title', 80, $def['title']),
                'message' => $this->str($s, 'message', 240, $def['message']),
                'bg_color' => $this->color($s['bg_color'] ?? null, $def['bg_color']),
                'text_color' => $this->color($s['text_color'] ?? null, $def['text_color']),
                'show_logo' => $this->bool($s, 'show_logo', $def['show_logo']),
                'duration' => $this->int($s['duration'] ?? null, 2, 60, $def['duration']),
            ];
            if ($key === 'welcome') {
                $screen['in_slideshow'] = $this->bool($s, 'in_slideshow', $def['in_slideshow']);
            }
            if ($key === 'thanks') {
                $screen['show_totals'] = $this->bool($s, 'show_totals', $def['show_totals']);
            }
            if ($key === 'ready') {
                foreach (['sound', 'for_takeaway', 'for_delivery', 'for_dine_in'] as $flag) {
                    $screen[$flag] = $this->bool($s, $flag, $def[$flag]);
                }
            }
            // A picture screen without a picture falls back to the designed screen
            if ($screen['design'] === 'image' && ! $screen['image_url']) {
                $screen['design'] = 'template';
            }
            $out['screens'][$key] = $screen;
        }

        return $out;
    }

    private function slides(array $items, ?Business $business): array
    {
        $out = [];
        foreach ($items as $item) {
            if (! is_array($item) || count($out) >= self::MAX_SLIDES) {
                continue;
            }
            $url = $this->mediaUrl($item['url'] ?? null, $business);
            if (! $url) {
                continue;
            }
            $type = ($item['type'] ?? '') === 'video' ? 'video' : 'image';
            $id = preg_replace('/[^a-z0-9]/i', '', (string) ($item['id'] ?? '')) ?: Str::lower(Str::random(10));
            $out[] = [
                'id' => substr($id, 0, 20),
                'type' => $type,
                'url' => $url,
                'path' => $this->pathFromUrl($url),
                'name' => $this->str($item, 'name', 120),
                // Images: seconds on screen (null = the slideshow interval). Videos play to the end.
                'duration' => $type === 'image' && isset($item['duration']) && $item['duration'] !== ''
                    ? $this->int($item['duration'], 2, 120, null) : null,
                'enabled' => $this->bool($item, 'enabled', true),
            ];
        }

        return $out;
    }

    /**
     * Only web addresses are kept. When the business is known, files of ours must
     * sit in its own folder - a pasted link to another business's upload is dropped.
     */
    private function mediaUrl(mixed $url, ?Business $business): ?string
    {
        $url = trim((string) ($url ?? ''));
        if ($url === '' || strlen($url) > 1000 || ! preg_match('#^https?://#i', $url)) {
            return null;
        }
        $path = $this->pathFromUrl($url);
        if ($path !== null && $business !== null && ! str_starts_with($path, self::MEDIA_DIR.'/'.$business->id.'/')) {
            return null;
        }

        return $url;
    }

    /** customer-display/{id}/file.ext for our own uploads, null for any other address. */
    private function pathFromUrl(string $url): ?string
    {
        if (! preg_match('#/storage/('.preg_quote(self::MEDIA_DIR, '#').'/\d+/[A-Za-z0-9._-]+)$#', parse_url($url, PHP_URL_PATH) ?: '', $m)) {
            return null;
        }

        return str_contains($m[1], '..') ? null : $m[1];
    }

    /** Deletes uploads the old design used and the new one dropped, plus old unused uploads. */
    private function cleanupMedia(Business $business, array $before, array $after): void
    {
        $used = $this->usedPaths($after);
        $dropped = array_diff($this->usedPaths($before), $used);
        $disk = Storage::disk('public');

        foreach ($dropped as $path) {
            $disk->delete($path);
        }

        $dir = self::MEDIA_DIR.'/'.$business->id;
        foreach ($disk->files($dir) as $path) {
            if (in_array($path, $used, true)) {
                continue;
            }
            try {
                if (time() - $disk->lastModified($path) > self::ORPHAN_GRACE_SECONDS) {
                    $disk->delete($path);
                }
            } catch (\Throwable) {
                // A file that can't be read is left alone
            }
        }
    }

    private function usedPaths(array $settings): array
    {
        $urls = array_column($settings['slideshow']['items'] ?? [], 'url');
        foreach (self::SCREENS as $key) {
            $urls[] = $settings['screens'][$key]['image_url'] ?? null;
        }

        return array_values(array_filter(array_map(fn ($u) => $u ? $this->pathFromUrl($u) : null, $urls)));
    }

    // ── Small cleaners ──────────────────────────────────────────────────────

    private function pick(mixed $value, array $allowed, string $default): string
    {
        return in_array($value, $allowed, true) ? $value : $default;
    }

    private function bool(array $src, string $key, bool $default): bool
    {
        if (! array_key_exists($key, $src)) {
            return $default;
        }

        return filter_var($src[$key], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? $default;
    }

    private function int(mixed $value, int $min, int $max, ?int $default): ?int
    {
        if (! is_numeric($value)) {
            return $default;
        }

        return max($min, min($max, (int) round((float) $value)));
    }

    private function color(mixed $value, string $default): string
    {
        $value = is_string($value) ? trim($value) : '';

        return preg_match(self::HEX_RE, $value) ? strtolower($value) : $default;
    }

    /**
     * A missing key gets its default; a key sent empty stays empty (the owner cleared it).
     * Tags and repeated whitespace are taken out.
     */
    private function str(array $src, string $key, int $max, ?string $default = null): ?string
    {
        if (! array_key_exists($key, $src)) {
            return $default;
        }
        $value = trim(strip_tags((string) ($src[$key] ?? '')));
        $value = preg_replace('/\s+/u', ' ', $value) ?? '';
        if ($value === '') {
            return $default === null ? null : '';
        }

        return mb_substr($value, 0, $max);
    }
}
