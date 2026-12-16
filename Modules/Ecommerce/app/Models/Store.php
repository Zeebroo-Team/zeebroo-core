<?php

namespace Modules\Ecommerce\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Business\Models\Business;
use Modules\Ecommerce\Support\RichText;

class Store extends Model
{
    /**
     * Storefront templates, one per kind of shop. Each is a look (colours, corners, fonts) rendered via
     * a `tpl-{key}` body class, a quick-start preset that fills every part (PRESETS), and a suggested
     * brand colour. Old keys (classic, modern, ...) are kept so saved stores still resolve.
     */
    public const TEMPLATES = [
        // Styles: not tied to a kind of shop (group = style)
        'sleek'     => ['name' => 'Modern',       'group' => 'style', 'industry' => 'Style', 'icon' => 'fa-wand-magic-sparkles', 'color' => '#6366f1', 'description' => 'See-through navbar, soft gradient banner with gradient headline and floating cards.', 'look' => 'Cool white, round corners, Manrope type.'],
        'clean'     => ['name' => 'Minimal',      'group' => 'style', 'industry' => 'Style', 'icon' => 'fa-minus',               'color' => '#111111', 'description' => 'Black and white, thin lines and lots of space - lets your products speak.',          'look' => 'Pure white, square corners, Inter Light.'],
        'pro'       => ['name' => 'Professional', 'group' => 'style', 'industry' => 'Style', 'icon' => 'fa-briefcase',           'color' => '#1d4ed8', 'description' => 'Navy and white, contact strip, big search and tidy columns - a serious business look.', 'look' => 'Slate white, small corners, IBM Plex Sans.'],
        'editorial' => ['name' => 'Editorial',    'group' => 'style', 'industry' => 'Style', 'icon' => 'fa-newspaper',           'color' => '#b91c1c', 'description' => 'Magazine style: big serif headings, ruled sections and a centred logo.',             'look' => 'Paper white, sharp corners, DM Serif headings.'],
        'nordic'    => ['name' => 'Nordic',       'group' => 'style', 'industry' => 'Style', 'icon' => 'fa-mug-saucer',          'color' => '#5f7a61', 'description' => 'Calm beige and sage tones, soft shapes and pill buttons.',                          'look' => 'Warm beige, round corners, Karla type.'],
        'noir'      => ['name' => 'Dark premium', 'group' => 'style', 'industry' => 'Style', 'icon' => 'fa-moon',                'color' => '#d4af37', 'description' => 'A black website with gold accents and elegant serif titles.',                      'look' => 'Black, square corners, Bodoni headings.'],
        'vibrant'   => ['name' => 'Vibrant',      'group' => 'style', 'industry' => 'Style', 'icon' => 'fa-palette',             'color' => '#ff6b35', 'description' => 'Bold outlines, hard shadows and bright colour blocks - fun and eye-catching.',     'look' => 'Cream, thick outlines, Sora type.'],
        'tech'     => ['name' => 'Electronics & computers', 'industry' => 'Electronics', 'icon' => 'fa-laptop',          'color' => '#0891b2', 'description' => 'Dark navbar with a category menu, spec cards with stock labels and full product pages.', 'look' => 'White and black, tidy corners, Inter type.'],
        'modern'   => ['name' => 'Phones & gadgets',        'industry' => 'Mobile',      'icon' => 'fa-mobile-screen',   'color' => '#4f46e5', 'description' => 'Category pills, an offer banner and rounded cards - for mobile and accessory shops.',   'look' => 'Soft lilac, round corners, Outfit type.'],
        'fresh'    => ['name' => 'Supermarket & grocery',   'industry' => 'Grocery',     'icon' => 'fa-basket-shopping', 'color' => '#0b8fd1', 'description' => 'Category pills, round category photos and deal cards with "% OFF" and savings.',        'look' => 'Clean white, rounded, Plus Jakarta type.'],
        'pharmacy' => ['name' => 'Pharmacy & health',       'industry' => 'Pharmacy',    'icon' => 'fa-prescription-bottle-medical', 'color' => '#0d9488', 'description' => 'Trusted teal look with a big search, offer banner and deal cards - for pharmacies and wellness.', 'look' => 'Mint white, rounded, Nunito Sans type.'],
        'fashion'  => ['name' => 'Fashion & clothing',      'industry' => 'Fashion',     'icon' => 'fa-shirt',           'color' => '#c6f135', 'description' => 'Menu over a full-width photo, a trust ticker and tall lookbook cards.',                  'look' => 'White, black buttons, Jost capitals.'],
        'minimal'  => ['name' => 'Boutique',                'industry' => 'Boutique',    'icon' => 'fa-bag-shopping',    'color' => '#14b8a6', 'description' => 'Light and calm with big photos and a filter column - "simple is more".',                 'look' => 'Pure white, soft corners, Jost type.'],
        'elegant'  => ['name' => 'Beauty & cosmetics',      'industry' => 'Beauty',      'icon' => 'fa-spa',             'color' => '#db2777', 'description' => 'Centred logo, soft blush tones and serif headings - for beauty, skincare and gifts.',   'look' => 'Blush cream, soft corners, Playfair headings.'],
        'luxury'   => ['name' => 'Jewellery & watches',     'industry' => 'Jewellery',   'icon' => 'fa-gem',             'color' => '#a8844a', 'description' => 'Black, white and gold with spaced capitals - for jewellery, watches and perfume.',      'look' => 'Ivory, square corners, Cormorant capitals.'],
        'home'     => ['name' => 'Furniture & home',        'industry' => 'Home',        'icon' => 'fa-couch',           'color' => '#c0703f', 'description' => 'Warm peach tones, a round photo banner and pill buttons - for furniture and decor.',   'look' => 'Warm peach, extra-round, Fraunces headings.'],
        'food'     => ['name' => 'Bakery, food & cafe',     'industry' => 'Food',        'icon' => 'fa-cake-candles',    'color' => '#ea580c', 'description' => 'An offer strip, friendly banner and simple name-and-price cards - for food shops.',     'look' => 'Cream, round corners, Poppins type.'],
        'books'    => ['name' => 'Books & stationery',      'industry' => 'Books',       'icon' => 'fa-book-open',       'color' => '#1e3a8a', 'description' => 'Paper tones, serif titles and a filter column - for bookshops and stationers.',         'look' => 'Paper white, small corners, Lora headings.'],
        'playful'  => ['name' => 'Kids, toys & pets',       'industry' => 'Kids',        'icon' => 'fa-puzzle-piece',    'color' => '#f97316', 'description' => 'Big rounded shapes and cheerful colours - for kids, toys and pet shops.',              'look' => 'Warm cream, extra-round, Fredoka type.'],
        'bold'     => ['name' => 'Hardware & tools',        'industry' => 'Hardware',    'icon' => 'fa-screwdriver-wrench', 'color' => '#f59e0b', 'description' => 'Big search, a dark category bar and strong cards - for hardware, tools and auto parts.', 'look' => 'Steel grey, tight corners, Oswald headings.'],
        'midnight' => ['name' => 'Gaming',                  'industry' => 'Gaming',      'icon' => 'fa-gamepad',         'color' => '#8b5cf6', 'description' => 'A dark website with glowing accents and photo cards - for gaming and PC builds.',      'look' => 'Dark background, sharp corners, Space Grotesk.'],
        'organic'  => ['name' => 'Organic & natural',       'industry' => 'Organic',     'icon' => 'fa-seedling',        'color' => '#4d7c0f', 'description' => 'Earthy greens, round category photos and simple cards - for organic, herbal and eco shops.', 'look' => 'Natural cream, round corners, Lexend type.'],
        'sport'    => ['name' => 'Sports & fitness',        'industry' => 'Sports',      'icon' => 'fa-dumbbell',        'color' => '#e11d48', 'description' => 'Dark navbar, a big photo and strong slanted headings - for sports, gym and outdoor gear.', 'look' => 'Light grey, tight corners, Barlow Condensed.'],
        'gifts'    => ['name' => 'Flowers & gifts',         'industry' => 'Gifts',       'icon' => 'fa-gift',            'color' => '#9333ea', 'description' => 'Soft lavender, a centred logo and a friendly banner - for florists, gift and party shops.', 'look' => 'Lavender white, round corners, Quicksand type.'],
        'market'   => ['name' => 'Marketplace',             'industry' => 'Marketplace', 'icon' => 'fa-store',           'color' => '#f85606', 'description' => 'Big search, a category menu, deals and compact cards - for shops with many products.', 'look' => 'Light grey, small corners, Roboto type.'],
        'classic'  => ['name' => 'General store',           'industry' => 'Any shop',    'icon' => 'fa-cart-shopping',   'color' => '#0f5132', 'description' => 'Offer strip, soft banner and clean name-and-price cards - fits any shop.',             'look' => 'White, rounded, Inter type.'],
    ];

