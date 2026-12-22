<?php

namespace Modules\Restaurant\Support;

/** What the Menu Designer offers. The desktop app gets these lists from the server, so they are kept only here. */
class MenuDesignCatalog
{
    /** key => name, for whom, and the look it starts with. The rest of the look is in public-menu.blade.php (.t-key). */
    public const TEMPLATES = [
        'classic' => ['name' => 'Classic', 'hint' => 'Family restaurants', 'ready' => 'paper', 'font' => 'playfair', 'layout' => 'list',
            'text' => '#3b2f24', 'accent' => '#8c2f1b', 'panel' => '#fffdf7'],
        'modern' => ['name' => 'Modern', 'hint' => 'Clean cards with photos', 'ready' => 'mist', 'font' => 'poppins', 'layout' => 'grid',
            'text' => '#111827', 'accent' => '#2563eb', 'panel' => '#ffffff'],
        'dark' => ['name' => 'Dark', 'hint' => 'Bars and grills', 'ready' => 'charcoal', 'font' => 'inter', 'layout' => 'list',
            'text' => '#f3f4f6', 'accent' => '#f59e0b', 'panel' => '#23272e'],
        'cafe' => ['name' => 'Café', 'hint' => 'Coffee and bakery', 'ready' => 'latte', 'font' => 'lora', 'layout' => 'list',
            'text' => '#3a2618', 'accent' => '#a0522d', 'panel' => '#fffaf2'],
        'fine' => ['name' => 'Fine Dining', 'hint' => 'Elegant evenings', 'ready' => 'midnight', 'font' => 'cormorant', 'layout' => 'list',
            'text' => '#f1e9d8', 'accent' => '#c9a45c', 'panel' => '#141821'],
        'street' => ['name' => 'Street Food', 'hint' => 'Loud and fast', 'ready' => 'sunburst', 'font' => 'oswald', 'layout' => 'grid',
            'text' => '#1d1d1d', 'accent' => '#c81e1e', 'panel' => '#fffbea'],
        'seafood' => ['name' => 'Seafood', 'hint' => 'Beach and seaside', 'ready' => 'waves', 'font' => 'nunito', 'layout' => 'grid',
            'text' => '#0b3c49', 'accent' => '#0b7285', 'panel' => '#ffffff'],
        'minimal' => ['name' => 'Minimal', 'hint' => 'Only what matters', 'ready' => 'white', 'font' => 'inter', 'layout' => 'list',
            'text' => '#111111', 'accent' => '#111111', 'panel' => '#ffffff'],
    ];

    /** key => name, dark or light, and the CSS background. Drawn with CSS, so there is no picture to load. */
    public const BACKGROUNDS = [
        'white'      => ['name' => 'White', 'dark' => false, 'css' => '#ffffff'],
        'paper'      => ['name' => 'Paper', 'dark' => false, 'css' => 'radial-gradient(120% 90% at 50% 0%, rgba(255,255,255,.75), rgba(255,255,255,0) 60%), repeating-linear-gradient(0deg, rgba(120,90,50,.035) 0 1px, transparent 1px 4px), #f4ead6'],
        'linen'      => ['name' => 'Linen', 'dark' => false, 'css' => 'repeating-linear-gradient(0deg, rgba(110,100,80,.09) 0 1px, transparent 1px 4px), repeating-linear-gradient(90deg, rgba(110,100,80,.09) 0 1px, transparent 1px 4px), #eee8dc'],
        'latte'      => ['name' => 'Latte', 'dark' => false, 'css' => 'radial-gradient(circle at 88% 8%, rgba(160,82,45,.20) 0 9%, transparent 9.3%), radial-gradient(circle at 8% 88%, rgba(160,82,45,.14) 0 13%, transparent 13.3%), linear-gradient(160deg, #f6e9d7, #e6cfb1)'],
        'marble'     => ['name' => 'Marble', 'dark' => false, 'css' => 'linear-gradient(115deg, transparent 32%, rgba(130,140,155,.22) 33%, transparent 35%), linear-gradient(68deg, transparent 58%, rgba(130,140,155,.17) 59%, transparent 62%), linear-gradient(140deg, transparent 74%, rgba(130,140,155,.14) 75%, transparent 77%), linear-gradient(135deg, #fbfbfc, #e9ebef)'],
        'mist'       => ['name' => 'Mist', 'dark' => false, 'css' => 'linear-gradient(165deg, #f8fafc, #dfe8f5)'],
        'waves'      => ['name' => 'Waves', 'dark' => false, 'css' => 'radial-gradient(circle at 50% 130%, transparent 52%, rgba(11,114,133,.16) 52.4% 60%, transparent 60.4%) 0 0 / 90px 46px, linear-gradient(180deg, #eefafc, #b9e3ec)'],
        'leaves'     => ['name' => 'Garden', 'dark' => false, 'css' => 'radial-gradient(60px 26px at 22% 30%, rgba(63,122,58,.16) 98%, transparent) 0 0 / 150px 130px, radial-gradient(26px 60px at 70% 74%, rgba(63,122,58,.12) 98%, transparent) 0 0 / 150px 130px, linear-gradient(180deg, #f3f8ee, #dcead2)'],
        'sunburst'   => ['name' => 'Sunburst', 'dark' => false, 'css' => 'repeating-conic-gradient(from 0deg at 50% 0%, #ffcf3f 0 9deg, #ffdc6b 9deg 18deg)'],
        'terracotta' => ['name' => 'Terracotta', 'dark' => true, 'css' => 'radial-gradient(90% 60% at 50% 0%, rgba(255,190,140,.28), transparent 70%), linear-gradient(160deg, #8a3b22, #54200f)'],
        'wood'       => ['name' => 'Dark wood', 'dark' => true, 'css' => 'repeating-linear-gradient(90deg, rgba(0,0,0,.35) 0 2px, transparent 2px 118px), repeating-linear-gradient(90deg, rgba(255,220,170,.035) 0 3px, transparent 3px 11px), linear-gradient(180deg, #4a2f1d, #2e1b10)'],
        'chalkboard' => ['name' => 'Chalkboard', 'dark' => true, 'css' => 'radial-gradient(50% 30% at 25% 20%, rgba(255,255,255,.07), transparent 70%), radial-gradient(45% 35% at 80% 75%, rgba(255,255,255,.06), transparent 70%), #24302b'],
        'charcoal'   => ['name' => 'Charcoal', 'dark' => true, 'css' => 'repeating-linear-gradient(45deg, rgba(255,255,255,.018) 0 2px, transparent 2px 6px), linear-gradient(180deg, #1b1e23, #101215)'],
        'midnight'   => ['name' => 'Midnight', 'dark' => true, 'css' => 'radial-gradient(80% 50% at 50% 0%, rgba(201,164,92,.16), transparent 70%), linear-gradient(180deg, #10141d, #090b10)'],
    ];

