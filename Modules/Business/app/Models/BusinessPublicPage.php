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
        'studio'    => ['name' => 'Studio',      'for' => ['general', 'electronics', 'luxury'], 'parts' => ['header' => 'classic',  'hero' => 'centered', 'card' => 'classic', 'footer' => 'centered', 'account' => 'soft'], 'description' => 'Big centred headlines, airy grey sections and large product tiles - a premium showroom look.'],
        'minimal'   => ['name' => 'Minimal',     'for' => ['general', 'fashion'],               'parts' => ['header' => 'minimal',  'hero' => 'split',    'card' => 'minimal', 'footer' => 'simple', 'account' => 'minimal'],   'description' => 'Pure white, hairline borders and quiet type - lets your products do the talking.'],
        'modern'    => ['name' => 'Modern',      'for' => ['general'],                          'parts' => ['header' => 'classic',  'hero' => 'cover',    'card' => 'classic', 'footer' => 'columns', 'account' => 'classic'],  'description' => 'Full-width photo header, rounded cards and soft shadows - a safe pick for any shop.'],
        'tech'      => ['name' => 'Tech',        'for' => ['electronics'],                      'parts' => ['header' => 'floating', 'hero' => 'split',    'card' => 'classic', 'footer' => 'columns', 'account' => 'midnight'],  'description' => 'Dark page, glowing grid and sharp mono details - for gadgets, computers and IT.'],
        'electro'   => ['name' => 'Electronics', 'for' => ['electronics'],                      'parts' => ['header' => 'store',    'hero' => 'boxed',    'card' => 'compact', 'footer' => 'columns', 'account' => 'material'],  'description' => 'Store-style top bar, wide banner photo and clear spec cards - for electronics and appliance shops.'],
        'mobile'    => ['name' => 'Mobile shop', 'for' => ['electronics'],                      'parts' => ['header' => 'floating', 'hero' => 'split',    'card' => 'classic', 'footer' => 'cta', 'account' => 'glass'],      'description' => 'Glowing gradient header with your photo in a phone frame - for phone and accessory shops.'],
        'pharmacy'  => ['name' => 'Pharmacy',    'for' => ['health'],                           'parts' => ['header' => 'store',    'hero' => 'split',    'card' => 'classic', 'footer' => 'columns', 'account' => 'material'],  'description' => 'Clean, calm and trustworthy with a medical cross touch - for pharmacies, clinics and opticians.'],
        'hardware'  => ['name' => 'Hardware',    'for' => ['hardware'],                         'parts' => ['header' => 'store',    'hero' => 'cover',    'card' => 'compact', 'footer' => 'columns', 'account' => 'classic'],  'description' => 'Industrial look with a hazard stripe and strong condensed type - for hardware and building supplies.'],
        'auto'      => ['name' => 'Auto parts',  'for' => ['hardware'],                         'parts' => ['header' => 'classic',  'hero' => 'cover',    'card' => 'overlay', 'footer' => 'cta', 'account' => 'midnight'],      'description' => 'Dark steel, slanted panels and technical type - for auto parts, garages and bike shops.'],
        'market'    => ['name' => 'Market',      'for' => ['grocery', 'hardware'],              'parts' => ['header' => 'store',    'hero' => 'banner',   'card' => 'compact', 'footer' => 'columns', 'account' => 'material'],  'description' => 'Bright colour header, big clear prices and tidy product cards - for supermarkets and general stores.'],
        'fresh'     => ['name' => 'Fresh',       'for' => ['food', 'grocery'],                  'parts' => ['header' => 'floating', 'hero' => 'boxed',    'card' => 'classic', 'footer' => 'cta', 'account' => 'soft'],      'description' => 'Soft, rounded and colourful - for cafes, bakeries, groceries and kids.'],
        'bistro'    => ['name' => 'Restaurant',  'for' => ['food'],                             'parts' => ['header' => 'centered', 'hero' => 'cover',    'card' => 'list',    'footer' => 'cta', 'account' => 'split'],      'description' => 'Warm paper tones, italic serif and a menu-style product list - for restaurants, cafes and bakeries.'],
        'organic'   => ['name' => 'Organic',     'for' => ['food', 'health'],                   'parts' => ['header' => 'centered', 'hero' => 'split',    'card' => 'minimal', 'footer' => 'centered', 'account' => 'split'], 'description' => 'Earthy tones, soft serif and an arched photo - for plants, spas, organic food and wellness.'],
        'luxe'      => ['name' => 'Luxe',        'for' => ['luxury', 'fashion'],                'parts' => ['header' => 'centered', 'hero' => 'cover',    'card' => 'minimal', 'footer' => 'centered', 'account' => 'fashion'], 'description' => 'Dark page, thin framed header and refined serif - for jewellery, watches and perfume.'],
        'elegant'   => ['name' => 'Elegant',     'for' => ['fashion', 'luxury'],                'parts' => ['header' => 'centered', 'hero' => 'centered', 'card' => 'minimal', 'footer' => 'centered', 'account' => 'fashion'], 'description' => 'Warm ivory page, refined serif titles and fine lines - for salons, jewellery and gifts.'],
        'boutique'  => ['name' => 'Boutique',    'for' => ['fashion'],                          'parts' => ['header' => 'minimal',  'hero' => 'split',    'card' => 'minimal', 'footer' => 'columns', 'account' => 'split'],  'description' => 'Half text, half photo header with fashion-style type - for clothing and beauty.'],
        'bold'      => ['name' => 'Bold',        'for' => ['fashion'],                          'parts' => ['header' => 'classic',  'hero' => 'cover',    'card' => 'overlay', 'footer' => 'simple', 'account' => 'midnight'],   'description' => 'Black page, huge uppercase type and sharp edges - for fashion and streetwear.'],
        'editorial' => ['name' => 'Editorial',   'for' => ['general', 'fashion'],               'parts' => ['header' => 'centered', 'hero' => 'centered', 'card' => 'minimal', 'footer' => 'simple', 'account' => 'fashion'],   'description' => 'Magazine masthead, huge serif title and black rules - for books, studios and brands with a story.'],
        'catalog'   => ['name' => 'Catalogue',   'for' => ['general', 'grocery', 'hardware'],   'parts' => ['header' => 'store',    'hero' => 'banner',   'card' => 'compact', 'footer' => 'simple', 'account' => 'material'],   'description' => 'Compact header and more products per row - for shops with many items.'],
        'chic'      => ['name' => 'Chic',        'for' => ['fashion', 'general'],               'parts' => ['header' => 'classic',  'hero' => 'circle',   'card' => 'minimal', 'footer' => 'simple', 'account' => 'fashion'],   'description' => 'White page, bold serif and your photo over a soft circle - for clothing, shoes and accessories.'],
        'agency'    => ['name' => 'Agency',      'for' => ['general'],                          'parts' => ['header' => 'leaf',     'hero' => 'curve',    'card' => 'classic', 'footer' => 'columns', 'account' => 'classic'],  'description' => 'Your photo in a big curved shape with leaf buttons - for services, studios and offices.'],
        'kids'      => ['name' => 'Kids',        'for' => ['kids', 'general'],                  'parts' => ['header' => 'capsule',  'hero' => 'playful',  'card' => 'shop',    'footer' => 'card', 'account' => 'soft'],         'description' => 'Dark capsule menu, a colourful highlight word and a round photo collage - for toys, kids wear and classes.'],
        'interior'  => ['name' => 'Interior',    'for' => ['home', 'hardware'],                 'parts' => ['header' => 'blocks',   'hero' => 'showroom', 'card' => 'minimal', 'footer' => 'columns', 'account' => 'material'], 'description' => 'Block menu, tall condensed type and a clean showroom photo - for furniture, flooring and decor.'],
        'handmade'  => ['name' => 'Handmade',    'for' => ['fashion', 'home'],                  'parts' => ['header' => 'brand',    'hero' => 'frame',    'card' => 'minimal', 'footer' => 'centered', 'account' => 'split'],  'description' => 'Two colour title and a photo on an offset colour block - for crafts, gifts and handmade goods.'],
        'cellar'    => ['name' => 'Cellar',      'for' => ['food', 'luxury'],                   'parts' => ['header' => 'overlay',  'hero' => 'poster',   'card' => 'overlay', 'footer' => 'simple', 'account' => 'midnight'],  'description' => 'Dark page with your name in giant outline letters behind one hero product - for wine, coffee and premium goods.'],
        'gallery'   => ['name' => 'Gallery',     'for' => ['general', 'luxury', 'home'],        'parts' => ['header' => 'overlay',  'hero' => 'fullscreen', 'card' => 'overlay', 'footer' => 'statement', 'account' => 'glass'], 'description' => 'Full screen photo with wide spaced capitals - for studios, salons, photographers and creative brands.'],
    ];

    /**
     * Page parts the owner can swap one by one. Every variant works with every
     * template style and is built mobile first (most visitors open the page on a phone).
     *
     * `group`    - 'frame' (top and bottom of the page) or 'blocks' (the content blocks)
     * `default`  - the variant used when the template does not name one
     * `sections` - the page blocks (SECTIONS) the part styles; its previews render these
     */
    public const PARTS = [
        'header' => [
            'name' => 'Header', 'icon' => 'fa-window-maximize', 'description' => 'Top bar with your logo and menu',
            'group' => 'frame', 'default' => 'classic',
            'variants' => [
                'classic'  => ['name' => 'Classic',  'description' => 'Logo on the left, menu and call button on the right.'],
                'centered' => ['name' => 'Centred',  'description' => 'Logo in the middle with the menu underneath.'],
                'store'    => ['name' => 'Store',    'description' => 'Contact strip on top, then logo, menu and buttons - like an online shop.'],
                'minimal'  => ['name' => 'Minimal',  'description' => 'Just your logo and a menu button. Very clean on phones.'],
                'floating' => ['name' => 'Floating', 'description' => 'Rounded bar that floats above the page with a soft shadow.'],
                'colour'   => ['name' => 'Colour bar', 'description' => 'The whole bar in your main colour with light text. Stands out.'],
                'pill'     => ['name' => 'Pill menu', 'description' => 'Menu in a rounded pill in the middle, logo and button on the sides.'],
                'tabs'     => ['name' => 'Menu tabs', 'description' => 'Menu stays visible as swipeable tabs under the logo - even on phones.'],
                'overlay'  => ['name' => 'Over photo', 'description' => 'See-through bar that sits on top of your hero photo with spaced capital letters.'],
                'capsule'  => ['name' => 'Dark capsule', 'description' => 'A dark rounded capsule with light text, floating at the top.'],
                'blocks'   => ['name' => 'Block menu', 'description' => 'Tall menu blocks in capital letters, the first one filled with your colour.'],
                'leaf'     => ['name' => 'Leaf buttons', 'description' => 'Menu in the middle and leaf shaped buttons on the right.'],
                'brand'    => ['name' => 'Name and tagline', 'description' => 'Your name in your colour with the tagline under it, small capital menu.'],
            ],
        ],
        'hero' => [
            'name' => 'Hero', 'icon' => 'fa-panorama', 'description' => 'The big welcome area under the header',
            'group' => 'frame', 'default' => 'split',
            'variants' => [
                'split'    => ['name' => 'Split',    'description' => 'Headline on one side, your photo or products on the other.'],
                'centered' => ['name' => 'Centred',  'description' => 'Big centred headline with a wide photo underneath.'],
                'cover'    => ['name' => 'Cover',    'description' => 'Your photo fills the top of the page with the text on it.'],
                'boxed'    => ['name' => 'Boxed',    'description' => 'Photo in a rounded box with the headline over it.'],
                'banner'   => ['name' => 'Banner',   'description' => 'Slim colour strip with your name and buttons - products come first.'],
                'circle'     => ['name' => 'Circle',        'description' => 'Your photo over a big soft circle, the headline beside it.'],
                'curve'      => ['name' => 'Curve',         'description' => 'Your photo inside a big curved shape in your colour, with soft rings behind.'],
                'playful'    => ['name' => 'Playful',       'description' => 'Centred headline with the last word highlighted and a round photo collage.'],
                'showroom'   => ['name' => 'Showroom',      'description' => 'Tall capital headline on soft grey with a large clean photo - like a showroom.'],
                'frame'      => ['name' => 'Offset frame',  'description' => 'Two colour headline and your photo on an offset colour block.'],
                'poster'     => ['name' => 'Big letters',   'description' => 'Dark poster with your name in giant outline letters behind your photo.'],
                'fullscreen' => ['name' => 'Full screen',   'description' => 'Your photo fills the whole screen with wide spaced capital text in the middle.'],
            ],
        ],
        'footer' => [
            'name' => 'Footer', 'icon' => 'fa-window-minimize', 'description' => 'The bottom of your page',
            'group' => 'frame', 'default' => 'columns',
            'variants' => [
                'columns'   => ['name' => 'Columns',        'description' => 'Your brand, menu, contact details and hours in columns.'],
                'cta'       => ['name' => 'Call to action', 'description' => 'Big "Visit us" band with call, WhatsApp and directions buttons.'],
                'centered'  => ['name' => 'Centred',        'description' => 'Logo, menu and social icons in the middle.'],
                'simple'    => ['name' => 'Simple',         'description' => 'One slim line with your name and social icons.'],
                'card'      => ['name' => 'Brand card',     'description' => 'A rounded card in your main colour with your logo, buttons and menu.'],
                'tiles'     => ['name' => 'Contact tiles',  'description' => 'Big tappable tiles to call, WhatsApp, email or find you.'],
                'statement' => ['name' => 'Big name',       'description' => 'Menu and contact on top with your business name in huge letters.'],
            ],
        ],
        // The customer sign in / create account window (#account), see public-page/account.blade.php
        'account' => [
            'name' => 'Sign in window', 'icon' => 'fa-right-to-bracket', 'description' => 'The window customers use to sign in and create an account',
            'group' => 'account', 'default' => 'classic',
            'variants' => [
                'classic'    => ['name' => 'Classic',     'description' => 'Rounded card with Sign in and Create account tabs.'],
                'minimal'    => ['name' => 'Minimal',     'description' => 'Pure white, thin lines and underlined fields. Calm and quiet.'],
                'soft'       => ['name' => 'Soft',        'description' => 'Big centred logo, soft grey fields and a round button - like a phone sign in screen.'],
                'material'   => ['name' => 'Material',    'description' => 'Centred logo, outlined fields and the button on the right - a familiar web sign in.'],
                'split'      => ['name' => 'Brand panel', 'description' => 'Your colour, logo and member perks on one side, the form on the other.'],
                'fashion'    => ['name' => 'Fashion',     'description' => 'Your photo beside a sharp black and white form with elegant type.'],
                'glass'      => ['name' => 'Glass',       'description' => 'Frosted see-through card over your blurred background photo.'],
                'midnight'   => ['name' => 'Midnight',    'description' => 'Dark card with a soft glow in your main colour.'],
                'fullscreen' => ['name' => 'Full screen', 'description' => 'Covers the whole screen like an app - big and easy on phones.'],
            ],
        ],
        'banners' => [
            'name' => 'Offer banners', 'icon' => 'fa-rectangle-ad', 'description' => 'How your offer banners show',
            'group' => 'blocks', 'default' => 'slider', 'sections' => ['banners'],
            'variants' => [
                'slider' => ['name' => 'Slideshow',  'description' => 'One wide banner at a time that changes by itself.'],
                'peek'   => ['name' => 'Carousel',   'description' => 'One banner at a time with arrows to move between them.'],
                'grid'   => ['name' => 'Grid',       'description' => 'Every banner on show at once, two per row.'],
            ],
        ],
        'campaigns' => [
            'name' => 'Sale campaigns', 'icon' => 'fa-bullhorn', 'description' => 'How your running sale campaigns show',
            'group' => 'blocks', 'default' => 'wide', 'sections' => ['campaigns'],
            'variants' => [
                'wide'   => ['name' => 'Wide',   'description' => 'Picture on the left, offer details and products on the right.'],
                'cards'  => ['name' => 'Cards',  'description' => 'Campaigns side by side as cards with the picture on top.'],
                'poster' => ['name' => 'Poster', 'description' => 'Big picture with the offer written on it. Eye-catching.'],
            ],
        ],
        'deals' => [
            'name' => 'Deals', 'icon' => 'fa-tags', 'description' => 'How your discounted products show',
            'group' => 'blocks', 'default' => 'grid', 'sections' => ['discounts'],
            'variants' => [
                'grid'      => ['name' => 'Grid',       'description' => 'Rows of product cards, same as your products.'],
                'row'       => ['name' => 'Swipe row',  'description' => 'One line of deals that customers swipe through.'],
                'spotlight' => ['name' => 'Spotlight',  'description' => 'The first deal shown big, the rest smaller next to it.'],
            ],
        ],
        'card' => [
            'name' => 'Product cards', 'icon' => 'fa-id-card', 'description' => 'How each product is shown',
            'group' => 'blocks', 'default' => 'classic', 'sections' => ['products'],
            'variants' => [
                'classic' => ['name' => 'Classic', 'description' => 'Card with photo, name, price and an order button.'],
                'minimal' => ['name' => 'Minimal', 'description' => 'Photo with the name and price underneath - no box.'],
                'overlay' => ['name' => 'Overlay', 'description' => 'Name and price on top of a large photo. Bold and visual.'],
                'compact' => ['name' => 'Compact', 'description' => 'Smaller cards with more products per row - for big ranges.'],
                'list'    => ['name' => 'List',    'description' => 'Photo on the left, details on the right - like a menu.'],
                'shop'    => ['name' => 'Shop',    'description' => 'Soft tinted tiles with a round order button - neat like an online shop app.'],
                'flat'    => ['name' => 'Flat',    'description' => 'Square photo with the name and price underneath - no box, no rounded corners.'],
                'outline' => ['name' => 'Outline', 'description' => 'Thin border with sharp corners and an outlined order button. Clean and modern.'],
                'centered' => ['name' => 'Centred', 'description' => 'Photo in a soft card with the name, price and a round button in the middle.'],
                'corner'  => ['name' => 'Corner button', 'description' => 'Clean card with a round order button on the corner of the photo.'],
            ],
        ],
        'about' => [
            'name' => 'About us', 'icon' => 'fa-circle-info', 'description' => 'How your story shows',
            'group' => 'blocks', 'default' => 'card', 'sections' => ['about'],
            'variants' => [
                'card'      => ['name' => 'Card',        'description' => 'Your story in a clean card.'],
                'split'     => ['name' => 'With photo',  'description' => 'Your photo or logo on one side, your story on the other.'],
                'quote'     => ['name' => 'Quote',       'description' => 'Large centred text like a quote - short stories look best.'],
                'band'      => ['name' => 'Colour band', 'description' => 'Your story in white on a band of your main colour, with your logo.'],
                'backdrop'  => ['name' => 'Over photo',  'description' => 'Your background photo behind a card with your story on top.'],
                'magazine'  => ['name' => 'Magazine',    'description' => 'Wide photo on top, story below with a big first letter - like a magazine.'],
                'editorial' => ['name' => 'Side title',  'description' => 'Your logo and name in big letters on the left, your story on the right.'],
                'plain'     => ['name' => 'Plain',       'description' => 'Just the text with a thin coloured line - calm and easy to read.'],
            ],
        ],
        'contact' => [
            'name' => 'Contact & hours', 'icon' => 'fa-address-card', 'description' => 'How your contact details and opening hours show',
            'group' => 'blocks', 'default' => 'cards', 'sections' => ['hours', 'contact'],
            'variants' => [
                'cards' => ['name' => 'Cards',        'description' => 'Contact list and opening hours in two cards.'],
                'tiles' => ['name' => 'Action tiles', 'description' => 'Big buttons to call, WhatsApp, email or get directions.'],
                'panel' => ['name' => 'Colour panel', 'description' => 'One panel in your main colour with contact and hours side by side.'],
            ],
        ],
        'map' => [
            'name' => 'Location map', 'icon' => 'fa-map-location-dot', 'description' => 'How your map shows',
            'group' => 'blocks', 'default' => 'card', 'sections' => ['map'],
            'variants' => [
                'card'  => ['name' => 'Card',          'description' => 'Map in a card with a directions button underneath.'],
                'split' => ['name' => 'With details',  'description' => 'Map next to your address, phone and opening hours.'],
                'wide'  => ['name' => 'Full width',    'description' => 'The map runs from edge to edge of the screen.'],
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
        'home'        => 'Home & furniture',
        'kids'        => 'Kids & toys',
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
        // Shown only to customers signed in on the page (customer_accounts on)
        'loyalty'   => ['name' => 'Member prices',       'icon' => 'fa-crown',          'description' => 'Loyalty prices - only signed-in customers see them'],
    ];

    public const MAX_BANNERS  = 10;
    public const MAX_PRODUCTS = 60;

    /** Fields edited with the rich text editor and stored as sanitised HTML. */
    public const RICH_TEXT_FIELDS = ['about', 'opening_hours'];

    /** Limits on the visible text of the rich fields (the HTML may be longer). */
    public const ABOUT_MAX_CHARS = 5000;
    public const HOURS_MAX_CHARS = 1000;

    protected $table = 'business_public_pages';

    /** Customer sign up / sign in is on unless the owner switches it off. */
    protected $attributes = [
        'customer_accounts' => true,
    ];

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
        'customer_accounts',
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
            'customer_accounts' => 'boolean',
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
    /** Every part's variant for a template: the template's own choice, else the part default. */
    public static function templateParts(string $template): array
    {
        $own = self::TEMPLATES[$template]['parts'] ?? self::TEMPLATES['modern']['parts'];

        $out = [];
        foreach (self::PARTS as $part => $meta) {
            $out[$part] = $own[$part] ?? $meta['default'];
        }

        return $out;
    }

    public static function cleanLayout(array $in, string $template): array
    {
        $defaults = self::templateParts($template);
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