    /** Google Fonts family query per template (storefront and order page). */
    public const FONTS = [
        'sleek'     => 'Manrope:wght@400;500;600;700;800',
        'clean'     => 'Inter:wght@300;400;500;600',
        'pro'       => 'IBM+Plex+Sans:wght@400;500;600;700',
        'editorial' => 'DM+Serif+Display&family=Inter:wght@400;500;600',
        'nordic'    => 'Karla:wght@400;500;600;700',
        'noir'      => 'Bodoni+Moda:wght@500;600;700&family=Jost:wght@300;400;500',
        'vibrant'   => 'Sora:wght@400;600;700;800',
        'organic'   => 'Lexend:wght@400;500;600;700',
        'sport'     => 'Barlow+Condensed:ital,wght@0,600;0,700;1,700;1,800&family=Barlow:wght@400;500;600',
        'gifts'     => 'Quicksand:wght@500;600;700',
        'tech'      => 'Inter:wght@400;500;600;700;800',
        'modern'    => 'Outfit:wght@400;500;600;700',
        'fresh'     => 'Plus+Jakarta+Sans:wght@400;500;600;700;800',
        'pharmacy'  => 'Nunito+Sans:wght@400;600;700;800',
        'fashion'   => 'Jost:wght@400;500;600',
        'minimal'   => 'Jost:wght@300;400;500;600',
        'elegant'   => 'Playfair+Display:wght@500;600;700&family=Lato:wght@400;700',
        'luxury'    => 'Cormorant+Garamond:wght@500;600;700&family=Jost:wght@400;500',
        'home'      => 'Fraunces:wght@500;600;700&family=DM+Sans:wght@400;500;700',
        'food'      => 'Poppins:wght@400;500;600;700',
        'books'     => 'Lora:wght@500;600;700&family=Source+Sans+3:wght@400;600;700',
        'playful'   => 'Fredoka:wght@500;600;700',
        'bold'      => 'Oswald:wght@500;600;700&family=Roboto:wght@400;500;700',
        'midnight'  => 'Space+Grotesk:wght@500;700',
        'market'    => 'Roboto:wght@400;500;700',
        'classic'   => 'Inter:wght@400;500;600;700;800',
    ];