    /** key => name, Google Fonts query, CSS families for headings and text */
    public const FONTS = [
        'inter'     => ['name' => 'Inter', 'q' => 'family=Inter:wght@400;500;600;700;800', 'head' => 'Inter', 'body' => 'Inter', 'kind' => 'sans-serif'],
        'poppins'   => ['name' => 'Poppins', 'q' => 'family=Poppins:wght@400;500;600;700', 'head' => 'Poppins', 'body' => 'Poppins', 'kind' => 'sans-serif'],
        'nunito'    => ['name' => 'Nunito', 'q' => 'family=Nunito:wght@400;600;700;800', 'head' => 'Nunito', 'body' => 'Nunito', 'kind' => 'sans-serif'],
        'oswald'    => ['name' => 'Oswald', 'q' => 'family=Oswald:wght@500;600;700&family=Nunito+Sans:wght@400;600;700', 'head' => 'Oswald', 'body' => 'Nunito Sans', 'kind' => 'sans-serif'],
        'playfair'  => ['name' => 'Playfair', 'q' => 'family=Playfair+Display:wght@500;600;700&family=Source+Sans+3:wght@400;600', 'head' => 'Playfair Display', 'body' => 'Source Sans 3', 'kind' => 'serif'],
        'lora'      => ['name' => 'Lora', 'q' => 'family=Lora:wght@500;600;700&family=Work+Sans:wght@400;500;600', 'head' => 'Lora', 'body' => 'Work Sans', 'kind' => 'serif'],
        'cormorant' => ['name' => 'Cormorant', 'q' => 'family=Cormorant+Garamond:wght@500;600;700&family=Mulish:wght@400;600', 'head' => 'Cormorant Garamond', 'body' => 'Mulish', 'kind' => 'serif'],
        'pacifico'  => ['name' => 'Pacifico', 'q' => 'family=Pacifico&family=Nunito:wght@400;600;700', 'head' => 'Pacifico', 'body' => 'Nunito', 'kind' => 'cursive'],
    ];

    public const TAGS = [
        'vegetarian' => 'Vegetarian', 'vegan' => 'Vegan', 'halal' => 'Halal', 'gluten_free' => 'Gluten free',
        'spicy' => 'Spicy', 'nut_free' => 'Nut free', 'dairy_free' => 'Dairy free',
    ];

    public const QR_SHAPES = ['square', 'rounded', 'dots'];

    /** A complete design for a template, before the restaurant changes anything. */
    public static function preset(string $template): array
    {
        $t = self::TEMPLATES[$template];

        return [
            'template'   => $template,
            'background' => [
                'type'      => 'ready',
                'ready'     => $t['ready'],
                'color'     => $t['panel'],
                'image_url' => '',
                'shade'     => 55,
            ],
            'colors'     => ['text' => $t['text'], 'accent' => $t['accent'], 'panel' => $t['panel']],
            'font'       => $t['font'],
            'text_scale' => 100,
            'header'     => ['show_logo' => true, 'show_name' => true, 'name' => '', 'welcome' => '', 'cover_url' => ''],
            'items'      => [
                'layout'       => $t['layout'],
                'photos'       => true,
                'prices'       => true,
                'descriptions' => true,
                'tags'         => true,
                'sold_out'     => true,
            ],
            'qr'         => ['color' => '#111111', 'shape' => 'square', 'logo' => false, 'text' => 'Scan for our menu', 'show_url' => true],
        ];
    }
}
