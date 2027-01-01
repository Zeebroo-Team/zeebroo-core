<?php

namespace Modules\Hotel\Support;

use Illuminate\Support\Str;
use Modules\Restaurant\Support\MenuDesignCatalog;

/**
 * What the Guest Page Designer offers, and the one place that decides which design is safe to put on a page.
 * The desktop app gets these lists from the server. The shape of each template is in guest-page.blade.php (.t-key).
 */
class GuestPageCatalog
{
    /** Buttons a guest taps in place of typing. key: [service, button, text it writes]. The hotel chooses which ones show. */
    private const QUICK = [
        'wake_up'   => ['requests', 'Wake-up call', 'Wake-up call at'],
        'clean'     => ['requests', 'Clean my room', 'Clean my room'],
        'bags'      => ['requests', 'Help with my bags', 'Help with my bags'],
        'late_out'  => ['requests', 'Late check-out', 'Late check-out'],
        'ac'        => ['problems', 'AC not working', 'AC not working'],
        'hot_water' => ['problems', 'No hot water', 'No hot water'],
        'wifi'      => ['problems', 'Wi-Fi not working', 'Wi-Fi not working'],
        'tv'        => ['problems', 'TV not working', 'TV not working'],
        'light'     => ['problems', 'Light not working', 'Light not working'],
        'leak'      => ['problems', 'Water leak', 'Water leak'],
        'noise'     => ['problems', 'Too much noise', 'Too much noise'],
    ];

    /** Quick buttons the hotel writes itself, for each service. */
    public const QUICK_OWN_MOST = 8;

    public const QUICK_OWN_LENGTH = 40;

    /** The chosen quick buttons, only the ones that exist. Null, never chosen: all of them. @return list<string> */
    public static function quick(mixed $keys): array
    {
        $all = array_keys(self::QUICK);

        return is_array($keys) ? array_values(array_intersect($all, array_filter($keys, 'is_string'))) : $all;
    }

    /** The hotel's own quick buttons. Without commas: on the guest page a comma is between two requests. @return array{requests: list<string>, problems: list<string>} */
    public static function quickOwn(mixed $own): array
    {
        $clean = fn (mixed $texts) => collect(is_array($texts) ? $texts : [])->filter(fn ($t) => is_string($t))
            ->map(fn (string $t) => trim(mb_substr(Str::squish(str_replace(',', ' ', $t)), 0, self::QUICK_OWN_LENGTH)))
            ->filter(fn (string $t) => $t !== '')->unique(fn (string $t) => mb_strtolower($t))->take(self::QUICK_OWN_MOST)->values()->all();

        return ['requests' => $clean($own['requests'] ?? null), 'problems' => $clean($own['problems'] ?? null)];
    }

    /** The quick buttons of one service, the hotel's own ones last: button => text. @return array<string, string> */
    public static function quickOf(string $service, mixed $keys, mixed $own = null): array
    {
        $mine = array_filter(array_intersect_key(self::QUICK, array_flip(self::quick($keys))), fn (array $q) => $q[0] === $service);

        $own = self::quickOwn($own)[$service];

        return array_column($mine, 2, 1) + array_combine($own, $own);
    }

    /** The filters above the templates: key => name. A template is in every group of its 'in'. */
    public const GROUPS = ['photo' => 'Photo', 'app' => 'App style', 'luxury' => 'Luxury', 'nature' => 'Nature', 'simple' => 'Simple'];

