<?php

namespace Modules\Business\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Modules\Business\Models\Business;
use Modules\Business\Models\BusinessPublicPage;
use Modules\Product\Models\Product;
use Modules\Product\Models\ProductDiscount;
use Modules\Product\Models\SaleCampaign;

/**
 * The business's public single-page profile: settings, the products /
 * discounts / campaigns / banners it shows, and the data the public page renders.
 */
class BusinessPublicPageService
{
    /** The business's page, created on first access with defaults from the business (unpublished). */
    public function forBusiness(Business $business): BusinessPublicPage
    {
        $page = BusinessPublicPage::where('business_id', $business->id)->first();
        if ($page) {
            return $page;
        }

        $logo = (string) ($business->getSetting('business.logo_url', '') ?: '') ?: $business->logoUrl();

        return BusinessPublicPage::create([
            'business_id'  => $business->id,
            'slug'         => $this->uniqueSlug((string) $business->name),
            'title'        => Str::limit((string) $business->name, 150, ''),
            'tagline'      => $business->short_description ? Str::limit((string) $business->short_description, 200, '') : null,
            'about'        => $business->description ?: null,
            'logo_url'     => $logo ?: null,
            'address'      => (string) ($business->getSetting('pos.receipt_address', '') ?: '') ?: null,
            'sections'     => collect(array_keys(BusinessPublicPage::SECTIONS))->map(fn ($k) => ['key' => $k, 'visible' => true])->all(),
            'is_published' => false,
        ]);
    }

    public function update(BusinessPublicPage $page, array $data): BusinessPublicPage
    {
        if (array_key_exists('slug', $data)) {
            $data['slug'] = $this->uniqueSlug((string) $data['slug'], $page->id);
        }
        if (array_key_exists('sections', $data)) {
            $page->sections = $data['sections'];
            $data['sections'] = $page->orderedSections();
        }
        if (array_key_exists('layout', $data)) {
            $template       = $data['template'] ?? $page->templateKey();
            $data['layout'] = $data['layout'] === null ? null : BusinessPublicPage::cleanLayout((array) $data['layout'], $template);
        }
        if (array_key_exists('product_ids', $data)) {
            $data['product_ids'] = $this->validProductIds($page->business_id, (array) $data['product_ids']);
        }
        if (array_key_exists('discount_ids', $data) && $data['discount_ids'] !== null) {
            $data['discount_ids'] = ProductDiscount::where('business_id', $page->business_id)
                ->whereIn('id', $data['discount_ids'])->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
        }
        if (array_key_exists('campaign_ids', $data) && $data['campaign_ids'] !== null) {
            $data['campaign_ids'] = SaleCampaign::where('business_id', $page->business_id)
                ->whereIn('id', $data['campaign_ids'])->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
        }
        if (array_key_exists('banners', $data)) {
            $data['banners'] = $this->cleanBanners((array) $data['banners']);
        }
        foreach (BusinessPublicPage::RICH_TEXT_FIELDS as $field) {
            if (array_key_exists($field, $data)) {
                $data[$field] = $this->richHtml($data[$field]);
            }
        }
        if (array_key_exists('social_links', $data)) {
            $data['social_links'] = array_filter((array) $data['social_links'], fn ($v) => filled($v));
        }
        if (! empty($data['is_published']) && ! $page->published_at) {
            $data['published_at'] = now();
        }

        $page->fill($data)->save();

        return $page->fresh();
    }

