<?php

namespace Modules\Restaurant\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Business\Models\Business;
use Modules\Business\Services\BusinessPublicPageService;
use Modules\Restaurant\Models\Menu;
use Modules\Restaurant\Models\MenuDesign;
use Modules\Restaurant\Models\MenuItem;
use Modules\Restaurant\Support\MenuDesignCatalog as Catalog;

/**
 * Menu Designer: how the public menu pages look, their web address, and what they show.
 *
 * One view (restaurant::public-menu) draws the public page, the preview in the desktop
 * window and the printed menu, so all three always match.
 */
class MenuDesignService
{
    private const MAX_LOGO_BYTES = 3 * 1024 * 1024;

    public function __construct(
        private readonly MenuSetService $menus,
        private readonly BusinessPublicPageService $pages,
    ) {}

    // ── Desktop window ───────────────────────────────────────────────────────

    public function payload(Business $business): array
    {
        $rows  = MenuDesign::where('business_id', $business->id)->get()->keyBy(fn ($r) => (int) $r->menu_id);
        $menus = Menu::where('business_id', $business->id)->orderBy('sort_order')->orderBy('id')->get();
        $logo  = $this->logoUrl($business);

        return [
            'targets'     => $menus->map(fn (Menu $m) => $this->target($business, $m, $rows->get((int) $m->id)))
                ->prepend($this->target($business, null, $rows->get(0)))->values(),
            'main_design' => $this->mainDesign($business),
            'restaurant'  => ['name' => $business->name, 'logo_url' => $logo, 'logo_data' => $this->logoData($business, $logo)],
            'base_url'    => Str::beforeLast(route('restaurant.public-menu', 'x'), 'x'),
            'options'     => [
                'templates'   => collect(Catalog::TEMPLATES)->map(fn ($t, $k) => [
                    'key' => $k, 'name' => $t['name'], 'hint' => $t['hint'], 'design' => Catalog::preset($k),
                ])->values(),
                'backgrounds' => collect(Catalog::BACKGROUNDS)->map(fn ($b, $k) => ['key' => $k] + $b)->values(),
                'fonts'       => collect(Catalog::FONTS)->map(fn ($f, $k) => ['key' => $k] + $f)->values(),
            ],
        ];
    }

    private function target(Business $business, ?Menu $menu, ?MenuDesign $row): array
    {
        return [
            'menu_id'   => $menu ? (int) $menu->id : null,
            'name'      => $menu ? $menu->name : 'Main menu',
            'is_active' => $menu ? (bool) $menu->is_active : true,
            'saved'     => $row !== null,
            'slug'      => $row?->slug ?? $this->uniqueSlug($business, $menu),
            'is_public' => (bool) $row?->is_public,
            // Null = same look as the main menu
            'design'    => $row?->design ? $this->sanitize($row->design) : null,
        ];
    }

    /** @param array{slug?: string, is_public?: bool, design?: ?array, timezone?: ?string} $data validated */
    public function save(Business $business, ?Menu $menu, array $data): void
    {
        $row = $this->row($business, $menu) ?? new MenuDesign([
            'business_id' => $business->id,
            'menu_id'     => $menu?->id,
        ]);
        $row->slug      = $data['slug'] ?? $row->slug ?? $this->uniqueSlug($business, $menu);
        $row->is_public = (bool) ($data['is_public'] ?? $row->is_public);
        if (array_key_exists('design', $data)) {
            // The main menu always has a look of its own; the others may follow it.
            $row->design = $data['design'] === null && $menu ? null : $this->sanitize((array) $data['design']);
        }
        $row->timezone = $this->validTimezone($data['timezone'] ?? null) ?? $row->timezone;
        $row->save();
    }

    public function row(Business $business, ?Menu $menu): ?MenuDesign
    {
        return MenuDesign::where('business_id', $business->id)
            ->when($menu, fn ($q) => $q->where('menu_id', $menu->id), fn ($q) => $q->whereNull('menu_id'))
            ->first();
    }