    /**
     * key => name, for whom, and the look it starts with.
     * photo: comes with a photo (public/images/hotel-guest/{key}.webp), which the hotel can change in Photo. It is at the top,
     * or behind the whole page with page. over: the title is on the photo.
     * The photos are free for any use (CC0): grand rawpixel.com/image/6030393, villa rawpixel.com/image/6023165, forest wordpress.org/photos/photo/550681bceb,
     * ocean stocksnap.io/photo/96AFABF754, hills wordpress.org/photos/photo/1006a27f7f, safari stocksnap.io/photo/U9WC0VGYWB.
     * home: how the services are shown, rows or icons. Otherwise cards.
     * The small pictures for the app are screenshots of the real page: public/images/hotel-guest/thumbs/{key}.webp. Make them again when a template changes.
     */
    public const TEMPLATES = [
        'grand'    => ['name' => 'Grand', 'hint' => '5-star hotels', 'in' => ['photo', 'luxury'], 'photo' => true, 'over' => true, 'ready' => 'midnight', 'font' => 'cormorant', 'layout' => 'list',
            'text' => '#f4ecdc', 'accent' => '#d4af6a', 'panel' => '#171a21'],
        'villa'    => ['name' => 'Villa', 'hint' => 'Private villas', 'in' => ['photo', 'luxury'], 'photo' => true, 'ready' => 'sand', 'font' => 'lora', 'layout' => 'list',
            'text' => '#3d3327', 'accent' => '#8f5f35', 'panel' => '#fffdf9'],
        'forest'   => ['name' => 'Forest', 'hint' => 'Forest and jungle hotels', 'in' => ['photo', 'nature'], 'photo' => true, 'page' => true, 'ready' => 'forest', 'font' => 'nunito', 'layout' => 'grid',
            'text' => '#eef5ee', 'accent' => '#93d6a3', 'panel' => '#16261d'],
        'ocean'    => ['name' => 'Ocean', 'hint' => 'Beach resorts', 'in' => ['photo', 'nature'], 'photo' => true, 'over' => true, 'ready' => 'shell', 'font' => 'poppins', 'layout' => 'grid',
            'text' => '#0d3b4f', 'accent' => '#08789c', 'panel' => '#ffffff'],
        'hills'    => ['name' => 'Hills', 'hint' => 'Hill country, tea estates', 'in' => ['photo', 'nature'], 'photo' => true, 'ready' => 'linen', 'font' => 'playfair', 'layout' => 'list',
            'text' => '#2c3a2b', 'accent' => '#3f6b35', 'panel' => '#fffefa'],
        'safari'   => ['name' => 'Safari', 'hint' => 'Safari lodges and camps', 'in' => ['photo', 'nature'], 'photo' => true, 'over' => true, 'ready' => 'dusk', 'font' => 'oswald', 'layout' => 'list',
            'text' => '#f6eadb', 'accent' => '#e8a04c', 'panel' => '#33251a'],
        'mac'      => ['name' => 'Mac', 'hint' => 'Inspired by macOS', 'in' => ['app', 'simple'], 'home' => 'icons', 'ready' => 'aurora', 'font' => 'inter', 'layout' => 'list',
            'text' => '#1d1d1f', 'accent' => '#0068da', 'panel' => '#ffffff'],
        'ios'      => ['name' => 'iPhone', 'hint' => 'Inspired by iOS', 'in' => ['app', 'simple'], 'home' => 'icons', 'ready' => 'bloom', 'font' => 'inter', 'layout' => 'list',
            'text' => '#1c1c1e', 'accent' => '#0071e3', 'panel' => '#ffffff'],
        'zeebroo'  => ['name' => 'Zeebroo', 'hint' => 'Like this app', 'in' => ['app'], 'ready' => 'zebra', 'font' => 'inter', 'layout' => 'grid',
            'text' => '#0f172a', 'accent' => '#2563eb', 'panel' => '#ffffff'],
        'simple'   => ['name' => 'Simple', 'hint' => 'Small hotels, guest houses', 'in' => ['simple'], 'home' => 'rows', 'ready' => 'white', 'font' => 'nunito', 'layout' => 'list',
            'text' => '#1f2937', 'accent' => '#0d7a5f', 'panel' => '#f3f6f5'],
        'decent'   => ['name' => 'Decent', 'hint' => 'Family hotels', 'in' => ['simple'], 'ready' => 'pearl', 'font' => 'lora', 'layout' => 'list',
            'text' => '#22304a', 'accent' => '#2f4a7a', 'panel' => '#ffffff'],
        'business' => ['name' => 'Professional', 'hint' => 'Business hotels', 'in' => ['simple'], 'home' => 'rows', 'ready' => 'mist', 'font' => 'inter', 'layout' => 'list',
            'text' => '#16202e', 'accent' => '#12355b', 'panel' => '#ffffff'],
        'spa'      => ['name' => 'Spa', 'hint' => 'Spa and wellness hotels', 'in' => ['luxury', 'nature'], 'ready' => 'sage', 'font' => 'cormorant', 'layout' => 'list',
            'text' => '#45443b', 'accent' => '#5d6f52', 'panel' => '#fffdf9'],
        'classic'  => ['name' => 'Classic', 'hint' => 'Family hotels', 'in' => ['simple'], 'ready' => 'paper', 'font' => 'playfair', 'layout' => 'list',
            'text' => '#3b2f24', 'accent' => '#8c2f1b', 'panel' => '#fffdf7'],
        'modern'   => ['name' => 'Modern', 'hint' => 'City hotels', 'in' => ['simple'], 'ready' => 'mist', 'font' => 'poppins', 'layout' => 'grid',
            'text' => '#111827', 'accent' => '#2563eb', 'panel' => '#ffffff'],
        'beach'    => ['name' => 'Beach', 'hint' => 'Seaside hotels', 'in' => ['nature'], 'ready' => 'waves', 'font' => 'nunito', 'layout' => 'grid',
            'text' => '#0b3c49', 'accent' => '#0b7285', 'panel' => '#ffffff'],
        'luxury'   => ['name' => 'Luxury', 'hint' => '5-star and boutique', 'in' => ['luxury'], 'ready' => 'midnight', 'font' => 'cormorant', 'layout' => 'list',
            'text' => '#f1e9d8', 'accent' => '#c9a45c', 'panel' => '#141821'],
        'nature'   => ['name' => 'Nature', 'hint' => 'Eco lodges, hill country', 'in' => ['nature'], 'ready' => 'leaves', 'font' => 'lora', 'layout' => 'grid',
            'text' => '#23372a', 'accent' => '#2f6b3a', 'panel' => '#fbfdf8'],
        'heritage' => ['name' => 'Heritage', 'hint' => 'Villas and old houses', 'in' => ['luxury'], 'ready' => 'clay', 'font' => 'playfair', 'layout' => 'list',
            'text' => '#43261a', 'accent' => '#a4472a', 'panel' => '#fff8ef'],
        'night'    => ['name' => 'Night', 'hint' => 'Dark and simple', 'in' => ['simple', 'app'], 'ready' => 'charcoal', 'font' => 'inter', 'layout' => 'list',
            'text' => '#f3f4f6', 'accent' => '#5eb1ff', 'panel' => '#23272e'],
        'minimal'  => ['name' => 'Minimal', 'hint' => 'Only what matters', 'in' => ['simple'], 'home' => 'rows', 'ready' => 'white', 'font' => 'inter', 'layout' => 'list',
            'text' => '#111111', 'accent' => '#111111', 'panel' => '#ffffff'],
    ];

