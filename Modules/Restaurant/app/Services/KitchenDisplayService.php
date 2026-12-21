<?php

namespace Modules\Restaurant\Services;

use Modules\Business\Models\Business;
use Modules\Restaurant\Models\MenuItem;

/**
 * Kitchen Display (KDS) design and rules, one business setting shared by every
 * kitchen screen. What belongs to one computer (monitor, station, sound) is kept
 * by the desktop app itself.
 */
class KitchenDisplayService
{
    public const KEY = 'restaurant.kitchen_display';

    /** Theme templates, drawn by electron_app/renderer/css/kitchen.css. */
    public const STYLES       = [
        'dark', 'light', 'minimal', 'executive', 'fine', 'corporate', 'steel', 'graphite',
        'coffee', 'wine', 'zen', 'calm', 'forest', 'beach', 'club', 'rustic',
    ];
    public const TICKET_SIZES = ['small', 'medium', 'large'];
    public const SORTS        = ['newest', 'oldest'];

    public function __construct(private readonly RestaurantSettingsService $restaurant) {}

    public function defaults(): array
    {
        return [
            'theme' => ['style' => 'dark', 'accent' => '#f59e0b', 'font_scale' => 100],
            'tickets' => [
                'size'          => 'medium',
                'sort'          => 'newest',
                'show_type'     => true,
                'show_table'    => true,
                'show_customer' => true,
                'show_notes'    => true,
                'show_totals'   => false,
            ],
            'orders' => ['types' => RestaurantSettingsService::ORDER_TYPES, 'show_ready' => true],
            'timer'  => ['enabled' => true, 'warn' => 8, 'urgent' => 15],
            'refresh' => 30,
        ];
    }

    /** The saved settings merged over the defaults (keys added later get their default). */
    public function forBusiness(Business $business): array
    {
        $saved = $business->getSetting(self::KEY, []);

        return $this->sanitize(is_array($saved) ? $saved : []);
    }

    /** Settings plus the stations a kitchen screen can be limited to. */
    public function payload(Business $business): array
    {
        return [
            'settings' => $this->forBusiness($business),
            'stations' => array_map(
                fn (array $s) => ['id' => (string) $s['id'], 'name' => (string) $s['name']],
                $this->restaurant->stations($business),
            ),
        ];
    }

    public function update(Business $business, array $input): array
    {
        // Only the sections sent are changed.
        $clean = $this->sanitize(array_replace_recursive(
            $this->forBusiness($business),
            array_diff_key($input, ['orders' => true]),
        ));
        if (isset($input['orders'])) {
            // The list of types is replaced, not merged by position.
            $clean['orders'] = $this->sanitize(['orders' => array_replace($clean['orders'], (array) $input['orders'])])['orders'];
        }
        $business->setSetting(self::KEY, $clean);

        return $clean;
    }

    public function sanitize(array $in): array
    {
        $d       = $this->defaults();
        $theme   = (array) ($in['theme'] ?? []);
        $tickets = (array) ($in['tickets'] ?? []);
        $orders  = (array) ($in['orders'] ?? []);
        $timer   = (array) ($in['timer'] ?? []);

        $accent = strtolower((string) ($theme['accent'] ?? ''));
        $types  = array_values(array_intersect(RestaurantSettingsService::ORDER_TYPES, (array) ($orders['types'] ?? [])));
        $warn   = $this->int($timer['warn'] ?? null, 1, 119, $d['timer']['warn']);

        $out = [
            'theme' => [
                'style'      => $this->pick($theme['style'] ?? null, self::STYLES, $d['theme']['style']),
                'accent'     => preg_match('/^#[0-9a-f]{6}$/', $accent) ? $accent : $d['theme']['accent'],
                'font_scale' => $this->int($theme['font_scale'] ?? null, 80, 180, $d['theme']['font_scale']),
            ],
            'tickets' => [
                'size' => $this->pick($tickets['size'] ?? null, self::TICKET_SIZES, $d['tickets']['size']),
                'sort' => $this->pick($tickets['sort'] ?? null, self::SORTS, $d['tickets']['sort']),
            ],
            'orders' => [
                // A screen that shows no order type at all would look broken.
                'types'      => $types ?: $d['orders']['types'],
                'show_ready' => $this->bool($orders, 'show_ready', $d['orders']['show_ready']),
            ],
            'timer' => [
                'enabled' => $this->bool($timer, 'enabled', $d['timer']['enabled']),
                'warn'    => $warn,
                // Red always comes after yellow.
                'urgent'  => max($warn + 1, $this->int($timer['urgent'] ?? null, 2, 120, $d['timer']['urgent'])),
            ],
            'refresh' => $this->int($in['refresh'] ?? null, 5, 120, $d['refresh']),
        ];
        foreach (['show_type', 'show_table', 'show_customer', 'show_notes', 'show_totals'] as $key) {
            $out['tickets'][$key] = $this->bool($tickets, $key, $d['tickets'][$key]);
        }

        return $out;
    }

    /**
     * Which station makes each menu item. Items whose category no station makes
     * are left out: they belong to the first station.
     *
     * @param  list<int>  $menuItemIds
     * @return array<int, string> menu item id => station id
     */
    public function itemStations(Business $business, array $menuItemIds): array
    {
        $byCategory = [];
        foreach ($this->restaurant->stations($business) as $station) {
            foreach ($station['category_ids'] ?? [] as $categoryId) {
                $byCategory[(int) $categoryId] ??= (string) $station['id'];
            }
        }
        if ($byCategory === [] || $menuItemIds === []) {
            return [];
        }

        return MenuItem::where('business_id', $business->id)
            ->whereIn('id', $menuItemIds)
            ->whereIn('menu_category_id', array_keys($byCategory))
            ->pluck('menu_category_id', 'id')
            ->map(fn ($categoryId) => $byCategory[(int) $categoryId])
            ->all();
    }

    public function firstStationId(Business $business): string
    {
        return (string) $this->restaurant->stations($business)[0]['id'];
    }

    private function pick(mixed $value, array $allowed, string $default): string
    {
        return is_string($value) && in_array($value, $allowed, true) ? $value : $default;
    }

    private function int(mixed $value, int $min, int $max, int $default): int
    {
        return is_numeric($value) ? min($max, max($min, (int) round((float) $value))) : $default;
    }

    private function bool(array $in, string $key, bool $default): bool
    {
        return array_key_exists($key, $in) ? filter_var($in[$key], FILTER_VALIDATE_BOOLEAN) : $default;
    }
}