    /** Website builder parts and the variants a store can pick for each one. */
    public const SECTIONS = [
        'header' => ['name' => 'Navbar', 'icon' => 'fa-bars', 'description' => 'The bar at the top with your logo, menu, search and cart.', 'variants' => [
            'classic'  => ['name' => 'Classic',    'description' => 'Logo left, search in the middle, cart button right.'],
            'links'    => ['name' => 'Menu links', 'description' => 'Logo, page links (Shop, About, Contact) and icons.'],
            'centered' => ['name' => 'Centered',   'description' => 'Logo in the centre with menu links and search below.'],
            'dark'     => ['name' => 'Dark',       'description' => 'Dark bar with a brand-colour underline.'],
            'minimal'  => ['name' => 'Minimal',    'description' => 'Thin, transparent bar with an icon-only cart.'],
            'market'   => ['name' => 'Marketplace', 'description' => 'Brand-colour bar with a big search, then a category bar with an All categories menu.'],
            'store'    => ['name' => 'Store',       'description' => 'Contact strip on top, big search, and a dark category bar below.'],
            'pills'    => ['name' => 'Category pills', 'description' => 'Welcome strip, wide search with Wishlist and Cart, then a row of category pills.'],
            'promo'    => ['name' => 'Offer strip',    'description' => 'Your announcement in a dark strip, then logo, a Categories menu, links, search and cart.'],
            'inline'   => ['name' => 'Category menu',  'description' => 'Dark bar with your categories (and their subcategories) right in the navbar.'],
            'overlay'  => ['name' => 'Over the photo', 'description' => 'Links left, logo in the middle, icons right - sits on top of a full-width hero.'],
        ]],
        'hero' => ['name' => 'Hero section', 'icon' => 'fa-panorama', 'description' => 'The big banner or slider under the navbar.', 'variants' => [
            'boxed'   => ['name' => 'Boxed',      'description' => 'Rounded banner or slider inside the page width.'],
            'promo'   => ['name' => 'Offer banner', 'description' => 'A soft-colour banner: big headline and button on the left, photo on the right.'],
            'full'    => ['name' => 'Full width', 'description' => 'Tall edge-to-edge banner or slider.'],
            'split'   => ['name' => 'Split',      'description' => 'Your name and tagline beside the image or slider.'],
            'sidebar' => ['name' => 'With categories', 'description' => 'A category list on the left and the slider beside it.'],
            'compact' => ['name' => 'Text only',  'description' => 'A centred title and tagline, no image.'],
            'none'    => ['name' => 'Hidden',     'description' => 'No hero - products start right away.'],
        ]],
        'slide' => ['name' => 'Slide design', 'icon' => 'fa-images', 'description' => 'How the text, button and arrows sit on each homepage slide.', 'variants' => [
            'classic'  => ['name' => 'Classic',       'description' => 'Text at the bottom left over a soft dark fade, round arrows and dots.'],
            'center'   => ['name' => 'Centred',       'description' => 'Big centred headline and button over a darker photo - great for fashion and luxury.'],
            'card'     => ['name' => 'Text card',     'description' => 'Your text in a clean white card on the left of the photo.'],
            'split'    => ['name' => 'Side panel',    'description' => 'A brand-colour panel with your text beside the photo.'],
            'gradient' => ['name' => 'Colour fade',   'description' => 'Your brand colour fades into the photo from the left, with a bold headline.'],
            'photo'    => ['name' => 'Image only',    'description' => 'Just your banner image (text already in the picture). The whole slide is a link.'],
        ]],
        'card' => ['name' => 'Product card', 'icon' => 'fa-id-card', 'description' => 'How each product looks in the grid.', 'variants' => [
            'classic' => ['name' => 'Classic', 'description' => 'Bordered card with an outline Add to cart button.'],
            'modern'  => ['name' => 'Modern',  'description' => 'Shadow card, big photo and a pill button.'],
            'minimal' => ['name' => 'Minimal', 'description' => 'Photo and text only, no border.'],
            'bold'    => ['name' => 'Bold',    'description' => 'Thick border, uppercase title, solid button.'],
            'overlay' => ['name' => 'Overlay', 'description' => 'Title and price on top of the photo.'],
            'list'    => ['name' => 'List',    'description' => 'One product per row with a small photo - quick to scan.'],
            'market'  => ['name' => 'Compact', 'description' => 'Small, tight cards with the discount beside the price and a round add button.'],
            'deal'    => ['name' => 'Deal',    'description' => 'A "% OFF" tag in the corner and how much the customer saves under the price.'],
            'shelf'   => ['name' => 'Name & price', 'description' => 'Name and price side by side, a short description and a pill button.'],
            'tech'    => ['name' => 'Spec card', 'description' => 'Product photo on white with an In stock label - made for electronics.'],
            'fashion' => ['name' => 'Lookbook', 'description' => 'Tall photo, small tag, capital name and a black Add to cart button.'],
        ]],
        'shop' => ['name' => 'Shop page', 'icon' => 'fa-store', 'description' => 'The page with all your products, categories and filters.', 'variants' => [
            'sidebar' => ['name' => 'Filters on the left', 'description' => 'Categories, brands, price and stock filters in a side column.'],
            'top'     => ['name' => 'Filters on top',      'description' => 'Category chips on top, more filters behind a Filters button.'],
        ]],
        'product' => ['name' => 'Product page', 'icon' => 'fa-file-image', 'description' => 'What customers see when they open a product.', 'variants' => [
            'full'    => ['name' => 'Full details', 'description' => 'Photos, buying box and a delivery & warranty box in three columns.'],
            'split'   => ['name' => 'Side by side', 'description' => 'Large photo on the left, details on the right.'],
            'stacked' => ['name' => 'Stacked',      'description' => 'Photo on top with details centred below.'],
            'popup'   => ['name' => 'Quick view',   'description' => 'Opens in a popup over the product grid.'],
            'off'     => ['name' => 'Off',          'description' => 'No product page - add to cart from the card.'],
        ]],
        'cart' => ['name' => 'Cart', 'icon' => 'fa-cart-shopping', 'description' => 'What opens when a customer taps the cart button.', 'variants' => [
            'drawer' => ['name' => 'Side cart',  'description' => 'Slides in from the right: photos, quantity, remove, free-delivery bar and a fixed checkout button.'],
            'page'   => ['name' => 'Cart page',  'description' => 'A full shopping cart page with an order summary and "You may also like" products.'],
            'mini'   => ['name' => 'Mini cart',  'description' => 'A small dropdown under the cart button - quick to check and close.'],
            'popup'  => ['name' => 'Popup cart', 'description' => 'A centred window with the items and totals.'],
        ]],
        'checkout' => ['name' => 'Checkout page', 'icon' => 'fa-cash-register', 'description' => 'Where customers enter delivery details and pay.', 'variants' => [
            'drawer' => ['name' => 'Side drawer', 'description' => 'Cart and checkout form in a panel on the right.'],
            'page'   => ['name' => 'Full page',   'description' => 'Two-column page: details left, order summary right.'],
            'popup'  => ['name' => 'Popup',       'description' => 'Centred window with details and summary.'],
        ]],
        'thanks' => ['name' => 'Order confirmation', 'icon' => 'fa-circle-check', 'description' => 'The thank-you page customers see after placing an order (and when they open their order link).', 'variants' => [
            'receipt' => ['name' => 'Receipt',      'description' => 'A centred receipt card: order progress, items with photos, totals and delivery details.'],
            'split'   => ['name' => 'Two columns',  'description' => 'Thank-you message, progress and delivery details on the left, order summary on the right.'],
            'banner'  => ['name' => 'Brand banner', 'description' => 'A big brand-colour banner with the order number, then the summary and details in cards.'],
            'simple'  => ['name' => 'Simple',       'description' => 'Clean and short: message, order number, a compact item list and totals.'],
        ]],
        'footer' => ['name' => 'Footer', 'icon' => 'fa-grip-lines', 'description' => 'The bottom of every page.', 'variants' => [
            'simple'  => ['name' => 'Simple',  'description' => 'Centred links, social icons and copyright.'],
            'columns' => ['name' => 'Columns', 'description' => 'About, help pages, contact and social links in columns.'],
            'dark'    => ['name' => 'Dark',    'description' => 'Columns on a dark background.'],
            'brand'   => ['name' => 'Brand',   'description' => 'Columns on your brand colour.'],
            'minimal' => ['name' => 'Minimal', 'description' => 'One thin line with copyright and icons.'],
        ]],
        // Not part of the template presets: the first variant (off) is the default.
        'loader' => ['name' => 'Loading screen', 'icon' => 'fa-spinner', 'description' => 'What customers see for a moment while your website opens.', 'variants' => [
            'none'    => ['name' => 'Off',         'description' => 'The page shows as soon as it is ready.'],
            'fade'    => ['name' => 'Soft fade',   'description' => 'No loading screen - the whole page fades in gently.'],
            'spinner' => ['name' => 'Spinner',     'description' => 'A brand-colour spinner on a clean screen, then the page fades in.'],
            'logo'    => ['name' => 'Logo',        'description' => 'Your logo (or shop name) gently pulsing, then the page fades in.'],
            'bar'     => ['name' => 'Top bar',     'description' => 'A thin brand-colour bar runs across the top while the page loads.'],
            'dots'    => ['name' => 'Dots',        'description' => 'Three bouncing brand-colour dots, then the page fades in.'],
        ]],
        'motion' => ['name' => 'Animations', 'icon' => 'fa-wand-magic-sparkles', 'description' => 'How banners, sections and product cards appear as customers scroll.', 'variants' => [
            'none'  => ['name' => 'Off',             'description' => 'Everything is shown straight away.'],
            'fade'  => ['name' => 'Fade in',         'description' => 'Each section and card fades in softly.'],
            'rise'  => ['name' => 'Slide up',        'description' => 'Each section and card rises a little and fades in, one after another.'],
            'zoom'  => ['name' => 'Zoom in',         'description' => 'Things grow slightly into place.'],
            'slide' => ['name' => 'Slide from side', 'description' => 'Sections and cards slide in from the left.'],
        ]],
        // Floating chat box with an automatic helper. Fonts, corners and colours follow the store's look.
        'chat' => ['name' => 'Chat box', 'icon' => 'fa-comments', 'description' => 'A floating chat button that greets customers, suggests questions and answers them.', 'variants' => [
            'none'    => ['name' => 'Off',          'description' => 'No chat box (the WhatsApp button still shows if it is on).'],
            'bubble'  => ['name' => 'Classic',      'description' => 'Round button and a chat window with a brand-colour header and speech bubbles.'],
            'card'    => ['name' => 'Welcome card', 'description' => 'Opens with a big greeting, your contact details and question cards, then chats below.'],
            'minimal' => ['name' => 'Minimal',      'description' => 'Light header, thin lines and plain messages - calm and simple.'],
            'side'    => ['name' => 'Side panel',   'description' => 'A tall panel that slides in from the side (full screen on phones).'],
            'messenger' => ['name' => 'Messenger',  'description' => 'Round pill bubbles with the helper\'s picture beside each answer - like a phone chat app.'],
            'gradient'  => ['name' => 'Gradient',   'description' => 'A colour-fade header with a soft curve, glowing button and colourful replies.'],
            'dark'      => ['name' => 'Dark',       'description' => 'A dark chat window with your colour as the highlight - stands out on light websites.'],
            'outline'   => ['name' => 'Bold outline', 'description' => 'Thick outlines and hard shadows - fun and eye-catching, great with bright looks.'],
        ]],
        // Info pages (#contact, #about, #faq, policy pages). Not part of the presets: the first variant is the default.
        'info' => ['name' => 'Help pages layout', 'icon' => 'fa-book-open', 'description' => 'How Contact us, About us, FAQ and your policy pages are laid out and linked to each other.', 'variants' => [
            'sidebar' => ['name' => 'Side menu',  'description' => 'A help centre: a menu of every page on the left, the page on the right.'],
            'tabs'    => ['name' => 'Top tabs',   'description' => 'The pages as tabs across the top, the page full width below.'],
            'plain'   => ['name' => 'Page only',  'description' => 'Each page on its own, centred, with no menu. Links stay in the navbar and footer.'],
        ]],
        'contact' => ['name' => 'Contact page', 'icon' => 'fa-address-card', 'description' => 'The Contact us page: your details, map, branches and a contact form.', 'variants' => [
            'cards'    => ['name' => 'Cards and form', 'description' => 'Contact cards on top, then the map and the contact form side by side.'],
            'split'    => ['name' => 'Side by side',   'description' => 'Your details and map on the left, the contact form on the right.'],
            'map'      => ['name' => 'Big map',        'description' => 'A wide map across the top with the form and details in a card over it.'],
            'branches' => ['name' => 'Branches',       'description' => 'Made for more than one shop: every branch with its own details and map, then the form.'],
            'minimal'  => ['name' => 'Simple form',    'description' => 'A centred form with your details in one short line. Calm and quick.'],
        ]],
        'about' => ['name' => 'About page', 'icon' => 'fa-store', 'description' => 'The About us page: your story and photo from the About us homepage section.', 'variants' => [
            'side'     => ['name' => 'Photo beside text', 'description' => 'Your photo on one side and your story on the other.'],
            'banner'   => ['name' => 'Photo banner',      'description' => 'A wide photo across the top with your story below.'],
            'centered' => ['name' => 'Centred story',     'description' => 'A centred, easy-to-read story with your logo. Great without a photo.'],
        ]],
        'faq' => ['name' => 'FAQ page', 'icon' => 'fa-circle-question', 'description' => 'The FAQ page: the questions from the FAQ homepage section.', 'variants' => [
            'accordion' => ['name' => 'Accordion',   'description' => 'Questions in a list - tap one to open its answer.'],
            'columns'   => ['name' => 'Two columns', 'description' => 'Questions in two columns, tap to open. Fits more on big screens.'],
            'cards'     => ['name' => 'Open cards',  'description' => 'Every question and answer open in its own card, no tapping needed.'],
        ]],
    ];

    /** Parts the template presets leave alone (loading screen, animations, chat box, info pages): they default to their first variant. */
    public const EXTRA_PARTS = ['loader', 'motion', 'chat', 'info', 'contact', 'about', 'faq'];

    /** Field types the contact form builder offers. */
    public const CONTACT_FIELD_TYPES = [
        'text'     => 'Short text',
        'email'    => 'Email',
        'phone'    => 'Phone',
        'textarea' => 'Long text',
        'number'   => 'Number',
        'date'     => 'Date',
        'select'   => 'Dropdown',
        'checkbox' => 'Tick box',
    ];

    public const MAX_CONTACT_FIELDS = 15;
    public const MAX_BRANCHES       = 20;

    /** The contact form a store starts with (and gets back with "Reset to default form"). */
    public const DEFAULT_CONTACT_FIELDS = [
        ['key' => 'name',    'label' => 'Your name', 'type' => 'text',     'required' => true,  'options' => [], 'placeholder' => null, 'width' => 'half'],
        ['key' => 'email',   'label' => 'Email',     'type' => 'email',    'required' => true,  'options' => [], 'placeholder' => null, 'width' => 'half'],
        ['key' => 'phone',   'label' => 'Phone',     'type' => 'phone',    'required' => false, 'options' => [], 'placeholder' => null, 'width' => 'half'],
        ['key' => 'subject', 'label' => 'Subject',   'type' => 'text',     'required' => false, 'options' => [], 'placeholder' => null, 'width' => 'half'],
        ['key' => 'message', 'label' => 'Message',   'type' => 'textarea', 'required' => true,  'options' => [], 'placeholder' => 'How can we help you?', 'width' => 'full'],
    ];