    /** Only for hotels. The others are shared with the Menu Designer. */
    private const HOTEL_BACKGROUNDS = [
        'clay' => ['name' => 'Clay', 'dark' => false, 'css' => 'radial-gradient(circle at 50% 100%, transparent 38%, rgba(164,71,42,.13) 38.5% 46%, transparent 46.5%) 0 0 / 64px 64px, linear-gradient(180deg, #f8e6d3, #edcfb2)'],
        'sand' => ['name' => 'Sand', 'dark' => false, 'css' => 'radial-gradient(130% 40% at 20% 100%, rgba(214,170,110,.35), transparent 70%), radial-gradient(130% 40% at 90% 88%, rgba(214,170,110,.22), transparent 70%), linear-gradient(180deg, #fdf8ee, #f3e3c5)'],
        'shell'  => ['name' => 'Sea air', 'dark' => false, 'css' => 'radial-gradient(120% 40% at 50% 100%, rgba(8,120,156,.16), transparent 70%), linear-gradient(180deg, #ffffff, #e2f3f9)'],
        'pearl'  => ['name' => 'Pearl', 'dark' => false, 'css' => 'linear-gradient(180deg, #f4f6f9, #e6eaf0)'],
        'sage'   => ['name' => 'Sage', 'dark' => false, 'css' => 'radial-gradient(90% 45% at 0% 0%, rgba(147,166,132,.35), transparent 70%), radial-gradient(90% 45% at 100% 100%, rgba(205,183,150,.35), transparent 70%), #f5f1e8'],
        'aurora' => ['name' => 'Aurora', 'dark' => false, 'css' => 'radial-gradient(70% 45% at 12% 8%, #ffd3b0, transparent 70%), radial-gradient(80% 50% at 95% 22%, #f3b4d6, transparent 70%), radial-gradient(90% 55% at 15% 95%, #9fc9ff, transparent 70%), radial-gradient(70% 50% at 95% 90%, #c3b5ff, transparent 70%), #e9e4fb'],
        'bloom'  => ['name' => 'Bloom', 'dark' => false, 'css' => 'radial-gradient(75% 40% at 85% 5%, #bfe3ff, transparent 70%), radial-gradient(85% 45% at 0% 35%, #d9ecff, transparent 70%), radial-gradient(90% 45% at 80% 95%, #cfd6ff, transparent 70%), #f2f4fa'],
        'zebra'  => ['name' => 'Zebra', 'dark' => false, 'css' => 'repeating-linear-gradient(115deg, rgba(37,99,235,.045) 0 16px, transparent 16px 44px), linear-gradient(180deg, #f6f9ff, #e8effc)'],
        'dusk'   => ['name' => 'Dusk', 'dark' => true, 'css' => 'radial-gradient(90% 45% at 50% 0%, rgba(232,160,76,.25), transparent 70%), linear-gradient(180deg, #2a1d13, #17100a)'],
    ];