    public function uniqueSlug(string $source, ?int $ignoreId = null): string
    {
        $base = Str::limit(Str::slug($source) ?: 'business', 70, '');
        $slug = $base;
        $n    = 2;

        while ($this->isReservedSlug($slug)
            || BusinessPublicPage::where('slug', $slug)->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))->exists()) {
            $slug = $base . '-' . $n++;
        }

        return $slug;
    }

    /**
     * Pages live at the site root (/{slug}), so a slug equal to the first path segment
     * of any app route (login, business, api, shop, ...) would be shadowed by that route.
     */
    public function isReservedSlug(string $slug): bool
    {
        static $reserved = null;

        if ($reserved === null) {
            $reserved = ['p', 'admin', 'storage', 'assets', 'build', 'vendor', 'public'];
            foreach (app('router')->getRoutes() as $route) {
                $first = strtolower(explode('/', trim($route->uri(), '/'))[0] ?? '');
                if ($first !== '' && ! str_starts_with($first, '{')) {
                    $reserved[] = $first;
                }
            }
            $reserved = array_flip(array_unique($reserved));
        }

        return isset($reserved[strtolower($slug)]);
    }

    /** Signed link that shows the page even while it is unpublished (desktop preview). */
    public function previewUrl(BusinessPublicPage $page): string
    {
        return URL::temporarySignedRoute('business.public-page.preview', now()->addHours(6), ['slug' => $page->slug]);
    }

    // ── Products ─────────────────────────────────────────────────────────────

    /** Active main / single products (not variant rows) for the "Add products" picker. */
    public function productOptions(Business $business, string $search = '', int $limit = 40): Collection
    {
        return Product::query()
            ->where('business_id', $business->id)
            ->where('is_active', true)
            ->whereNull('parent_product_id')
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('name', 'like', "%{$search}%")
                ->orWhere('sku', 'like', "%{$search}%")))
            ->with('imageFile')
            ->orderBy('name')
            ->limit($limit)
            ->get()
            ->map(fn (Product $p) => $this->fmtProduct($p));
    }

    /** The picked products in the saved order (inactive / deleted ones drop out). */
    public function selectedProducts(BusinessPublicPage $page): Collection
    {
        $ids = array_values(array_map('intval', (array) ($page->product_ids ?? [])));
        if (! $ids) {
            return collect();
        }

        $products = Product::where('business_id', $page->business_id)
            ->whereIn('id', $ids)
            ->where('is_active', true)
            ->with('imageFile')
            ->get()
            ->keyBy('id');

        $discounts = $this->currentDiscountQuery($page->business_id)
            ->whereIn('product_id', $ids)
            ->whereNull('product_selling_unit_id')
            ->with('product')
            ->get()
            ->groupBy('product_id');

        return collect($ids)
            ->filter(fn ($id) => $products->has($id))
            ->map(function ($id) use ($products, $discounts) {
                $row  = $this->fmtProduct($products[$id]);
                $best = $discounts->get($id)?->sortBy(fn ($d) => $d->finalPrice())->first();
                if ($best) {
                    $row['sale_price'] = $best->finalPrice();
                    $row['discount_label'] = $this->discountLabel($best->discount_type, (float) $best->discount_value);
                }

                return $row;
            })
            ->values();
    }

    private function validProductIds(int $businessId, array $ids): array
    {
        $ids   = array_values(array_unique(array_map('intval', $ids)));
        $valid = Product::where('business_id', $businessId)->whereIn('id', $ids)->pluck('id')->map(fn ($id) => (int) $id)->all();

        return array_slice(array_values(array_intersect($ids, $valid)), 0, BusinessPublicPage::MAX_PRODUCTS);
    }

    private function fmtProduct(Product $p): array
    {
        return [
            'id'             => $p->id,
            'name'           => $p->name,
            'sku'            => $p->sku,
            'description'    => $p->description ? Str::limit(strip_tags((string) $p->description), 160) : null,
            'price'          => (float) $p->unit_price,
            'sale_price'     => null,
            'discount_label' => null,
            'image_url'      => $p->imageUrl(),
            'in_stock'       => (float) $p->stock_quantity > 0,
            'has_variants'   => (bool) $p->has_variants,
        ];
    }

    // ── Discounts ────────────────────────────────────────────────────────────

    private function currentDiscountQuery(int $businessId)
    {
        $today = Carbon::today();

        return ProductDiscount::where('business_id', $businessId)
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', $today))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', $today))
            ->whereHas('product', fn ($q) => $q->where('is_active', true));
    }

    /** Every discount running today, flagged with whether the page shows it. */
    public function discounts(BusinessPublicPage $page): Collection
    {
        $chosen = $page->discount_ids;

        return $this->currentDiscountQuery($page->business_id)
            ->with(['product.imageFile', 'sellingUnit'])
            ->orderByDesc('id')
            ->get()
            ->map(fn (ProductDiscount $d) => $this->fmtDiscount($d) + [
                'visible' => $chosen === null || in_array($d->id, array_map('intval', $chosen), true),
            ])
            ->values();
    }

    private function fmtDiscount(ProductDiscount $d): array
    {
        $unit = $d->sellingUnit?->label ?? null;

        return [
            'id'          => $d->id,
            'name'        => $d->name,
            'product_id'  => $d->product_id,
            'product'     => trim(($d->product?->name ?? '') . ($unit ? " ({$unit})" : '')),
            'image_url'   => $d->product?->imageUrl(),
            'price'       => $d->originalPrice(),
            'sale_price'  => $d->finalPrice(),
            'label'       => $this->discountLabel($d->discount_type, (float) $d->discount_value),
            'ends_at'     => $d->ends_at?->toDateString(),
        ];
    }

    // ── Sale campaigns ───────────────────────────────────────────────────────

    /** Campaigns running today, flagged with whether the page shows them. */
    public function campaigns(BusinessPublicPage $page): Collection
    {
        $chosen = $page->campaign_ids;

        return SaleCampaign::where('business_id', $page->business_id)
            ->where('is_active', true)
            ->with(['imageFile', 'items.product.imageFile', 'items.sellingUnit'])
            ->orderByDesc('id')
            ->get()
            ->filter(fn (SaleCampaign $c) => $c->isCurrentlyActive())
            ->map(fn (SaleCampaign $c) => $this->fmtCampaign($c) + [
                'visible' => $chosen === null || in_array($c->id, array_map('intval', $chosen), true),
            ])
            ->values();
    }

    private function fmtCampaign(SaleCampaign $c): array
    {
        $items = $c->mode === 'individual'
            ? $c->items->filter(fn ($i) => $i->product && $i->product->is_active)->take(12)->map(function ($i) {
                $price = (float) $i->product->unit_price;
                if ($i->sellingUnit) {
                    $price = (float) $i->sellingUnit->displaySellingPrice($price);
                }

                return [
                    'product_id' => $i->product_id,
                    'name'       => $i->product->name . ($i->sellingUnit?->label ? " ({$i->sellingUnit->label})" : ''),
                    'image_url'  => $i->product->imageUrl(),
                    'price'      => $price,
                    'sale_price' => $this->applyDiscount($price, $i->discount_type, (float) $i->discount_value),
                    'label'      => $this->discountLabel($i->discount_type, (float) $i->discount_value),
                ];
            })->values()->all()
            : [];

        return [
            'id'          => $c->id,
            'name'        => $c->name,
            'description' => $c->description,
            'image_url'   => $c->imageUrl(),
            'mode'        => $c->mode,
            'label'       => $c->mode === 'storewide' ? $this->discountLabel($c->discount_type, (float) $c->discount_value) : null,
            'ends_at'     => $c->is_long_term ? null : $c->ends_at?->toDateString(),
            'items'       => $items,
            'item_count'  => $c->mode === 'individual' ? $c->items->count() : null,
        ];
    }

    private function applyDiscount(float $price, ?string $type, float $value): float
    {
        $off = $type === 'percentage' ? round($price * $value / 100, 2) : min($value, $price);

        return max(0, round($price - $off, 2));
    }

    private function discountLabel(?string $type, float $value): string
    {
        if ($value <= 0) {
            return '';
        }

        return $type === 'percentage'
            ? rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.') . '% OFF'
            : number_format($value, 2) . ' OFF';
    }

    // ── Banners ──────────────────────────────────────────────────────────────

    private function cleanBanners(array $rows): array
    {
        $out = [];
        foreach (array_slice($rows, 0, BusinessPublicPage::MAX_BANNERS) as $b) {
            // Banners are uploaded pictures only - a row without an image is dropped.
            if (! is_array($b) || ! filled($b['image_url'] ?? null)) {
                continue;
            }
            $out[] = [
                'id'          => preg_match('/^[A-Za-z0-9]{6,20}$/', (string) ($b['id'] ?? '')) ? $b['id'] : Str::random(10),
                'image_url'   => (string) $b['image_url'],
                'button_link' => filled($b['button_link'] ?? null) ? (string) $b['button_link'] : null,
                'starts_at'   => $b['starts_at'] ?? null,
                'ends_at'     => $b['ends_at'] ?? null,
                'is_active'   => (bool) ($b['is_active'] ?? true),
            ];
        }

        return $out;
    }

    /** Banners switched on and inside their date window today. */
    public function liveBanners(BusinessPublicPage $page): array
    {
        $today = Carbon::today()->toDateString();

        return array_values(array_filter((array) ($page->banners ?? []), fn ($b) => ! empty($b['is_active'])
            && ! empty($b['image_url'])
            && (empty($b['starts_at']) || $b['starts_at'] <= $today)
            && (empty($b['ends_at']) || $b['ends_at'] >= $today)));
    }

    // ── Location ─────────────────────────────────────────────────────────────

    /**
     * An embeddable Google Maps URL from whatever the owner pasted: an embed link,
     * a link with @lat,lng / !3d!4d / q= / ll=, or the address as a fallback.
     * Short share links (maps.app.goo.gl) can't be read, so those fall back to the address.
     */
    public function mapEmbedUrl(BusinessPublicPage $page): ?string
    {
        $url = trim((string) $page->map_url);

        if ($url !== '' && preg_match('#^https://(www\.)?google\.[a-z.]+/maps/embed\?#i', $url)) {
            return $url;
        }

        $query = null;
        if ($url !== '') {
            if (preg_match('/!3d(-?\d+(?:\.\d+)?)!4d(-?\d+(?:\.\d+)?)/', $url, $m)
                || preg_match('/@(-?\d+(?:\.\d+)?),(-?\d+(?:\.\d+)?)/', $url, $m)) {
                $query = $m[1] . ',' . $m[2];
            } else {
                parse_str((string) parse_url($url, PHP_URL_QUERY), $qs);
                $query = $qs['q'] ?? $qs['query'] ?? $qs['ll'] ?? $qs['destination'] ?? null;
                if (! $query && preg_match('#/maps/place/([^/@]+)#', $url, $m)) {
                    $query = urldecode(str_replace('+', ' ', $m[1]));
                }
            }
        }

        $query = $query ?: ($page->address ?: null);

        return $query ? 'https://maps.google.com/maps?q=' . rawurlencode((string) $query) . '&z=16&output=embed' : null;
    }

    /** Link that opens the location in Google Maps (the pasted link, or a search for the address). */
    public function mapOpenUrl(BusinessPublicPage $page): ?string
    {
        if (filled($page->map_url)) {
            return $page->map_url;
        }

        return $page->address ? 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($page->address) : null;
    }

    // ── Rich text (About us, opening hours) ──────────────────────────────────

    /**
     * Safe HTML for a rich text field: only basic formatting (bold, italic, underline,
     * headings, lists, links) survives. Plain text saved before the editor existed is
     * escaped and its line breaks kept. Returns null when there is no visible text.
     */
    public function richHtml(?string $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        if (! preg_match('#</?(p|br|b|strong|i|em|u|s|strike|del|h[1-6]|ul|ol|li|blockquote|a|div|span)\b[^>]*>#i', $value)) {
            $value = collect(preg_split("/\R{2,}/", str_replace("\r", '', $value)))
                ->filter(fn ($para) => trim($para) !== '')
                ->map(fn ($para) => '<p>' . str_replace("\n", '<br>', e(trim($para))) . '</p>')
                ->implode('');
        }

        $html = trim($this->purifier()->purify($value));

        return $this->plainText($html) === '' ? null : $html;
    }

    /** Readable plain text of a rich text field (meta descriptions, length checks). */
    public function plainText(?string $html): string
    {
        $text = preg_replace('#<(br|/p|/li|/h[1-6]|/blockquote)\b[^>]*>#i', ' ', (string) $html);
        $text = html_entity_decode(strip_tags((string) $text), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace('/\s+/u', ' ', $text));
    }

    private function purifier(): \HTMLPurifier
    {
        static $purifier = null;

        if ($purifier === null) {
            $config = \HTMLPurifier_Config::createDefault();
            $config->set('Cache.DefinitionImpl', null);
            $config->set('HTML.Allowed', 'p,br,b,strong,i,em,u,s,strike,h3,h4,ul,ol,li,blockquote,a[href]');
            $config->set('URI.AllowedSchemes', ['http' => true, 'https' => true, 'mailto' => true, 'tel' => true]);
            $config->set('HTML.TargetBlank', true);
            $config->set('HTML.Nofollow', true);
            $config->set('AutoFormat.RemoveEmpty', true);
            $purifier = new \HTMLPurifier($config);
        }

        return $purifier;
    }

    // ── Public page data ─────────────────────────────────────────────────────

    public function currency(Business $business): array
    {
        $pos = strtolower((string) ($business->getSetting('business.currency_position', 'after') ?: 'after'));

        return [
            'code'     => (string) ($business->getSetting('business.currency', '') ?: ''),
            'position' => $pos === 'before' ? 'before' : 'after',
        ];
    }

    /** Parts whose previews show the top of the page / the product grid / the footer. */
    public const PREVIEW_PARTS = ['header', 'hero', 'card', 'footer', 'page'];

    /**
     * The page rendered once per design (template key => HTML) with unsaved overrides applied
     * to an in-memory copy. Each design shows its own parts with the owner's part options.
     * Thumbnail mode leaves out the map, scripts and floating buttons.
     */
    public function templatePreviews(BusinessPublicPage $page, array $overrides = []): array
    {
        $layoutIn = $overrides['layout'] ?? (array) ($page->layout ?? []);
        $options  = array_diff_key((array) $layoutIn, BusinessPublicPage::PARTS);
        $data     = $this->thumbData($this->previewCopy($page, $overrides));

        $out = [];
        foreach (array_keys(BusinessPublicPage::TEMPLATES) as $key) {
            $out[$key] = $this->renderThumb($data, $key, BusinessPublicPage::cleanLayout($options, $key));
        }

        return $out;
    }

    /**
     * One part rendered in every variant (variant key => HTML), or the whole page once
     * (`page` => HTML) for the phone preview - all with the editor's unsaved design.
     * Header and hero previews show the top of the page, product cards a product grid
     * (sample products when none are picked yet) and footers the bottom of the page.
     */
    public function partPreviews(BusinessPublicPage $page, string $part, array $overrides = []): array
    {
        $copy     = $this->previewCopy($page, $overrides);
        $template = isset(BusinessPublicPage::TEMPLATES[$overrides['template'] ?? '']) ? $overrides['template'] : $page->templateKey();
        $layout   = BusinessPublicPage::cleanLayout((array) ($overrides['layout'] ?? $page->layout ?? []), $template);

        if ($part === 'page') {
            $data = $this->publicData($copy) + ['isPreview' => false, 'thumb' => true];

            return ['page' => $this->renderThumb($data, $template, $layout)];
        }

        $data = $this->thumbData($copy);
        $data['only'] = ['header' => 'top', 'hero' => 'top', 'card' => 'products', 'footer' => 'footer'][$part];
        if ($part === 'card') {
            $data['sections'] = ['products'];
            $data['products'] = $data['products'] ?: $this->sampleProducts($page);
        }

        $out = [];
        foreach (array_keys(BusinessPublicPage::PARTS[$part]['variants']) as $variant) {
            $out[$variant] = $this->renderThumb($data, $template, [$part => $variant] + $layout);
        }

        return $out;
    }

    /** An in-memory copy of the page with the editor's unsaved values on it. */
    private function previewCopy(BusinessPublicPage $page, array $overrides): BusinessPublicPage
    {
        $copy = clone $page;
        $copy->setRawAttributes($page->getAttributes());
        $copy->setRelation('business', $page->business);
        foreach ($overrides as $field => $value) {
            if ($field === 'layout' || ($field === 'title' && ! filled($value))) {
                continue;
            }
            if ($field === 'template') {
                if (isset(BusinessPublicPage::TEMPLATES[$value])) {
                    $copy->template = $value;
                }
                continue;
            }
            $copy->{$field} = filled($value) ? $value : null;
        }

        return $copy;
    }

    /** Page data for a thumbnail: only the top of the page shows, so a few blocks and products are plenty. */
    private function thumbData(BusinessPublicPage $page): array
    {
        $data = $this->publicData($page) + ['isPreview' => false, 'thumb' => true];
        $data['navSections'] = $data['sections'];
        $data['sections']    = array_slice($data['sections'], 0, 3);
        $data['products']    = array_slice($data['products'], 0, 8);
        $data['discounts']   = array_slice($data['discounts'], 0, 8);
        $data['campaigns']   = array_slice($data['campaigns'], 0, 2);

        return $data;
    }

    private function renderThumb(array $data, string $template, array $layout): string
    {
        $html = view('business::public-page', ['template' => $template, 'layout' => $layout] + $data)->render();

        // Drop the other designs' style rules - keeps each thumbnail page small
        return preg_replace_callback(
            '/^[ \t]*body\.tpl-[^\n]*\n/m',
            fn ($m) => preg_match('/tpl-' . preg_quote($template, '/') . '(?![\w-])/', $m[0]) ? $m[0] : '',
            $html
        );
    }

    /** The business's own products (with photos first) or placeholders, for the product card previews. */
    private function sampleProducts(BusinessPublicPage $page): array
    {
        $rows = $this->productOptions($page->business, '', 40)
            ->sortBy(fn ($p) => $p['image_url'] ? 0 : 1)
            ->take(4)->values()->all();

        if ($rows) {
            return $rows;
        }

        return collect([['Sample product', 2500, 1990], ['Best seller', 1800, null], ['New arrival', 3200, null], ['Gift set', 4500, 3990]])
            ->map(fn ($s, $i) => [
                'id' => -1 - $i, 'name' => $s[0], 'sku' => null, 'description' => 'A short line about this product.',
                'price' => (float) $s[1], 'sale_price' => $s[2] !== null ? (float) $s[2] : null,
                'discount_label' => $s[2] !== null ? round(100 - $s[2] / $s[1] * 100) . '% OFF' : null,
                'image_url' => null, 'in_stock' => true, 'has_variants' => false,
            ])->all();
    }

    /** Everything public-page.blade.php needs, with hidden sections left empty. */
    public function publicData(BusinessPublicPage $page): array
    {
        $visible = collect($page->orderedSections())->filter(fn ($s) => $s['visible'])->pluck('key')->all();
        $has     = fn ($k) => in_array($k, $visible, true);

        return [
            'page'      => $page,
            'template'  => $page->templateKey(),
            'layout'    => $page->layout(),
            'sections'  => $visible,
            'banners'   => $has('banners') ? $this->liveBanners($page) : [],
            'campaigns' => $has('campaigns') ? $this->campaigns($page)->where('visible', true)->values()->all() : [],
            'discounts' => $has('discounts') ? $this->discounts($page)->where('visible', true)->values()->all() : [],
            'products'  => $has('products') ? $this->selectedProducts($page)->all() : [],
            'mapEmbed'  => $has('map') ? $this->mapEmbedUrl($page) : null,
            'mapOpen'   => $this->mapOpenUrl($page),
            'currency'  => $this->currency($page->business),
            'aboutHtml' => $this->richHtml($page->about),
            'hoursHtml' => $this->richHtml($page->opening_hours),
            'aboutText' => $this->plainText($this->richHtml($page->about)),
        ];
    }
}
