<?php

namespace Modules\Business\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A business's public single-page profile (/{slug}): branding, chosen
 * products, discounts, sale campaigns, season banners, contact and location.
 */
class BusinessPublicPage extends Model
{
    /**
     * Page designs - rendered by public-page.blade.php via a `tpl-{key}` body class.
     * A design is a style (fonts, colours, shapes) plus the page parts it starts with;
     * the owner can then swap any part (see PARTS) without changing the style.
     */
    public const TEMPLATES = [
        'studio'    => ['name' => 'Studio',      'for' => ['general', 'electronics', 'luxury'], 'parts' => ['header' => 'classic',  'hero' => 'centered', 'card' => 'classic', 'footer' => 'centered'], 'description' => 'Big centred headlines, airy grey sections and large product tiles - a premium showroom look.'],
        'minimal'   => ['name' => 'Minimal',     'for' => ['general', 'fashion'],               'parts' => ['header' => 'minimal',  'hero' => 'split',    'card' => 'minimal', 'footer' => 'simple'],   'description' => 'Pure white, hairline borders and quiet type - lets your products do the talking.'],
        'modern'    => ['name' => 'Modern',      'for' => ['general'],                          'parts' => ['header' => 'classic',  'hero' => 'cover',    'card' => 'classic', 'footer' => 'columns'],  'description' => 'Full-width photo header, rounded cards and soft shadows - a safe pick for any shop.'],
        'tech'      => ['name' => 'Tech',        'for' => ['electronics'],                      'parts' => ['header' => 'floating', 'hero' => 'split',    'card' => 'classic', 'footer' => 'columns'],  'description' => 'Dark page, glowing grid and sharp mono details - for gadgets, computers and IT.'],
        'electro'   => ['name' => 'Electronics', 'for' => ['electronics'],                      'parts' => ['header' => 'store',    'hero' => 'boxed',    'card' => 'compact', 'footer' => 'columns'],  'description' => 'Store-style top bar, wide banner photo and clear spec cards - for electronics and appliance shops.'],
        'mobile'    => ['name' => 'Mobile shop', 'for' => ['electronics'],                      'parts' => ['header' => 'floating', 'hero' => 'split',    'card' => 'classic', 'footer' => 'cta'],      'description' => 'Glowing gradient header with your photo in a phone frame - for phone and accessory shops.'],
        'pharmacy'  => ['name' => 'Pharmacy',    'for' => ['health'],                           'parts' => ['header' => 'store',    'hero' => 'split',    'card' => 'classic', 'footer' => 'columns'],  'description' => 'Clean, calm and trustworthy with a medical cross touch - for pharmacies, clinics and opticians.'],
        'hardware'  => ['name' => 'Hardware',    'for' => ['hardware'],                         'parts' => ['header' => 'store',    'hero' => 'cover',    'card' => 'compact', 'footer' => 'columns'],  'description' => 'Industrial look with a hazard stripe and strong condensed type - for hardware and building supplies.'],
        'auto'      => ['name' => 'Auto parts',  'for' => ['hardware'],                         'parts' => ['header' => 'classic',  'hero' => 'cover',    'card' => 'overlay', 'footer' => 'cta'],      'description' => 'Dark steel, slanted panels and technical type - for auto parts, garages and bike shops.'],
        'market'    => ['name' => 'Market',      'for' => ['grocery', 'hardware'],              'parts' => ['header' => 'store',    'hero' => 'banner',   'card' => 'compact', 'footer' => 'columns'],  'description' => 'Bright colour header, big clear prices and tidy product cards - for supermarkets and general stores.'],
        'fresh'     => ['name' => 'Fresh',       'for' => ['food', 'grocery'],                  'parts' => ['header' => 'floating', 'hero' => 'boxed',    'card' => 'classic', 'footer' => 'cta'],      'description' => 'Soft, rounded and colourful - for cafes, bakeries, groceries and kids.'],
        'bistro'    => ['name' => 'Restaurant',  'for' => ['food'],                             'parts' => ['header' => 'centered', 'hero' => 'cover',    'card' => 'list',    'footer' => 'cta'],      'description' => 'Warm paper tones, italic serif and a menu-style product list - for restaurants, cafes and bakeries.'],
        'organic'   => ['name' => 'Organic',     'for' => ['food', 'health'],                   'parts' => ['header' => 'centered', 'hero' => 'split',    'card' => 'minimal', 'footer' => 'centered'], 'description' => 'Earthy tones, soft serif and an arched photo - for plants, spas, organic food and wellness.'],
        'luxe'      => ['name' => 'Luxe',        'for' => ['luxury', 'fashion'],                'parts' => ['header' => 'centered', 'hero' => 'cover',    'card' => 'minimal', 'footer' => 'centered'], 'description' => 'Dark page, thin framed header and refined serif - for jewellery, watches and perfume.'],
        'elegant'   => ['name' => 'Elegant',     'for' => ['fashion', 'luxury'],                'parts' => ['header' => 'centered', 'hero' => 'centered', 'card' => 'minimal', 'footer' => 'centered'], 'description' => 'Warm ivory page, refined serif titles and fine lines - for salons, jewellery and gifts.'],
        'boutique'  => ['name' => 'Boutique',    'for' => ['fashion'],                          'parts' => ['header' => 'minimal',  'hero' => 'split',    'card' => 'minimal', 'footer' => 'columns'],  'description' => 'Half text, half photo header with fashion-style type - for clothing and beauty.'],
        'bold'      => ['name' => 'Bold',        'for' => ['fashion'],                          'parts' => ['header' => 'classic',  'hero' => 'cover',    'card' => 'overlay', 'footer' => 'simple'],   'description' => 'Black page, huge uppercase type and sharp edges - for fashion and streetwear.'],
        'editorial' => ['name' => 'Editorial',   'for' => ['general', 'fashion'],               'parts' => ['header' => 'centered', 'hero' => 'centered', 'card' => 'minimal', 'footer' => 'simple'],   'description' => 'Magazine masthead, huge serif title and black rules - for books, studios and brands with a story.'],
        'catalog'   => ['name' => 'Catalogue',   'for' => ['general', 'grocery', 'hardware'],   'parts' => ['header' => 'store',    'hero' => 'banner',   'card' => 'compact', 'footer' => 'simple'],   'description' => 'Compact header and more products per row - for shops with many items.'],
    ];