    public const PHOTO_HEIGHTS = ['small' => .6, 'medium' => 1, 'large' => 1.35];

    /** Backgrounds that are a photo: key => [name, shade over it] */
    private const PHOTO_BACKGROUNDS = ['forest' => ['Forest', 'linear-gradient(180deg, rgba(8,20,14,.35), rgba(8,20,14,.72))']];

    /** @return array<string, array{name: string, dark: bool, css: string}> */
    public static function backgrounds(): array
    {
        $photos = [];
        foreach (self::PHOTO_BACKGROUNDS as $key => [$name, $shade]) {
            $photos[$key] = ['name' => $name, 'dark' => true, 'css' => "$shade, url(".self::file($key).') center / cover no-repeat'];
        }

        return MenuDesignCatalog::BACKGROUNDS + self::HOTEL_BACKGROUNDS + $photos;
    }

    private static function file(string $name): string
    {
        return asset("images/hotel-guest/$name.webp");
    }

    /** @return array<string, array<string, string>> */
    public static function fonts(): array
    {
        return MenuDesignCatalog::FONTS;
    }

    /** The choices for the desktop window. @return array<string, mixed> */
    public static function options(): array
    {
        $list = fn (array $all, \Closure $row) => array_map($row, array_keys($all), $all);

        return [
            'quick'       => $list(self::QUICK, fn (string $k, array $q) => ['key' => $k, 'for' => $q[0], 'name' => $q[1]]),
            'quick_own'   => ['most' => self::QUICK_OWN_MOST, 'length' => self::QUICK_OWN_LENGTH],
            'groups'      => $list(self::GROUPS, fn (string $k, string $name) => ['key' => $k, 'name' => $name]),
            'templates'   => $list(self::TEMPLATES, fn (string $k, array $t) => ['key' => $k, 'name' => $t['name'], 'hint' => $t['hint'], 'in' => $t['in'],
                'photo' => empty($t['photo']) ? null : self::file($k),
                'page' => empty($t['page']) ? null : self::PHOTO_BACKGROUNDS[$t['ready']][1], 'over' => ! empty($t['over']), 'thumb' => self::file("thumbs/$k"), 'design' => self::preset($k)]),
            'photos'      => $list(array_filter(self::TEMPLATES, fn (array $t) => ! empty($t['photo'])), fn (string $k, array $t) => ['key' => $k, 'name' => $t['name'], 'url' => self::file($k)]),
            'standard_thumb' => self::file('thumbs/standard'),
            'backgrounds' => $list(self::backgrounds(), fn (string $k, array $b) => ['key' => $k] + $b),
            'fonts'       => $list(self::fonts(), fn (string $k, array $f) => ['key' => $k] + $f), // the app draws the room card itself
        ];
    }