    // ── Pages ────────────────────────────────────────────────────────────────

    /** View data for a published page. */
    public function publicData(MenuDesign $row): array
    {
        $design = $row->design ? $this->sanitize($row->design) : $this->mainDesign($row->business);

        return $this->viewData($row->business, $row->menu, $design, 'live');
    }

    /** View data for unsaved changes in the desktop window. $view: page or print. */
    public function previewData(Business $business, ?Menu $menu, ?array $design, string $view, string $paper): array
    {
        $design = $design === null ? $this->mainDesign($business) : $this->sanitize($design);

        return $this->viewData($business, $menu, $design, $view === 'print' ? 'print' : 'preview', $paper);
    }

    /** @param string $mode live | preview | print */
    private function viewData(Business $business, ?Menu $menu, array $design, string $mode, string $paper = 'a4'): array
    {
        [$sections, $notice] = $this->sections($business, $menu, $design, $mode);
        $bg     = $design['background'];
        $header = $design['header'];

        return [
            'd'        => $design,
            'mode'     => $mode,
            'paper'    => $paper,
            'font'     => Catalog::FONTS[$design['font']],
            'bgCss'    => $bg['type'] === 'ready' ? Catalog::BACKGROUNDS[$bg['ready']]['css'] : $bg['color'],
            'bgImage'  => $bg['type'] === 'image' && $bg['image_url'] !== '' ? $this->absoluteUrl($bg['image_url']) : null,
            'name'     => $header['name'] !== '' ? $header['name'] : (string) $business->name,
            'logo'     => $header['show_logo'] ? $this->logoUrl($business) : null,
            'cover'    => $header['cover_url'] !== '' ? $this->absoluteUrl($header['cover_url']) : null,
            'sections' => $sections,
            'notice'   => $notice,
            'title'    => $menu ? "{$menu->name} - {$business->name}" : "{$business->name} - Menu",
        ];
    }

    /**
     * What the page lists. The main link shows the menus running now; a preview or a printed
     * menu must not depend on the time of day, so those fall back to every menu that is on.
     *
     * @return array{0: list<array>, 1: ?array{title: string, lines: list<string>}}
     */
    private function sections(Business $business, ?Menu $menu, array $design, string $mode): array
    {
        $money = $this->money($business);
        if ($menu) {
            return $mode === 'live' && ! $menu->is_active
                ? [[], ['title' => 'This menu is not available right now.', 'lines' => []]]
                : [[$this->section($menu, $design, $mode, $money)], null];
        }

        $all = $this->menus->forBusiness($business);
        if ($all->isEmpty()) { // no menus set up: every dish is sold all day
            $items = MenuItem::where('business_id', $business->id)->orderBy('sort_order')->orderBy('name')->get();

            return [[['title' => null, 'text' => null, 'when' => null, 'groups' => $this->groups($items, $design, $mode, $money)]], null];
        }

        $on      = $all->where('is_active', true)->values();
        $now     = $this->now($business);
        $running = $mode === 'print' ? $on : $on->filter(fn (Menu $m) => self::isRunning($m, $now))->values();
        if ($running->isEmpty() && $mode === 'live') {
            return [[], [
                'title' => 'We are not serving right now.',
                'lines' => $on->map(fn (Menu $m) => "{$m->name}: " . self::whenText($m))->all(),
            ]];
        }

        return [($running->isEmpty() ? $on : $running)->map(fn (Menu $m) => $this->section($m, $design, $mode, $money))->all(), null];
    }

    private function section(Menu $menu, array $design, string $mode, \Closure $money): array
    {
        $when  = $menu->days || $menu->start_time ? self::whenText($menu) : null;
        $types = $menu->order_types ?? [];
        if ($types !== [] && ! in_array('dine_in', $types, true)) {
            $when = ($when ? "{$when} · " : '') . ucfirst(str_replace('_', ' ', implode(' and ', $types))) . ' only';
        }

        return [
            'title'  => $menu->name,
            'text'   => $menu->description,
            'when'   => $when,
            'groups' => $this->groups($menu->items, $design, $mode, $money),
        ];
    }