    /** Contact page settings a store starts with. */
    public const CONTACT_DEFAULTS = [
        'heading'      => null,   // null = the Contact section's title, or "Contact us"
        'intro'        => 'Have a question about a product or an order? Send us a message and we will get back to you soon.',
        'show_details' => true,   // phone, WhatsApp, email, address and hours from Store Setup
        'show_map'     => true,
        'map'          => null,   // Google Maps embed link, or a place / address to show; null = the store address
        'branches'     => [],     // [{name, address, phone, email, hours, map}]
        'form_on'      => true,
        'form_title'   => 'Send us a message',
        'form_intro'   => null,
        'branch_field' => true,   // ask which branch the message is for (when there are branches)
        'submit_text'  => 'Send message',
        'success'      => 'Thank you! We received your message and will get back to you soon.',
        'fields'       => self::DEFAULT_CONTACT_FIELDS,
    ];

    /** Icons a store owner can pick for the chat helper's picture (or "logo" for the store logo). */
    public const CHAT_ICONS = ['fa-headset', 'fa-robot', 'fa-comments', 'fa-face-smile', 'fa-store', 'fa-user-tie', 'fa-heart', 'fa-star'];

    /** Icons a store owner can pick for the chat button. */
    public const CHAT_BUTTON_ICONS = ['fa-comments', 'fa-comment', 'fa-comment-dots', 'fa-message', 'fa-headset', 'fa-robot', 'fa-circle-question', 'fa-face-smile', 'fa-paper-plane', 'fa-bell', 'fa-envelope', 'fa-hand'];

    /** Chat button and chat window sizes, shapes. */
    public const CHAT_SIZES  = ['sm', 'md', 'lg'];
    public const CHAT_SHAPES = ['circle', 'rounded', 'square'];

    /** How many suggested questions the chat box can hold. */
    public const MAX_CHAT_QUESTIONS = 20;

    /** Chat box settings a store starts with. */
    public const CHAT_DEFAULTS = [
        'name'         => null,   // null = the store name
        'avatar'       => 'logo', // logo or one of CHAT_ICONS
        'welcome'      => 'How can we help you today? Pick a question below or type your own.',
        'greeting'     => true,   // "Good morning / afternoon / evening" by the customer's clock
        'teaser'       => true,   // greeting bubble next to the button after a few seconds
        'show_contact' => true,   // phone, WhatsApp, email, address and hours inside the chat
        'smart'        => true,   // answers delivery, payment, hours, location, tracking from Store Setup
        'products'     => true,   // finds products when a customer asks for one
        'use_faq'      => true,   // also answers from the homepage FAQ section
        'position'     => 'right',
        'button_text'  => null,   // optional label next to the chat button
        'icon'         => 'fa-comments', // chat button icon, one of CHAT_BUTTON_ICONS
        'button_size'  => 'md',   // sm, md, lg
        'button_shape' => 'circle', // circle, rounded, square
        'window_size'  => 'md',   // sm, md, lg (phones always get a full-width window)
        'window_shape' => 'rounded', // corners of the chat window and message bubbles: circle (extra round), rounded (template), square
        'color'      => null,   // chat colour (button, header, customer messages); null = brand colour
        'icon_color'   => null,   // icon and text on the chat colour; null = black or white, whichever reads
        'fallback'     => "Sorry, I don't have an answer for that yet. Please contact us and we will help you.",
        'questions'    => [],     // [{q, a}] shown as suggested questions
    ];

    /** The parts each template preset fills in. Also the fallback for stores with no saved layout. */
    public const PRESETS = [
        'sleek'     => ['header' => 'classic',  'hero' => 'promo',   'slide' => 'gradient', 'card' => 'modern',  'shop' => 'sidebar', 'product' => 'full',    'cart' => 'drawer', 'checkout' => 'page',   'thanks' => 'banner',  'footer' => 'columns'],
        'clean'     => ['header' => 'minimal',  'hero' => 'compact', 'slide' => 'card',     'card' => 'minimal', 'shop' => 'top',     'product' => 'stacked', 'cart' => 'mini',   'checkout' => 'page',   'thanks' => 'simple',  'footer' => 'minimal'],
        'pro'       => ['header' => 'store',    'hero' => 'split',   'slide' => 'split',    'card' => 'classic', 'shop' => 'sidebar', 'product' => 'full',    'cart' => 'page',   'checkout' => 'page',   'thanks' => 'split',   'footer' => 'dark'],
        'editorial' => ['header' => 'centered', 'hero' => 'split',   'slide' => 'split',    'card' => 'minimal', 'shop' => 'top',     'product' => 'split',   'cart' => 'drawer', 'checkout' => 'page',   'thanks' => 'receipt', 'footer' => 'columns'],
        'nordic'    => ['header' => 'links',    'hero' => 'promo',   'slide' => 'card',     'card' => 'shelf',   'shop' => 'top',     'product' => 'split',   'cart' => 'drawer', 'checkout' => 'drawer', 'thanks' => 'receipt', 'footer' => 'columns'],
        'noir'      => ['header' => 'centered', 'hero' => 'full',    'slide' => 'center',   'card' => 'minimal', 'shop' => 'top',     'product' => 'stacked', 'cart' => 'mini',   'checkout' => 'page',   'thanks' => 'receipt', 'footer' => 'dark'],
        'vibrant'   => ['header' => 'links',    'hero' => 'boxed',   'slide' => 'card',     'card' => 'bold',    'shop' => 'top',     'product' => 'split',   'cart' => 'popup',  'checkout' => 'popup',  'thanks' => 'banner',  'footer' => 'brand'],
        'tech'     => ['header' => 'inline',   'hero' => 'full',    'slide' => 'gradient', 'card' => 'tech',    'shop' => 'sidebar', 'product' => 'full',    'cart' => 'page',   'checkout' => 'page',   'thanks' => 'split',   'footer' => 'dark'],
        'modern'   => ['header' => 'pills',    'hero' => 'promo',   'slide' => 'gradient', 'card' => 'modern',  'shop' => 'sidebar', 'product' => 'full',    'cart' => 'drawer', 'checkout' => 'page',   'thanks' => 'banner',  'footer' => 'brand'],
        'fresh'    => ['header' => 'pills',    'hero' => 'boxed',   'slide' => 'photo',    'card' => 'deal',    'shop' => 'sidebar', 'product' => 'split',   'cart' => 'drawer', 'checkout' => 'drawer', 'thanks' => 'banner',  'footer' => 'brand'],
        'pharmacy' => ['header' => 'store',    'hero' => 'promo',   'slide' => 'card',     'card' => 'deal',    'shop' => 'sidebar', 'product' => 'full',    'cart' => 'page',   'checkout' => 'page',   'thanks' => 'split',   'footer' => 'columns'],
        'fashion'  => ['header' => 'overlay',  'hero' => 'full',    'slide' => 'center',   'card' => 'fashion', 'shop' => 'top',     'product' => 'split',   'cart' => 'drawer', 'checkout' => 'page',   'thanks' => 'simple',  'footer' => 'dark'],
        'minimal'  => ['header' => 'minimal',  'hero' => 'full',    'slide' => 'center',   'card' => 'minimal', 'shop' => 'sidebar', 'product' => 'split',   'cart' => 'mini',   'checkout' => 'page',   'thanks' => 'simple',  'footer' => 'minimal'],
        'elegant'  => ['header' => 'centered', 'hero' => 'split',   'slide' => 'center',   'card' => 'modern',  'shop' => 'top',     'product' => 'split',   'cart' => 'drawer', 'checkout' => 'page',   'thanks' => 'receipt', 'footer' => 'columns'],
        'luxury'   => ['header' => 'centered', 'hero' => 'full',    'slide' => 'center',   'card' => 'minimal', 'shop' => 'top',     'product' => 'stacked', 'cart' => 'mini',   'checkout' => 'page',   'thanks' => 'simple',  'footer' => 'dark'],
        'home'     => ['header' => 'links',    'hero' => 'promo',   'slide' => 'card',     'card' => 'shelf',   'shop' => 'top',     'product' => 'split',   'cart' => 'drawer', 'checkout' => 'page',   'thanks' => 'receipt', 'footer' => 'columns'],
        'food'     => ['header' => 'promo',    'hero' => 'promo',   'slide' => 'card',     'card' => 'shelf',   'shop' => 'top',     'product' => 'popup',   'cart' => 'popup',  'checkout' => 'drawer', 'thanks' => 'banner',  'footer' => 'brand'],
        'books'    => ['header' => 'links',    'hero' => 'split',   'slide' => 'split',    'card' => 'minimal', 'shop' => 'sidebar', 'product' => 'split',   'cart' => 'drawer', 'checkout' => 'page',   'thanks' => 'receipt', 'footer' => 'columns'],
        'playful'  => ['header' => 'links',    'hero' => 'split',   'slide' => 'card',     'card' => 'modern',  'shop' => 'top',     'product' => 'stacked', 'cart' => 'popup',  'checkout' => 'popup',  'thanks' => 'banner',  'footer' => 'brand'],
        'bold'     => ['header' => 'store',    'hero' => 'sidebar', 'slide' => 'gradient', 'card' => 'tech',    'shop' => 'sidebar', 'product' => 'full',    'cart' => 'page',   'checkout' => 'page',   'thanks' => 'split',   'footer' => 'dark'],
        'midnight' => ['header' => 'dark',     'hero' => 'full',    'slide' => 'gradient', 'card' => 'overlay', 'shop' => 'sidebar', 'product' => 'full',    'cart' => 'drawer', 'checkout' => 'page',   'thanks' => 'split',   'footer' => 'dark'],
        'organic'  => ['header' => 'promo',    'hero' => 'promo',   'slide' => 'card',     'card' => 'shelf',   'shop' => 'sidebar', 'product' => 'split',   'cart' => 'drawer', 'checkout' => 'drawer', 'thanks' => 'receipt', 'footer' => 'brand'],
        'sport'    => ['header' => 'dark',     'hero' => 'full',    'slide' => 'gradient', 'card' => 'tech',    'shop' => 'sidebar', 'product' => 'full',    'cart' => 'drawer', 'checkout' => 'page',   'thanks' => 'banner',  'footer' => 'dark'],
        'gifts'    => ['header' => 'centered', 'hero' => 'promo',   'slide' => 'center',   'card' => 'modern',  'shop' => 'top',     'product' => 'split',   'cart' => 'popup',  'checkout' => 'popup',  'thanks' => 'banner',  'footer' => 'brand'],
        'market'   => ['header' => 'market',   'hero' => 'sidebar', 'slide' => 'photo',    'card' => 'market',  'shop' => 'sidebar', 'product' => 'full',    'cart' => 'page',   'checkout' => 'page',   'thanks' => 'split',   'footer' => 'columns'],
        'classic'  => ['header' => 'promo',    'hero' => 'promo',   'slide' => 'classic',  'card' => 'shelf',   'shop' => 'top',     'product' => 'split',   'cart' => 'drawer', 'checkout' => 'drawer', 'thanks' => 'receipt', 'footer' => 'columns'],
    ];