    /** A complete design, before the hotel changes anything. @return array<string, mixed> */
    public static function preset(string $template): array
    {
        $t = self::TEMPLATES[$template];

        return [
            'template'   => $template,
            'background' => ['type' => 'ready', 'ready' => $t['ready'], 'color' => $t['panel'], 'image_url' => '', 'shade' => 55],
            'colors'     => ['text' => $t['text'], 'accent' => $t['accent'], 'panel' => $t['panel']],
            'font'       => $t['font'],
            'text_scale' => 100,
            'layout'     => $t['layout'],
            'header'     => ['show_logo' => true, 'show_name' => true, 'name' => '', 'welcome' => '', 'cover_url' => ''],
            // use: template, own (header.cover_url), none, or the key of a ready photo. x and y: the part that always shows, in %.
            // shade: 50 is the normal one where text is on the photo
            'photo'      => ['use' => 'template', 'x' => 50, 'y' => 50, 'zoom' => 100, 'height' => 'medium', 'shade' => empty($t['over']) && empty($t['page']) ? 0 : 50],
        ];
    }

    /** The printed room card. It is no part of the design, so it also works with the standard look. @return array{style: string, color: string, shape: string} */
    public static function card(mixed $in): array
    {
        $in = is_array($in) ? $in : [];

        return [
            'style' => ($in['style'] ?? null) === 'plain' ? 'plain' : 'design', // plain: white paper, saves ink
            'color' => is_string($in['color'] ?? null) && preg_match('/^#[0-9a-f]{6}$/iD', $in['color']) ? strtolower($in['color']) : '#111111',
            'shape' => in_array($in['shape'] ?? null, MenuDesignCatalog::QR_SHAPES, true) ? $in['shape'] : 'square',
        ];
    }

    /** Only known keys and safe values, because they go into the CSS of the page. Anything missing comes from the template. */
    public static function clean(array $in): array
    {
        $pick = fn (mixed $v, array $allowed, string $default) => is_string($v) && in_array($v, $allowed, true) ? $v : $default;
        $color = fn (mixed $v, string $default) => is_string($v) && preg_match('/^#[0-9a-f]{6}$/iD', $v) ? strtolower($v) : $default;
        $int = fn (mixed $v, int $min, int $max, int $default) => is_numeric($v) ? min($max, max($min, (int) round((float) $v))) : $default;
        $text = fn (mixed $v, int $max) => is_string($v) ? mb_substr(trim($v), 0, $max) : '';
        $image = fn (mixed $v) => is_string($v) && strlen($v) <= 2000 && preg_match('#^(https?://|/(?!/))\S+$#iD', $v) ? $v : '';
        $part = fn (string $key) => is_array($in[$key] ?? null) ? $in[$key] : [];

        $d = self::preset($pick($in['template'] ?? null, array_keys(self::TEMPLATES), 'modern'));
        [$bg, $colors, $head] = [$part('background'), $part('colors'), $part('header')];
        $d['background'] = [
            'type'      => $pick($bg['type'] ?? null, ['ready', 'color', 'image'], 'ready'),
            'ready'     => $pick($bg['ready'] ?? null, array_keys(self::backgrounds()), $d['background']['ready']),
            'color'     => $color($bg['color'] ?? null, $d['background']['color']),
            'image_url' => $image($bg['image_url'] ?? null),
            'shade'     => $int($bg['shade'] ?? null, 0, 90, 55),
        ];
        foreach ($d['colors'] as $key => $default) {
            $d['colors'][$key] = $color($colors[$key] ?? null, $default);
        }
        $d['font'] = $pick($in['font'] ?? null, array_keys(self::fonts()), $d['font']);
        $d['text_scale'] = $int($in['text_scale'] ?? null, 80, 140, 100);
        $d['layout'] = $pick($in['layout'] ?? null, ['list', 'grid'], $d['layout']);
        $d['header'] = [
            'show_logo' => filter_var($head['show_logo'] ?? true, FILTER_VALIDATE_BOOLEAN),
            'show_name' => filter_var($head['show_name'] ?? true, FILTER_VALIDATE_BOOLEAN),
            'name'      => $text($head['name'] ?? null, 80),
            'welcome'   => $text($head['welcome'] ?? null, 300),
            'cover_url' => $image($head['cover_url'] ?? null),
        ];
        $photo = $part('photo');
        $own = $d['header']['cover_url'] !== '';
        $use = $pick($photo['use'] ?? null, ['template', 'own', 'none', ...array_keys(array_filter(self::TEMPLATES, fn (array $t) => ! empty($t['photo'])))], $own ? 'own' : 'template');
        $d['photo'] = [
            'use'    => $use === 'own' && ! $own ? 'template' : $use,
            'x'      => $int($photo['x'] ?? null, 0, 100, 50),
            'y'      => $int($photo['y'] ?? null, 0, 100, 50),
            'zoom'   => $int($photo['zoom'] ?? null, 100, 250, 100),
            'height' => $pick($photo['height'] ?? null, array_keys(self::PHOTO_HEIGHTS), 'medium'),
            'shade'  => $int($photo['shade'] ?? null, 0, 100, $d['photo']['shade']),
        ];

        return $d;
    }