    /** Dishes by their first category, categories in the order the menu reaches them. */
    private function groups(Collection $items, array $design, string $mode, \Closure $money): array
    {
        $items->loadMissing(['categories', 'imageFile']);
        $show   = $design['items'];
        $groups = [];
        foreach ($items as $item) {
            // Paper outlives today's stock: on a printed menu a dish that ran out stays as it is.
            $sold = ! $item->is_available || ($mode !== 'print' && $item->isSoldOut());
            if ($sold && ! $show['sold_out']) {
                continue;
            }
            $category = $item->categories->first();
            $key      = (int) ($category?->id ?? 0);
            $groups[$key] ??= ['name' => $category?->name, 'items' => []];
            $groups[$key]['items'][] = [
                'name'  => $item->name,
                'text'  => $show['descriptions'] ? trim((string) $item->description) : '',
                'price' => $show['prices'] ? $this->priceText($item, $money) : null,
                'image' => $show['photos'] ? $item->imageFile?->publicUrl() : null,
                'tags'  => $show['tags'] ? array_values(array_intersect_key(Catalog::TAGS, array_flip($item->dietary_tags ?? []))) : [],
                'sold'  => $sold && $mode !== 'print', // a printed menu never says sold out
            ];
        }
        // Dishes without a category go last, under "More" when there are others above
        if (isset($groups[0]) && count($groups) > 1) {
            $rest = ['name' => 'More', 'items' => $groups[0]['items']];
            unset($groups[0]);
            $groups[] = $rest;
        }

        return array_values($groups);
    }

    /** A dish that must be ordered in a size costs at least its cheapest size. */
    private function priceText(MenuItem $item, \Closure $money): ?string
    {
        $price = (float) ($item->pivot?->price ?? $item->price);
        $from  = false;
        foreach ($item->option_groups ?? [] as $group) {
            $min = (int) ($group['min'] ?? 0);
            if ($min < 1) {
                continue;
            }
            $prices = collect($group['options'] ?? [])->map(fn ($o) => (float) ($o['price'] ?? 0))->sort()->values();
            $price += $prices->take($min)->sum();
            $from = $from || $prices->unique()->count() > 1;
        }

        return $price > 0 ? ($from ? 'From ' : '') . $money($price) : null;
    }

    private function money(Business $business): \Closure
    {
        $currency = $this->pages->currency($business);

        return function (float $v) use ($currency): string {
            $n = preg_replace('/\.00$/', '', number_format($v, 2));
            if ($currency['code'] === '') {
                return $n;
            }

            return $currency['position'] === 'before' ? "{$currency['code']} {$n}" : "{$n} {$currency['code']}";
        };
    }

    // ── Hours ────────────────────────────────────────────────────────────────

    /** Same rule as RstMenus.isRunning() in the desktop app (js/restaurant-menus.js). */
    public static function isRunning(Menu $menu, \DateTimeInterface $now): bool
    {
        if (! $menu->is_active) {
            return false;
        }
        $today = (int) $now->format('N');
        $onDay = fn (int $d) => ! $menu->days || in_array($d, $menu->days, true);
        if (! $menu->start_time) {
            return $onDay($today);
        }
        $t = $now->format('H:i');
        if ($menu->start_time < $menu->end_time) {
            return $onDay($today) && $t >= $menu->start_time && $t < $menu->end_time;
        }

        // Past midnight: tonight's part, or the rest of last night's
        return ($onDay($today) && $t >= $menu->start_time) || ($onDay($today === 1 ? 7 : $today - 1) && $t < $menu->end_time);
    }