    /**
     * Page parts the owner can swap one by one. Every variant works with every
     * template style and is built mobile first (most visitors open the page on a phone).
     */
    public const PARTS = [
        'header' => [
            'name' => 'Header', 'icon' => 'fa-window-maximize', 'description' => 'Top bar with your logo and menu',
            'variants' => [
                'classic'  => ['name' => 'Classic',  'description' => 'Logo on the left, menu and call button on the right.'],
                'centered' => ['name' => 'Centred',  'description' => 'Logo in the middle with the menu underneath.'],
                'store'    => ['name' => 'Store',    'description' => 'Contact strip on top, then logo, menu and buttons - like an online shop.'],
                'minimal'  => ['name' => 'Minimal',  'description' => 'Just your logo and a menu button. Very clean on phones.'],
                'floating' => ['name' => 'Floating', 'description' => 'Rounded bar that floats above the page with a soft shadow.'],
            ],
        ],
        'hero' => [
            'name' => 'Hero', 'icon' => 'fa-panorama', 'description' => 'The big welcome area under the header',
            'variants' => [
                'split'    => ['name' => 'Split',    'description' => 'Headline on one side, your photo or products on the other.'],
                'centered' => ['name' => 'Centred',  'description' => 'Big centred headline with a wide photo underneath.'],
                'cover'    => ['name' => 'Cover',    'description' => 'Your photo fills the top of the page with the text on it.'],
                'boxed'    => ['name' => 'Boxed',    'description' => 'Photo in a rounded box with the headline over it.'],
                'banner'   => ['name' => 'Banner',   'description' => 'Slim colour strip with your name and buttons - products come first.'],
            ],
        ],
        'card' => [
            'name' => 'Product cards', 'icon' => 'fa-id-card', 'description' => 'How each product is shown',
            'variants' => [
                'classic' => ['name' => 'Classic', 'description' => 'Card with photo, name, price and an order button.'],
                'minimal' => ['name' => 'Minimal', 'description' => 'Photo with the name and price underneath - no box.'],
                'overlay' => ['name' => 'Overlay', 'description' => 'Name and price on top of a large photo. Bold and visual.'],
                'compact' => ['name' => 'Compact', 'description' => 'Smaller cards with more products per row - for big ranges.'],
                'list'    => ['name' => 'List',    'description' => 'Photo on the left, details on the right - like a menu.'],
            ],
        ],
        'footer' => [
            'name' => 'Footer', 'icon' => 'fa-window-minimize', 'description' => 'The bottom of your page',
            'variants' => [
                'columns'  => ['name' => 'Columns',      'description' => 'Your brand, menu, contact details and hours in columns.'],
                'cta'      => ['name' => 'Call to action', 'description' => 'Big "Visit us" band with call, WhatsApp and directions buttons.'],
                'centered' => ['name' => 'Centred',      'description' => 'Logo, menu and social icons in the middle.'],
                'simple'   => ['name' => 'Simple',       'description' => 'One slim line with your name and social icons.'],
            ],
        ],
    ];

