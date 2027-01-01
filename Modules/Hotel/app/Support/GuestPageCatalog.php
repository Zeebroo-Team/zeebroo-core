<?php

namespace Modules\Hotel\Support;

use Modules\Restaurant\Support\MenuDesignCatalog;

/**
 * What the Guest Page Designer offers, and the one place that decides which design is safe to put on a page.
 * The desktop app gets these lists from the server. The shape of each template is in guest-page.blade.php (.t-key).
 */
class GuestPageCatalog
{
    /** key => name, for whom, and the look it starts with */
    public const TEMPLATES = [
        'classic'  => ['name' => 'Classic', 'hint' => 'Family hotels', 'ready' => 'paper', 'font' => 'playfair', 'layout' => 'list',
            'text' => '#3b2f24', 'accent' => '#8c2f1b', 'panel' => '#fffdf7'],
        'modern'   => ['name' => 'Modern', 'hint' => 'City hotels', 'ready' => 'mist', 'font' => 'poppins', 'layout' => 'grid',
            'text' => '#111827', 'accent' => '#2563eb', 'panel' => '#ffffff'],
        'beach'    => ['name' => 'Beach', 'hint' => 'Seaside hotels', 'ready' => 'waves', 'font' => 'nunito', 'layout' => 'grid',
            'text' => '#0b3c49', 'accent' => '#0b7285', 'panel' => '#ffffff'],
        'luxury'   => ['name' => 'Luxury', 'hint' => '5-star and boutique', 'ready' => 'midnight', 'font' => 'cormorant', 'layout' => 'list',
            'text' => '#f1e9d8', 'accent' => '#c9a45c', 'panel' => '#141821'],
        'nature'   => ['name' => 'Nature', 'hint' => 'Eco lodges, hill country', 'ready' => 'leaves', 'font' => 'lora', 'layout' => 'grid',
            'text' => '#23372a', 'accent' => '#2f6b3a', 'panel' => '#fbfdf8'],
        'heritage' => ['name' => 'Heritage', 'hint' => 'Villas and old houses', 'ready' => 'clay', 'font' => 'playfair', 'layout' => 'list',
            'text' => '#43261a', 'accent' => '#a4472a', 'panel' => '#fff8ef'],
        'night'    => ['name' => 'Night', 'hint' => 'Dark and simple', 'ready' => 'charcoal', 'font' => 'inter', 'layout' => 'list',
            'text' => '#f3f4f6', 'accent' => '#5eb1ff', 'panel' => '#23272e'],
        'minimal'  => ['name' => 'Minimal', 'hint' => 'Only what matters', 'ready' => 'white', 'font' => 'inter', 'layout' => 'list',
            'text' => '#111111', 'accent' => '#111111', 'panel' => '#ffffff'],
    ];

    /** Only for hotels. The others are shared with the Menu Designer. */
    private const HOTEL_BACKGROUNDS = [
        'clay' => ['name' => 'Clay', 'dark' => false, 'css' => 'radial-gradient(circle at 50% 100%, transparent 38%, rgba(164,71,42,.13) 38.5% 46%, transparent 46.5%) 0 0 / 64px 64px, linear-gradient(180deg, #f8e6d3, #edcfb2)'],
        'sand' => ['name' => 'Sand', 'dark' => false, 'css' => 'radial-gradient(130% 40% at 20% 100%, rgba(214,170,110,.35), transparent 70%), radial-gradient(130% 40% at 90% 88%, rgba(214,170,110,.22), transparent 70%), linear-gradient(180deg, #fdf8ee, #f3e3c5)'],
    ];

    /** @return array<string, array{name: string, dark: bool, css: string}> */
    public static function backgrounds(): array
    {
        return MenuDesignCatalog::BACKGROUNDS + self::HOTEL_BACKGROUNDS;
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
            'templates'   => $list(self::TEMPLATES, fn (string $k, array $t) => ['key' => $k, 'name' => $t['name'], 'hint' => $t['hint'], 'design' => self::preset($k)]),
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
        $full = fn (string $url) => $url === '' ? null : (str_starts_with($url, '/') ? url($url) : $url);

        return [
            'key'    => $design['template'],
            'grid'   => $design['layout'] === 'grid',
            'font'   => self::fonts()[$design['font']],
            'bg'     => $bg['type'] === 'ready' ? self::backgrounds()[$bg['ready']]['css'] : $bg['color'],
            'photo'  => $bg['type'] === 'image' ? $full($bg['image_url']) : null,
            'shade'  => ['color' => $bg['color'], 'part' => $bg['shade'] / 100],
            'cover'  => $full($design['header']['cover_url']),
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
            ],
        ];
    }
}