    /** "Mon - Fri, 7:00 AM - 11:00 AM" */
    public static function whenText(Menu $menu): string
    {
        $names = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
        $runs  = [];
        foreach ($menu->days ?? [] as $d) {
            $last = count($runs) - 1;
            if ($last >= 0 && $runs[$last][1] === $d - 1) {
                $runs[$last][1] = $d;
            } else {
                $runs[] = [$d, $d];
            }
        }
        $days = implode(', ', array_map(fn ($r) => $r[1] - $r[0] > 1
            ? $names[$r[0] - 1] . ' - ' . $names[$r[1] - 1]
            : implode(', ', array_slice($names, $r[0] - 1, $r[1] - $r[0] + 1)), $runs)) ?: 'Every day';
        $clock = fn (string $hm) => Carbon::createFromFormat('H:i', $hm)->format('g:i A');

        return $days . ', ' . ($menu->start_time ? $clock($menu->start_time) . ' - ' . $clock($menu->end_time) : 'all day');
    }

    /**
     * The restaurant's clock: its own timezone, else the one of the till that saved the design.
     *
     * @param ?string $fallback a timezone to use when neither is known
     */
    public function now(Business $business, ?string $fallback = null): \DateTimeInterface
    {
        $tz = $this->validTimezone($business->getSetting('business.timezone', ''))
            ?? $this->validTimezone(MenuDesign::where('business_id', $business->id)
                ->whereNotNull('timezone')->latest('updated_at')->value('timezone'))
            ?? $this->validTimezone($fallback)
            ?? (string) config('app.timezone');

        return now()->setTimezone($tz);
    }

    private function validTimezone(mixed $tz): ?string
    {
        return is_string($tz) && in_array(trim($tz), \DateTimeZone::listIdentifiers(\DateTimeZone::ALL_WITH_BC), true) ? trim($tz) : null;
    }

    // ── Design ───────────────────────────────────────────────────────────────

    public function mainDesign(Business $business): array
    {
        return $this->sanitize($this->row($business, null)?->design ?? []);
    }

    /** Only known keys and safe values; anything missing comes from the template. */
    public function sanitize(array $in): array
    {
        $d  = Catalog::preset($this->pick($in['template'] ?? null, array_keys(Catalog::TEMPLATES), 'classic'));
        $s  = fn (string $key) => is_array($in[$key] ?? null) ? $in[$key] : [];
        $bg = $s('background');
        $c  = $s('colors');
        $h  = $s('header');
        $it = $s('items');
        $qr = $s('qr');

        $d['background'] = [
            'type'      => $this->pick($bg['type'] ?? null, ['ready', 'color', 'image'], 'ready'),
            'ready'     => $this->pick($bg['ready'] ?? null, array_keys(Catalog::BACKGROUNDS), $d['background']['ready']),
            'color'     => $this->color($bg['color'] ?? null, $d['background']['color']),
            'image_url' => $this->imageUrl($bg['image_url'] ?? null),
            'shade'     => $this->int($bg['shade'] ?? null, 0, 90, $d['background']['shade']),
        ];
        foreach ($d['colors'] as $key => $default) {
            $d['colors'][$key] = $this->color($c[$key] ?? null, $default);
        }
        $d['font']       = $this->pick($in['font'] ?? null, array_keys(Catalog::FONTS), $d['font']);
        $d['text_scale'] = $this->int($in['text_scale'] ?? null, 80, 140, 100);
        $d['header']     = [
            'show_logo' => $this->bool($h, 'show_logo', true),
            'show_name' => $this->bool($h, 'show_name', true),
            'name'      => $this->text($h['name'] ?? null, 80),
            'welcome'   => $this->text($h['welcome'] ?? null, 300),
            'cover_url' => $this->imageUrl($h['cover_url'] ?? null),
        ];
        $d['items']['layout'] = $this->pick($it['layout'] ?? null, ['list', 'grid'], $d['items']['layout']);
        foreach (['photos', 'prices', 'descriptions', 'tags', 'sold_out'] as $key) {
            $d['items'][$key] = $this->bool($it, $key, true);
        }
        $d['qr'] = [
            'color'    => $this->color($qr['color'] ?? null, $d['qr']['color']),
            'shape'    => $this->pick($qr['shape'] ?? null, Catalog::QR_SHAPES, 'square'),
            'logo'     => $this->bool($qr, 'logo', false),
            'text'     => array_key_exists('text', $qr) ? $this->text($qr['text'], 60) : $d['qr']['text'],
            'show_url' => $this->bool($qr, 'show_url', true),
        ];

        return $d;
    }