    /**
     * Homepage section types (the blocks between the hero and the footer), saved in order in `sections`.
     * unique = may appear only once. `defaults` = the settings a new one starts with.
     */
    public const BLOCKS = [
        'categories'   => ['name' => 'Shop by category',   'icon' => 'fa-tags',            'unique' => true,  'description' => 'Tiles for your product categories.',                     'defaults' => ['title' => 'Shop by category']],
        'featured'     => ['name' => 'Featured products',  'icon' => 'fa-star',            'unique' => true,  'description' => 'A row of the products you marked as featured.',          'defaults' => ['title' => 'Featured products', 'limit' => 8]],
        'sale'         => ['name' => 'On sale',            'icon' => 'fa-percent',         'unique' => true,  'description' => 'Products with a compare-at price (discounts).',          'defaults' => ['title' => 'On sale', 'limit' => 8]],
        'new'          => ['name' => 'New arrivals',       'icon' => 'fa-wand-sparkles',   'unique' => true,  'description' => 'The products you added most recently.',                  'defaults' => ['title' => 'New arrivals', 'limit' => 8]],
        'category'     => ['name' => 'Category products',  'icon' => 'fa-folder-open',     'unique' => false, 'description' => 'A row of products from one category you pick.',         'defaults' => ['title' => null, 'category_id' => null, 'limit' => 8]],
        'brands'       => ['name' => 'Shop by brand',      'icon' => 'fa-copyright',       'unique' => true,  'description' => 'Tiles for the brands of your products.',                 'defaults' => ['title' => 'Shop by brand']],
        'products'     => ['name' => 'More products',      'icon' => 'fa-table-cells',     'unique' => true,  'description' => 'A grid of your products with a link to the full shop page.', 'defaults' => ['title' => 'Just for you', 'limit' => 12]],
        'banner'       => ['name' => 'Promo banner',       'icon' => 'fa-rectangle-ad',    'unique' => false, 'description' => 'An image with a title, text and a button.',              'defaults' => ['title' => 'Big weekend sale', 'text' => 'Up to 30% off selected items.', 'button_text' => 'Shop now']],
        'features'     => ['name' => 'Why shop with us',   'icon' => 'fa-shield-halved',   'unique' => true,  'description' => 'Trust badges such as fast delivery and secure payment.', 'defaults' => ['title' => null]],
        'about'        => ['name' => 'About us',           'icon' => 'fa-store',           'unique' => true,  'description' => 'Your story from Store Setup, with an optional photo.',   'defaults' => ['title' => 'About us']],
        'testimonials' => ['name' => 'Customer reviews',   'icon' => 'fa-comment-dots',    'unique' => true,  'description' => 'What your customers say about you.',                     'defaults' => ['title' => 'What our customers say']],
        'faq'          => ['name' => 'FAQ',                'icon' => 'fa-circle-question', 'unique' => true,  'description' => 'Common questions and answers.',                          'defaults' => ['title' => 'Frequently asked questions', 'show' => 5]],
        'whatsapp'     => ['name' => 'WhatsApp order',     'icon' => 'fa-comments',        'unique' => true,  'description' => 'A call to action to order or ask on WhatsApp.',          'defaults' => ['title' => 'Prefer to order on WhatsApp?', 'text' => 'Send us a message and we will help you place your order.', 'button_text' => 'Chat on WhatsApp']],
        'contact'      => ['name' => 'Contact & location', 'icon' => 'fa-location-dot',    'unique' => true,  'description' => 'Phone, WhatsApp, email, address, hours and map link.',   'defaults' => ['title' => 'Visit or contact us']],
    ];

    /** Trust badges a new "Why shop with us" section starts with. */
    public const DEFAULT_FEATURES = [
        ['icon' => 'fa-truck-fast',  'title' => 'Fast delivery',  'text' => 'Delivered to your door.'],
        ['icon' => 'fa-lock',        'title' => 'Secure payment', 'text' => 'Pay safely online or on delivery.'],
        ['icon' => 'fa-rotate-left', 'title' => 'Easy returns',   'text' => 'Not happy? Tell us within 7 days.'],
        ['icon' => 'fa-headset',     'title' => 'Friendly help',  'text' => 'Call or WhatsApp us any time.'],
    ];

    /** Icons a store owner can pick for a trust badge. */
    public const FEATURE_ICONS = ['fa-truck-fast', 'fa-lock', 'fa-rotate-left', 'fa-headset', 'fa-gift', 'fa-leaf', 'fa-award', 'fa-tag', 'fa-clock', 'fa-box', 'fa-heart', 'fa-shield-halved', 'fa-credit-card', 'fa-star'];

    /** Policy pages: key => title. Linked from the footer and the menu once they have text. */
    public const PAGES = [
        'shipping' => 'Shipping & delivery',
        'returns'  => 'Returns & refunds',
        'privacy'  => 'Privacy policy',
        'terms'    => 'Terms & conditions',
    ];

    /** How many of their own pages (About warranty, Bulk orders...) a store can add besides the policy pages. */
    public const MAX_CUSTOM_PAGES = 10;

    /** Extra checkout fields: type => label shown in the desktop editor. */
    public const CHECKOUT_FIELD_TYPES = [
        'text'     => 'Short text',
        'textarea' => 'Long text',
        'number'   => 'Number',
        'date'     => 'Date',
        'select'   => 'Dropdown',
        'checkbox' => 'Tick box',
    ];

    /** How many extra fields a store can add to its checkout form. */
    public const MAX_CHECKOUT_FIELDS = 10;

    /** Social networks a store can link to (key = Font Awesome brand icon name). */
    public const SOCIALS = ['facebook', 'instagram', 'tiktok', 'youtube', 'x-twitter', 'linkedin', 'pinterest', 'telegram'];

    protected $table = 'ecom_stores';

    protected $fillable = [
        'business_id',
        'name',
        'slug',
        'tagline',
        'about',
        'logo_url',
        'banner_url',
        'theme_color',
        'template',
        'layout',
        'sections',
        'pages',
        'chatbot',
        'contact_page',
        'contact_email',
        'contact_phone',
        'whatsapp_number',
        'whatsapp_chat',
        'address',
        'business_hours',
        'map_url',
        'currency',
        'is_published',
        'cod_enabled',
        'bank_transfer_enabled',
        'bank_transfer_details',
        'shipping_flat_rate',
        'shop_town',
        'local_shipping_rate',
        'free_shipping_over',
        'min_order_amount',
        'checkout_fields',
        'custom_template',
        'custom_template_active',
        'announcement',
        'social_links',
        'seo_title',
        'seo_description',
    ];

