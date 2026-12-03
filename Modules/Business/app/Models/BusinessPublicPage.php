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
    /** Page designs - rendered by public-page.blade.php via a `tpl-{key}` body class. */
    public const TEMPLATES = [
        'studio'    => ['name' => 'Studio',      'for' => ['general', 'electronics', 'luxury'], 'description' => 'Big centred headlines, airy grey sections and large product tiles - a premium showroom look.'],
        'minimal'   => ['name' => 'Minimal',     'for' => ['general', 'fashion'],               'description' => 'Pure white, hairline borders and quiet type - lets your products do the talking.'],
        'modern'    => ['name' => 'Modern',      'for' => ['general'],                          'description' => 'Full-width photo header, rounded cards and soft shadows - a safe pick for any shop.'],
        'tech'      => ['name' => 'Tech',        'for' => ['electronics'],                      'description' => 'Dark page, glowing grid and sharp mono details - for gadgets, computers and IT.'],
        'electro'   => ['name' => 'Electronics', 'for' => ['electronics'],                      'description' => 'Store-style top bar, wide banner photo and clear spec cards - for electronics and appliance shops.'],
        'mobile'    => ['name' => 'Mobile shop', 'for' => ['electronics'],                      'description' => 'Glowing gradient header with your photo in a phone frame - for phone and accessory shops.'],
        'pharmacy'  => ['name' => 'Pharmacy',    'for' => ['health'],                           'description' => 'Clean, calm and trustworthy with a medical cross touch - for pharmacies, clinics and opticians.'],
        'hardware'  => ['name' => 'Hardware',    'for' => ['hardware'],                         'description' => 'Industrial look with a hazard stripe and strong condensed type - for hardware and building supplies.'],
        'auto'      => ['name' => 'Auto parts',  'for' => ['hardware'],                         'description' => 'Dark steel, slanted panels and technical type - for auto parts, garages and bike shops.'],
        'market'    => ['name' => 'Market',      'for' => ['grocery', 'hardware'],              'description' => 'Bright colour header, big clear prices and tidy product cards - for supermarkets and general stores.'],
        'fresh'     => ['name' => 'Fresh',       'for' => ['food', 'grocery'],                  'description' => 'Soft, rounded and colourful - for cafes, bakeries, groceries and kids.'],
        'bistro'    => ['name' => 'Restaurant',  'for' => ['food'],                             'description' => 'Warm paper tones, italic serif and a menu-style product list - for restaurants, cafes and bakeries.'],
        'organic'   => ['name' => 'Organic',     'for' => ['food', 'health'],                   'description' => 'Earthy tones, soft serif and an arched photo - for plants, spas, organic food and wellness.'],
        'luxe'      => ['name' => 'Luxe',        'for' => ['luxury', 'fashion'],                'description' => 'Dark page, thin framed header and refined serif - for jewellery, watches and perfume.'],
        'elegant'   => ['name' => 'Elegant',     'for' => ['fashion', 'luxury'],                'description' => 'Warm ivory page, refined serif titles and fine lines - for salons, jewellery and gifts.'],
        'boutique'  => ['name' => 'Boutique',    'for' => ['fashion'],                          'description' => 'Half text, half photo header with fashion-style type - for clothing and beauty.'],
        'bold'      => ['name' => 'Bold',        'for' => ['fashion'],                          'description' => 'Black page, huge uppercase type and sharp edges - for fashion and streetwear.'],
        'editorial' => ['name' => 'Editorial',   'for' => ['general', 'fashion'],               'description' => 'Magazine masthead, huge serif title and black rules - for books, studios and brands with a story.'],
        'catalog'   => ['name' => 'Catalogue',   'for' => ['general', 'grocery', 'hardware'],   'description' => 'Compact header and more products per row - for shops with many items.'],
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