    private function pick(mixed $value, array $allowed, string $default): string
    {
        return is_string($value) && in_array($value, $allowed, true) ? $value : $default;
    }

    private function color(mixed $value, string $default): string
    {
        return is_string($value) && preg_match('/^#[0-9a-f]{6}$/iD', $value) ? strtolower($value) : $default;
    }

    private function int(mixed $value, int $min, int $max, int $default): int
    {
        return is_numeric($value) ? min($max, max($min, (int) round((float) $value))) : $default;
    }

    private function bool(array $in, string $key, bool $default): bool
    {
        return array_key_exists($key, $in) ? filter_var($in[$key], FILTER_VALIDATE_BOOLEAN) : $default;
    }

    private function text(mixed $value, int $max): string
    {
        return is_string($value) ? mb_substr(trim($value), 0, $max) : '';
    }

    private function imageUrl(mixed $value): string
    {
        return is_string($value) && strlen($value) <= 2000 && preg_match('#^(https?://|/(?!/))\S#i', $value) ? $value : '';
    }

    // ── Addresses and logo ───────────────────────────────────────────────────

    private function uniqueSlug(Business $business, ?Menu $menu): string
    {
        $base = Str::slug((string) $business->name) ?: 'restaurant';
        if ($menu) {
            $base = substr($base, 0, 40) . '-' . (Str::slug($menu->name) ?: 'menu');
        }
        $base = trim(preg_replace('/-+/', '-', substr($base, 0, 60)), '-');
        $base = strlen($base) < 3 ? "{$base}-menu" : $base;
        $slug = $base;
        for ($n = 2; MenuDesign::where('slug', $slug)->exists(); $n++) {
            $slug = "{$base}-{$n}";
        }

        return $slug;
    }

    private function logoUrl(Business $business): ?string
    {
        $logo = (string) ($business->getSetting('business.logo_url', '') ?: '') ?: $business->logoUrl();

        return $logo ? $this->absoluteUrl($logo) : null;
    }

    private function absoluteUrl(string $url): string
    {
        return str_starts_with($url, '/') ? url($url) : $url;
    }

    /**
     * The logo itself, for the middle of the QR code: the desktop app cannot copy a picture
     * from another address into a PNG. Null when the logo is not one of our uploaded files.
     */
    private function logoData(Business $business, ?string $url): ?string
    {
        $full  = (string) parse_url((string) $url, PHP_URL_PATH);
        // Uploaded files are linked as /storage/... or through the media routes (PosMediaApiController)
        $id    = (int) $business->id;
        $path  = match (true) {
            str_contains($full, '/storage/')                        => Str::after($full, '/storage/'),
            str_contains($full, "/media/business-file/{$id}/")      => Str::after($full, "/media/business-file/{$id}/"),
            str_contains($full, "/media/business-logos/{$id}/")     => "business-logos/{$id}/" . Str::after($full, "/media/business-logos/{$id}/"),
            default                                                 => '',
        };
        $path  = rawurldecode($path);
        if (str_contains($full, '/media/business-file/') && ! preg_match("#^[A-Za-z0-9_-]+/{$id}/#", $path)) {
            return null; // another business's file
        }
        $types = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'webp' => 'image/webp', 'gif' => 'image/gif', 'svg' => 'image/svg+xml'];
        $type  = $types[strtolower(pathinfo($path, PATHINFO_EXTENSION))] ?? null;
        if (! $type || str_contains($path, '..')) {
            return null;
        }
        $disk = Storage::disk('public');

        return $disk->exists($path) && $disk->size($path) <= self::MAX_LOGO_BYTES
            ? "data:{$type};base64," . base64_encode($disk->get($path)) : null;
    }
}