    protected function casts(): array
    {
        return [
            'is_published'          => 'boolean',
            'cod_enabled'           => 'boolean',
            'bank_transfer_enabled' => 'boolean',
            'whatsapp_chat'         => 'boolean',
            'shipping_flat_rate'    => 'decimal:2',
            'local_shipping_rate'   => 'decimal:2',
            'free_shipping_over'    => 'decimal:2',
            'min_order_amount'      => 'decimal:2',
            'social_links'          => 'array',
            'layout'                => 'array',
            'sections'              => 'array',
            'pages'                 => 'array',
            'chatbot'               => 'array',
            'contact_page'          => 'array',
            'checkout_fields'       => 'array',
            'custom_template'       => 'array',
            'custom_template_active' => 'boolean',
        ];
    }

    /** Does the live website show the uploaded custom template instead of the built-in design? */
    public function usesCustomTemplate(): bool
    {
        return (bool) $this->custom_template_active && ! empty($this->custom_template['dir']);
    }

    /** The store's look key, falling back to classic for unknown values. */
    public function templateKey(): string
    {
        return isset(self::TEMPLATES[$this->template]) ? $this->template : 'classic';
    }

    /**
     * One valid variant per part: the saved layout, with missing or unknown
     * parts filled from the store's template preset.
     */
    public function resolvedLayout(): array
    {
        $saved  = is_array($this->layout) ? $this->layout : [];
        $preset = self::PRESETS[$this->templateKey()];
        $out    = [];
        foreach (self::SECTIONS as $part => $def) {
            $v          = $saved[$part] ?? null;
            $out[$part] = is_string($v) && isset($def['variants'][$v]) ? $v : ($preset[$part] ?? array_key_first($def['variants']));
        }

        return $out;
    }

    // ── Homepage sections ────────────────────────────────────────────────────

    /** The homepage a store starts with before it saves its own sections. */
    public static function defaultSections(): array
    {
        return array_map(fn ($type) => self::blankBlock($type), ['features', 'categories', 'featured', 'sale', 'brands', 'products', 'about', 'contact']);
    }

    /** A new section of the given type with its default settings. */
    public static function blankBlock(string $type): array
    {
        $block = ['type' => $type, 'on' => true] + self::BLOCKS[$type]['defaults'];
        if ($type === 'features') {
            $block['items'] = self::DEFAULT_FEATURES;
        } elseif (in_array($type, ['testimonials', 'faq'], true)) {
            $block['items'] = [];
        }

        return $block;
    }

    /**
     * Clean a list of homepage sections: known types only, unique types once,
     * known settings only (trimmed and length-limited). The full product list lives on its
     * own shop page (#shop), so every homepage section can be turned off or removed.
     */
    public static function normalizeSections(array $sections): array
    {
        $str  = fn ($v, int $max) => is_scalar($v) && trim((string) $v) !== '' ? mb_substr(trim((string) $v), 0, $max) : null;
        $url  = fn ($v) => is_string($v) && preg_match('#^https?://\S+$#i', trim($v)) ? mb_substr(trim($v), 0, 500) : null;
        $rows = fn ($v, int $max) => collect(is_array($v) ? array_values($v) : [])->filter(fn ($i) => is_array($i))->take($max);
        $out  = [];
        $seen = [];

        foreach (array_slice(array_values($sections), 0, 30) as $raw) {
            $type = is_array($raw) ? ($raw['type'] ?? null) : null;
            if (! is_string($type) || ! isset(self::BLOCKS[$type])) {
                continue;
            }
            if (self::BLOCKS[$type]['unique'] && isset($seen[$type])) {
                continue;
            }
            $seen[$type] = true;
            $def = self::BLOCKS[$type]['defaults'];

            $b = [
                'type'  => $type,
                'on'    => (bool) filter_var($raw['on'] ?? true, FILTER_VALIDATE_BOOLEAN),
                'title' => array_key_exists('title', $raw) ? $str($raw['title'], 120) : ($def['title'] ?? null),
            ];
            if (array_key_exists('limit', $def)) {
                $b['limit'] = max(2, min(24, (int) ($raw['limit'] ?? $def['limit'])));
            }
            if ($type === 'category') {
                $cid              = $raw['category_id'] ?? null;
                $b['category_id'] = is_numeric($cid) && (int) $cid > 0 ? (int) $cid : null;
            }
            if (in_array($type, ['banner', 'whatsapp'], true)) {
                $b['text'] = $str($raw['text'] ?? null, 1000);
            }
            if ($type === 'about') {
                // Rich text from the desktop editor (or plain text); cleaned with HTMLPurifier.
                $b['text'] = is_string($raw['text'] ?? null) ? RichText::forStorage(mb_substr($raw['text'], 0, 8000)) : null;
            }
            if (in_array($type, ['banner', 'whatsapp'], true)) {
                $b['button_text'] = $str($raw['button_text'] ?? null, 40);
            }
            if ($type === 'banner') {
                $b['button_link'] = $url($raw['button_link'] ?? null);
            }
            if (in_array($type, ['banner', 'about'], true)) {
                $b['image_url'] = $url($raw['image_url'] ?? null);
            }
            if ($type === 'features') {
                $b['items'] = $rows($raw['items'] ?? null, 6)->map(fn ($i) => [
                    'icon'  => in_array($i['icon'] ?? null, self::FEATURE_ICONS, true) ? $i['icon'] : 'fa-star',
                    'title' => $str($i['title'] ?? null, 60),
                    'text'  => $str($i['text'] ?? null, 160),
                ])->filter(fn ($i) => $i['title'])->values()->all();
            }
            if ($type === 'testimonials') {
                $b['items'] = $rows($raw['items'] ?? null, 12)->map(fn ($i) => [
                    'name'   => $str($i['name'] ?? null, 80),
                    'text'   => $str($i['text'] ?? null, 600),
                    'rating' => max(1, min(5, (int) ($i['rating'] ?? 5))),
                ])->filter(fn ($i) => $i['text'])->values()->all();
            }
            if ($type === 'faq') {
                $b['items'] = $rows($raw['items'] ?? null, 30)->map(fn ($i) => [
                    'q' => $str($i['q'] ?? null, 200),
                    'a' => $str($i['a'] ?? null, 2000),
                ])->filter(fn ($i) => $i['q'] && $i['a'])->values()->all();
                // How many questions the homepage shows; the FAQ page (#faq) always has all of them.
                $b['show'] = max(1, min(30, (int) ($raw['show'] ?? $def['show'])));
            }
            $out[] = $b;
        }

        return $out;
    }

    /** The store's homepage sections, cleaned; the default homepage when none are saved. */
    public function resolvedSections(): array
    {
        return self::normalizeSections(is_array($this->sections) ? $this->sections : self::defaultSections());
    }

    /**
     * Pages that have text, policy pages first, then the store's own pages:
     * key => ['title' => ..., 'body' => safe HTML, 'custom' => bool]. Shown at #page-{key}.
     */
    public function filledPages(): array
    {
        $saved = is_array($this->pages) ? $this->pages : [];

        $policy = collect(self::PAGES)
            ->filter(fn ($title, $k) => is_string($saved[$k] ?? null) && RichText::plainText($saved[$k]) !== '')
            ->map(fn ($title, $k) => ['title' => $title, 'body' => RichText::toHtml($saved[$k]), 'custom' => false]);

        $own = collect($this->customPages())
            ->filter(fn ($p) => RichText::plainText($p['body']) !== '')
            ->mapWithKeys(fn ($p) => [$p['id'] => ['title' => $p['title'], 'body' => RichText::toHtml($p['body']), 'custom' => true]]);

        return $policy->union($own)->all();
    }

    /** The store's own pages as saved (cleaned): list of ['id', 'title', 'body']. */
    public function customPages(): array
    {
        return self::normalizeCustomPages(is_array($this->pages) ? ($this->pages['custom'] ?? []) : []);
    }

    /**
     * Clean a list of the store's own pages: a title is required, at most MAX_CUSTOM_PAGES,
     * body stored as cleaned rich text, and each gets a unique URL id (kept when still valid,
     * otherwise made from the title) that never clashes with a policy page.
     */
    public static function normalizeCustomPages(mixed $list): array
    {
        $out   = [];
        $taken = array_flip(array_keys(self::PAGES));
        foreach (is_array($list) ? array_values($list) : [] as $raw) {
            if (! is_array($raw) || count($out) >= self::MAX_CUSTOM_PAGES) {
                continue;
            }
            $title = is_scalar($raw['title'] ?? null) ? mb_substr(trim((string) $raw['title']), 0, 80) : '';
            if ($title === '') {
                continue;
            }
            $id = is_string($raw['id'] ?? null) && preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $raw['id']) ? substr($raw['id'], 0, 60) : '';
            if ($id === '' || isset($taken[$id])) {
                $base = substr(\Illuminate\Support\Str::slug($title), 0, 50) ?: 'page';
                $id   = $base;
                for ($n = 2; isset($taken[$id]); $n++) {
                    $id = $base . '-' . $n;
                }
            }
            $taken[$id] = true;
            $out[]      = ['id' => $id, 'title' => $title, 'body' => RichText::forStorage(is_string($raw['body'] ?? null) ? $raw['body'] : '') ?? ''];
        }