    /** Options for the parts. Stored next to the part choices in `layout`. */
    public const PART_OPTIONS = [
        'header_sticky'  => ['part' => 'header', 'type' => 'bool',   'default' => true,     'name' => 'Stay on top while scrolling'],
        'header_cta'     => ['part' => 'header', 'type' => 'bool',   'default' => true,     'name' => 'Show the call / WhatsApp button'],
        'hero_height'    => ['part' => 'hero',   'type' => 'choice', 'default' => 'medium', 'name' => 'Height', 'choices' => ['small' => 'Small', 'medium' => 'Medium', 'large' => 'Large']],
        'hero_buttons'   => ['part' => 'hero',   'type' => 'bool',   'default' => true,     'name' => 'Show the shop and contact buttons'],
        'card_shape'     => ['part' => 'card',   'type' => 'choice', 'default' => 'square', 'name' => 'Photo shape', 'choices' => ['square' => 'Square', 'portrait' => 'Tall', 'landscape' => 'Wide']],
        'card_cols'      => ['part' => 'card',   'type' => 'choice', 'default' => '2',      'name' => 'Products per row on phones', 'choices' => ['1' => 'One', '2' => 'Two']],
        'card_button'    => ['part' => 'card',   'type' => 'bool',   'default' => true,     'name' => 'Order button on each product (WhatsApp or call)'],
        'footer_contact' => ['part' => 'footer', 'type' => 'bool',   'default' => true,     'name' => 'Show contact details and hours'],
        'footer_social'  => ['part' => 'footer', 'type' => 'bool',   'default' => true,     'name' => 'Show social media icons'],
        'mobile_bar'     => ['part' => 'footer', 'type' => 'bool',   'default' => true,     'name' => 'Call / WhatsApp / Directions bar at the bottom on phones'],
    ];

    /** Business types the template picker can filter by (keys used in TEMPLATES 'for'). */
    public const INDUSTRIES = [
        'general'     => 'Any shop',
        'electronics' => 'Electronics & mobile',
        'fashion'     => 'Fashion & beauty',
        'food'        => 'Food & cafe',
        'grocery'     => 'Grocery & supermarket',
        'health'      => 'Pharmacy & health',
        'hardware'    => 'Hardware & auto',
        'luxury'      => 'Jewellery & luxury',
    ];

    /** Retired designs and the current design that replaces each one. */
    public const LEGACY_TEMPLATES = [
        'classic' => 'minimal',
        'split'   => 'modern',
        'glass'   => 'studio',
        'playful' => 'fresh',
    ];

    /** Blocks the owner can show, hide and reorder. The header (logo, name, photo) is always first. */
    public const SECTIONS = [
        'banners'   => ['name' => 'Offer banners',       'icon' => 'fa-rectangle-ad',   'description' => 'Season and sale banners'],
        'campaigns' => ['name' => 'Sale campaigns',      'icon' => 'fa-bullhorn',       'description' => 'Running sale campaigns'],
        'discounts' => ['name' => 'Discounted products', 'icon' => 'fa-tags',           'description' => 'Products on discount now'],
        'products'  => ['name' => 'Our products',        'icon' => 'fa-box-open',       'description' => 'Products you pick'],
        'about'     => ['name' => 'About us',            'icon' => 'fa-circle-info',    'description' => 'Your story'],
        'hours'     => ['name' => 'Opening hours',       'icon' => 'fa-clock',          'description' => 'When you are open'],
        'contact'   => ['name' => 'Contact us',          'icon' => 'fa-address-card',   'description' => 'Phone, email, WhatsApp, social'],
        'map'       => ['name' => 'Location map',        'icon' => 'fa-map-location-dot', 'description' => 'Google Maps location'],
    ];