    /** What the page needs to draw a design. Null: the standard look. @return array<string, mixed>|null */
    public static function look(?array $design): ?array
    {
        if (! $design) {
            return null;
        }
        $rgb = fn (string $hex) => sscanf($hex, '#%02x%02x%02x');
        $mix = fn (string $a, string $b, float $part) => vsprintf('#%02x%02x%02x', array_map(fn (int $x, int $y) => (int) round($x * $part + $y * (1 - $part)), $rgb($a), $rgb($b)));
        $light = function (string $hex) use ($rgb): float { // WCAG brightness, 0 to 1
            [$r, $g, $b] = array_map(fn (int $v) => $v / 255 <= .03928 ? $v / 255 / 12.92 : (($v / 255 + .055) / 1.055) ** 2.4, $rgb($hex));

            return .2126 * $r + .7152 * $g + .0722 * $b;
        };
        ['text' => $ink, 'accent' => $accent, 'panel' => $panel] = $design['colors'];
        $bg = $design['background'];
        $dark = $light($panel) < .18;
        $t = self::TEMPLATES[$design['template']];
        $full = fn (string $url) => $url === '' ? null : (str_starts_with($url, '/') ? url($url) : $url);
        $p = $design['photo'];
        $photo = match ($p['use']) { // the same rules are in photoOf() in hotel-guest-page.js
            'none'     => null,
            'own'      => $full($design['header']['cover_url']),
            'template' => empty($t['photo']) ? null : self::file($design['template']),
            default    => self::file($p['use']),
        };
        // Behind the whole page, until the hotel chooses another background
        $page = ! empty($t['page']);
        $behind = $page && $bg['type'] === 'ready' && $bg['ready'] === $t['ready'];

        return [
            'key'    => $design['template'],
            'grid'   => $design['layout'] === 'grid',
            'font'   => self::fonts()[$design['font']],
            'bg'     => $behind ? $panel : ($bg['type'] === 'ready' ? self::backgrounds()[$bg['ready']]['css'] : $bg['color']),
            'photo'  => $bg['type'] === 'image' ? $full($bg['image_url']) : null,
            'shade'  => ['color' => $bg['color'], 'part' => $bg['shade'] / 100],
            'cover'  => $page ? null : $photo,
            'behind' => $behind ? $photo : null,
            'tint'   => $page ? self::PHOTO_BACKGROUNDS[$t['ready']][1] : null,
            'over'   => ! empty($t['over']),
            'home'   => $t['home'] ?? null,
            'dark'   => $dark,
            'vars'   => [
                'card' => $panel, 'text' => $ink, 'accent' => $accent,
                'on'     => $light($accent) > .3 ? '#111111' : '#ffffff',
                'muted'  => $mix($ink, $panel, .72),
                'line'   => $mix($ink, $panel, .15),
                'soft'   => $mix($ink, $panel, .07),
                'bg'     => $panel,
                'ok'     => $dark ? '#4cd06f' : '#1f7a38',
                'warn'   => $dark ? '#ffb340' : '#a15c00',
                'bad'    => $dark ? '#ff8178' : '#c4271c',
                's'      => $design['text_scale'] / 100,
                'px'     => $p['x'].'%',
                'py'     => $p['y'].'%',
                'pz'     => $p['zoom'] / 100,
                'pd'     => $p['shade'] / 100,
                'ph'     => self::PHOTO_HEIGHTS[$p['height']],
            ],
        ];
    }
}