        return $out;
    }

    /** The store's chat box settings, cleaned, with defaults for anything not saved. */
    public function resolvedChatbot(): array
    {
        return self::normalizeChatbot(is_array($this->chatbot) ? $this->chatbot : []);
    }

    /**
     * What the chat box script (partials/chat-script) answers from: the owner's questions, the
     * FAQ section's items and the Store Setup contact details. Used by the built-in design and by
     * the chat box added to a custom template.
     */
    public function chatClientConfig(array $chat, array $faqItems): array
    {
        $wa = $this->whatsappLink('Hi ' . $this->name . '!');

        return [
            'name'        => $chat['name'] ?: $this->name,
            'welcome'     => $chat['welcome'],
            'greeting'    => $chat['greeting'],
            'teaser'      => $chat['teaser'],
            'showContact' => $chat['show_contact'],
            'smart'       => $chat['smart'],
            'products'    => $chat['products'],
            'fallback'    => $chat['fallback'],
            'questions'   => $chat['questions'],
            'faq'         => $chat['use_faq'] ? array_values($faqItems) : [],
            'contact'     => [
                'phone'   => $this->contact_phone,
                'tel'     => $this->contact_phone ? preg_replace('/[^0-9+]/', '', (string) $this->contact_phone) : null,
                'wa'      => $wa,
                'waNo'    => $this->whatsapp_number,
                'email'   => $this->contact_email,
                'address' => $this->address,
                'hours'   => $this->business_hours,
                'map'     => $this->map_url,
            ],
        ];
    }

    /**
     * Clean chat box settings: known keys only, texts trimmed and length-limited, switches as
     * booleans, and suggested questions that have both a question and an answer.
     */
    public static function normalizeChatbot(array $raw): array
    {
        $d    = self::CHAT_DEFAULTS;
        $str  = fn ($v, int $max) => is_scalar($v) && trim((string) $v) !== '' ? mb_substr(trim((string) $v), 0, $max) : null;
        $bool = fn ($k) => array_key_exists($k, $raw) ? (bool) filter_var($raw[$k], FILTER_VALIDATE_BOOLEAN) : $d[$k];

        $avatar = $raw['avatar'] ?? $d['avatar'];
        $hexOrNull = fn ($v) => is_string($v) && preg_match('/^#[0-9a-fA-F]{6}$/', $v) ? strtolower($v) : null;

        return [
            'name'         => array_key_exists('name', $raw) ? $str($raw['name'], 60) : $d['name'],
            'avatar'       => $avatar === 'logo' || in_array($avatar, self::CHAT_ICONS, true) ? $avatar : $d['avatar'],
            'welcome'      => array_key_exists('welcome', $raw) ? $str($raw['welcome'], 400) : $d['welcome'],
            'greeting'     => $bool('greeting'),
            'teaser'       => $bool('teaser'),
            'show_contact' => $bool('show_contact'),
            'smart'        => $bool('smart'),
            'products'     => $bool('products'),
            'use_faq'      => $bool('use_faq'),
            'position'     => ($raw['position'] ?? null) === 'left' ? 'left' : 'right',
            'button_text'  => array_key_exists('button_text', $raw) ? $str($raw['button_text'], 30) : $d['button_text'],
            'icon'         => in_array($raw['icon'] ?? null, self::CHAT_BUTTON_ICONS, true) ? $raw['icon'] : $d['icon'],
            'button_size'  => in_array($raw['button_size'] ?? null, self::CHAT_SIZES, true) ? $raw['button_size'] : $d['button_size'],
            'button_shape' => in_array($raw['button_shape'] ?? null, self::CHAT_SHAPES, true) ? $raw['button_shape'] : $d['button_shape'],
            'window_size'  => in_array($raw['window_size'] ?? null, self::CHAT_SIZES, true) ? $raw['window_size'] : $d['window_size'],
            'window_shape' => in_array($raw['window_shape'] ?? null, self::CHAT_SHAPES, true) ? $raw['window_shape'] : $d['window_shape'],
            'color'        => $hexOrNull($raw['color'] ?? null),
            'icon_color'   => $hexOrNull($raw['icon_color'] ?? null),
            'fallback'     => $str($raw['fallback'] ?? null, 400) ?? $d['fallback'],
            'questions'    => collect(is_array($raw['questions'] ?? null) ? array_values($raw['questions']) : [])
                ->filter(fn ($i) => is_array($i))
                ->map(fn ($i) => ['q' => $str($i['q'] ?? null, 150), 'a' => $str($i['a'] ?? null, 1500)])
                ->filter(fn ($i) => $i['q'] && $i['a'])
                ->take(self::MAX_CHAT_QUESTIONS)->values()->all(),
        ];
    }

    // ── Contact page (Website Design → Contact page) ─────────────────────────

    /** The store's contact page settings, cleaned, with defaults for anything not saved. */
    public function resolvedContactPage(): array
    {
        return self::normalizeContactPage(is_array($this->contact_page) ? $this->contact_page : []);
    }

    /**
     * Clean contact page settings: known keys only, texts trimmed and length-limited, switches as
     * booleans, branches that have a name or an address, and a contact form that always has at
     * least one field (the default form when none are left).
     */
    public static function normalizeContactPage(array $raw): array
    {
        $d    = self::CONTACT_DEFAULTS;
        $str  = fn ($v, int $max) => is_scalar($v) && trim((string) $v) !== '' ? mb_substr(trim((string) $v), 0, $max) : null;
        $bool = fn ($k) => array_key_exists($k, $raw) ? (bool) filter_var($raw[$k], FILTER_VALIDATE_BOOLEAN) : $d[$k];
        $text = fn ($k, int $max) => array_key_exists($k, $raw) ? $str($raw[$k], $max) : $d[$k];

        $branches = collect(is_array($raw['branches'] ?? null) ? array_values($raw['branches']) : [])
            ->filter(fn ($b) => is_array($b))
            ->map(fn ($b) => [
                'name'    => $str($b['name'] ?? null, 120),
                'address' => $str($b['address'] ?? null, 300),
                'phone'   => $str($b['phone'] ?? null, 40),
                'email'   => $str($b['email'] ?? null, 150),
                'hours'   => $str($b['hours'] ?? null, 255),
                'map'     => self::cleanMap($b['map'] ?? null),
            ])
            ->filter(fn ($b) => $b['name'] || $b['address'])
            ->take(self::MAX_BRANCHES)->values()->all();

        return [
            'heading'      => $text('heading', 120),
            'intro'        => $text('intro', 600),
            'show_details' => $bool('show_details'),
            'show_map'     => $bool('show_map'),
            'map'          => self::cleanMap($raw['map'] ?? null),
            'branches'     => $branches,
            'form_on'      => $bool('form_on'),
            'form_title'   => $text('form_title', 120),
            'form_intro'   => $text('form_intro', 400),
            'branch_field' => $bool('branch_field'),
            'submit_text'  => $str($raw['submit_text'] ?? null, 40) ?? $d['submit_text'],
            'success'      => $str($raw['success'] ?? null, 400) ?? $d['success'],
            'fields'       => self::normalizeContactFields($raw['fields'] ?? null) ?: self::DEFAULT_CONTACT_FIELDS,
        ];
    }

    /**
     * Clean the contact form fields: known types only, a label is required, a dropdown needs
     * options, at most MAX_CONTACT_FIELDS. Keys are kept when still valid, otherwise made from the label.
     *
     * @return array<int, array{key:string, label:string, type:string, required:bool, options:string[], placeholder:?string, width:string}>
     */
    public static function normalizeContactFields(mixed $list): array
    {
        $out   = [];
        $taken = [];
        foreach (is_array($list) ? array_values($list) : [] as $raw) {
            if (! is_array($raw) || count($out) >= self::MAX_CONTACT_FIELDS) {
                continue;
            }
            $label = is_scalar($raw['label'] ?? null) ? mb_substr(trim((string) $raw['label']), 0, 80) : '';
            $type  = $raw['type'] ?? 'text';
            if ($label === '' || ! is_string($type) || ! isset(self::CONTACT_FIELD_TYPES[$type])) {
                continue;
            }
            $options = [];
            if ($type === 'select') {
                $options = collect(is_array($raw['options'] ?? null) ? $raw['options'] : [])
                    ->filter(fn ($o) => is_scalar($o))
                    ->map(fn ($o) => mb_substr(trim((string) $o), 0, 80))
                    ->filter(fn ($o) => $o !== '')
                    ->unique()->take(30)->values()->all();
                if (! $options) {
                    continue;
                }
            }
            $key = is_string($raw['key'] ?? null) && preg_match('/^[a-z0-9]+(?:_[a-z0-9]+)*$/', $raw['key']) ? substr($raw['key'], 0, 40) : '';
            if ($key === '' || isset($taken[$key])) {
                $base = substr(\Illuminate\Support\Str::slug($label, '_'), 0, 34) ?: 'field';
                $key  = $base;
                for ($n = 2; isset($taken[$key]); $n++) {
                    $key = $base . '_' . $n;
                }
            }
            $taken[$key] = true;
            $placeholder = is_scalar($raw['placeholder'] ?? null) ? mb_substr(trim((string) $raw['placeholder']), 0, 150) : '';
            $out[]       = [
                'key'         => $key,
                'label'       => $label,
                'type'        => $type,
                'required'    => (bool) filter_var($raw['required'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'options'     => $options,
                'placeholder' => $placeholder !== '' && $type !== 'checkbox' ? $placeholder : null,
                // Long text and tick boxes look best full width; others can share a row.
                'width'       => ($raw['width'] ?? null) === 'half' ? 'half' : 'full',
            ];
        }

        return $out;
    }

    /**
     * What to show on a map: a Google Maps embed link (taken from pasted embed code or an embed
     * link), or a place / address to search. A normal Google Maps link becomes its coordinates or
     * place name. Short share links (maps.app.goo.gl) cannot be shown on a page and are dropped.
     */
    public static function cleanMap(mixed $v): ?string
    {
        if (! is_string($v) || trim($v) === '') {
            return null;
        }
        $v = trim($v);
        if (preg_match('/<iframe[^>]*\ssrc\s*=\s*["\']([^"\']+)["\']/i', $v, $m)) {
            $v = html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5);
        }
        if (preg_match('#^https://(?:www\.|maps\.)?google\.[a-z.]{2,8}/maps/embed\?[^\s"\'<>]+$#i', $v)) {
            return mb_substr($v, 0, 2000);
        }
        if (preg_match('#^https?://#i', $v)) {
            if (preg_match('/@(-?\d{1,3}\.\d+),(-?\d{1,3}\.\d+)/', $v, $m)) {
                return $m[1] . ',' . $m[2];
            }
            if (preg_match('#/maps/place/([^/?@]+)#', $v, $m)) {
                return mb_substr(trim(urldecode(str_replace('+', ' ', $m[1]))), 0, 300) ?: null;
            }
            parse_str((string) parse_url($v, PHP_URL_QUERY), $q);
            $query = $q['q'] ?? $q['query'] ?? null;

            return is_string($query) && trim($query) !== '' ? mb_substr(trim($query), 0, 300) : null;
        }

        return mb_substr(strip_tags($v), 0, 300) ?: null;
    }

    /** The iframe address for a cleaned map value (see cleanMap), or null. Works without an API key. */
    public static function mapSrc(?string $map): ?string
    {
        if (! $map) {
            return null;
        }

        return str_starts_with($map, 'https://') ? $map : 'https://maps.google.com/maps?q=' . rawurlencode($map) . '&z=15&output=embed';
    }

    /** Link that opens a cleaned map value (or an address) in Google Maps. */
    public static function mapLink(?string $map): ?string
    {
        if (! $map) {
            return null;
        }

        return str_starts_with($map, 'https://') ? null : 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($map);
    }

    /** Text colour that reads on a background colour: white, or near-black when the colour is light. */
    public static function readableOn(string $hex): string
    {
        $hex = str_pad(substr(ltrim($hex, '#'), 0, 6), 6, '0');
        $lin = fn ($c) => ($c /= 255) <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        [$r, $g, $b] = array_map(fn ($h) => $lin(ctype_xdigit($h) ? hexdec($h) : 0), str_split($hex, 2));

        return 1.05 / (0.2126 * $r + 0.7152 * $g + 0.0722 * $b + 0.05) >= 2.3 ? '#fff' : '#111827';
    }

    /** The store's extra checkout fields, cleaned. */
    public function checkoutFields(): array
    {
        return self::normalizeCheckoutFields($this->checkout_fields);
    }

    /**
     * Clean a list of extra checkout fields: known types only, a label is required,
     * a dropdown needs at least one option, at most MAX_CHECKOUT_FIELDS. Each field
     * keeps its key when still valid (so answers stay linked after a rename),
     * otherwise one is made from the label.
     *
     * @return array<int, array{key:string, label:string, type:string, required:bool, options:string[], placeholder:?string}>
     */
    public static function normalizeCheckoutFields(mixed $list): array
    {
        $out   = [];
        $taken = [];
        foreach (is_array($list) ? array_values($list) : [] as $raw) {
            if (! is_array($raw) || count($out) >= self::MAX_CHECKOUT_FIELDS) {
                continue;
            }
            $label = is_scalar($raw['label'] ?? null) ? mb_substr(trim((string) $raw['label']), 0, 80) : '';
            $type  = $raw['type'] ?? 'text';
            if ($label === '' || ! is_string($type) || ! isset(self::CHECKOUT_FIELD_TYPES[$type])) {
                continue;
            }
            $options = [];
            if ($type === 'select') {
                $options = collect(is_array($raw['options'] ?? null) ? $raw['options'] : [])
                    ->filter(fn ($o) => is_scalar($o))
                    ->map(fn ($o) => mb_substr(trim((string) $o), 0, 80))
                    ->filter(fn ($o) => $o !== '')
                    ->unique()->take(30)->values()->all();
                if (! $options) {
                    continue;
                }
            }
            $key = is_string($raw['key'] ?? null) && preg_match('/^[a-z0-9]+(?:_[a-z0-9]+)*$/', $raw['key']) ? substr($raw['key'], 0, 40) : '';
            if ($key === '' || isset($taken[$key])) {
                $base = substr(\Illuminate\Support\Str::slug($label, '_'), 0, 34) ?: 'field';
                $key  = $base;
                for ($n = 2; isset($taken[$key]); $n++) {
                    $key = $base . '_' . $n;
                }
            }
            $taken[$key] = true;
            $placeholder = is_scalar($raw['placeholder'] ?? null) ? mb_substr(trim((string) $raw['placeholder']), 0, 150) : '';
            $out[]       = [
                'key'         => $key,
                'label'       => $label,
                'type'        => $type,
                'required'    => (bool) filter_var($raw['required'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'options'     => $options,
                'placeholder' => $placeholder !== '' && $type !== 'checkbox' ? $placeholder : null,
            ];
        }

        return $out;
    }

    /** Social links of known networks that have a URL: network => url. */
    public function socialLinks(): array
    {
        return collect(self::SOCIALS)
            ->mapWithKeys(fn ($net) => [$net => $this->social_links[$net] ?? null])
            ->filter(fn ($link) => is_string($link) && $link !== '')
            ->all();
    }

    /** wa.me link for the store's WhatsApp number (digits only, with country code), or null. */
    public function whatsappLink(?string $text = null): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $this->whatsapp_number);
        if (strlen($digits) < 7) {
            return null;
        }

        return 'https://wa.me/' . $digits . ($text ? '?text=' . rawurlencode($text) : '');
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function publicUrl(): string
    {
        return route('ecommerce.storefront', ['slug' => $this->slug]);
    }

    /**
     * Shipping fee for a cart subtotal and the customer's town: the local rate when
     * the town is one of the shop's towns, otherwise the island-wide rate. The
     * free-shipping threshold applies to both.
     */
    public function shippingFor(float $subtotal, ?string $town = null): float
    {
        $threshold = $this->free_shipping_over !== null ? (float) $this->free_shipping_over : null;
        if ($threshold !== null && $threshold > 0 && $subtotal >= $threshold) {
            return 0.0;
        }

        return $this->isLocalTown($town) ? (float) $this->local_shipping_rate : (float) $this->shipping_flat_rate;
    }

    /** The shop's towns (from the comma separated shop_town), trimmed, without blanks. */
    public function shopTowns(): array
    {
        return collect(explode(',', (string) $this->shop_town))
            ->map(fn ($t) => trim($t))
            ->filter(fn ($t) => $t !== '')
            ->values()
            ->all();
    }

    /** Is this town one of the shop's towns? Case, spaces and punctuation are ignored. */
    public function isLocalTown(?string $town): bool
    {
        $key = self::townKey($town);
        if ($key === '') {
            return false;
        }

        return collect($this->shopTowns())->contains(fn ($t) => self::townKey($t) === $key);
    }

    /** Comparable form of a town name: lowercase letters and digits only. Mirrored in storefront.blade.php. */
    public static function townKey(?string $town): string
    {
        return preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower((string) $town));
    }
}