    public const MAX_BANNERS  = 10;
    public const MAX_PRODUCTS = 60;

    /** Fields edited with the rich text editor and stored as sanitised HTML. */
    public const RICH_TEXT_FIELDS = ['about', 'opening_hours'];

    /** Limits on the visible text of the rich fields (the HTML may be longer). */
    public const ABOUT_MAX_CHARS = 5000;
    public const HOURS_MAX_CHARS = 1000;

    protected $table = 'business_public_pages';

    protected $fillable = [
        'business_id',
        'slug',
        'title',
        'tagline',
        'about',
        'logo_url',
        'background_url',
        'template',
        'primary_color',
        'accent_color',
        'background_color',
        'text_color',
        'layout',
        'sections',
        'product_ids',
        'discount_ids',
        'campaign_ids',
        'banners',
        'phone',
        'whatsapp',
        'email',
        'website',
        'address',
        'opening_hours',
        'map_url',
        'social_links',
        'seo_title',
        'seo_description',
        'is_published',
        'published_at',
    ];

    protected function casts(): array
    {
        return [
            'layout'       => 'array',
            'sections'     => 'array',
            'product_ids'  => 'array',
            'discount_ids' => 'array',
            'campaign_ids' => 'array',
            'banners'      => 'array',
            'social_links' => 'array',
            'is_published' => 'boolean',
            'published_at' => 'datetime',
            'view_count'   => 'integer',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function publicUrl(): string
    {
        return route('business.public-page', ['slug' => $this->slug]);
    }

    /** The design to render: retired keys map to their replacement, unknown ones to Modern. */
    public function templateKey(): string
    {
        $key = (string) $this->template;
        $key = self::LEGACY_TEMPLATES[$key] ?? $key;

        return isset(self::TEMPLATES[$key]) ? $key : 'modern';
    }

    /** The parts and options to render: saved choices over the template's own parts and the defaults. */
    public function layout(?string $template = null): array
    {
        return self::cleanLayout((array) ($this->layout ?? []), $template ?? $this->templateKey());
    }

    /**
     * A complete, valid layout from any input: unknown parts and options fall back to
     * the template's parts and the option defaults, unknown keys are dropped.
     */
    public static function cleanLayout(array $in, string $template): array
    {
        $defaults = self::TEMPLATES[$template]['parts'] ?? self::TEMPLATES['modern']['parts'];
        $out      = [];

        foreach (self::PARTS as $part => $meta) {
            $v          = is_string($in[$part] ?? null) ? $in[$part] : null;
            $out[$part] = $v !== null && isset($meta['variants'][$v]) ? $v : $defaults[$part];
        }

        foreach (self::PART_OPTIONS as $key => $opt) {
            $v = $in[$key] ?? null;
            if ($opt['type'] === 'bool') {
                $out[$key] = is_bool($v) || in_array($v, [0, 1, '0', '1'], true) ? (bool) $v : $opt['default'];
            } else {
                $v         = is_scalar($v) ? (string) $v : null;
                $out[$key] = $v !== null && isset($opt['choices'][$v]) ? $v : $opt['default'];
            }
        }

        return $out;
    }

    /** Sections in saved order, unknown keys dropped and new ones appended (visible). */
    public function orderedSections(): array
    {
        $out  = [];
        $seen = [];
        foreach ((array) ($this->sections ?? []) as $row) {
            $key = is_array($row) ? ($row['key'] ?? null) : null;
            if ($key && isset(self::SECTIONS[$key]) && ! isset($seen[$key])) {
                $out[]      = ['key' => $key, 'visible' => (bool) ($row['visible'] ?? true)];
                $seen[$key] = true;
            }
        }
        foreach (array_keys(self::SECTIONS) as $key) {
            if (! isset($seen[$key])) {
                $out[] = ['key' => $key, 'visible' => true];
            }
        }

        return $out;
    }
}
