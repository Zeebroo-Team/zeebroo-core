<?php

namespace Modules\Restaurant\Services;

use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Business\Models\Business;
use Modules\FileManager\Models\FileManagerFile;
use Modules\Restaurant\Models\MenuItem;

/**
 * Who brings delivery orders to the customer: the restaurant's own riders,
 * Uber Eats, PickMe Food, and any service the business adds. Also what a dish
 * costs through each of them.
 */
class DeliveryServiceCatalog
{
    public const KEY = 'restaurant.delivery_services';

    public const OWN = 'own';
    public const MAX = 20;

    /** Always there and on until switched off; they can't be deleted or renamed. */
    public const BUILT_IN = [self::OWN => 'Own Delivery', 'uber_eats' => 'Uber Eats', 'pickme_food' => 'PickMe Food'];

    public const WHOLESALE = 'wholesale';

    /** @return list<array{id: string, name: string, built_in: bool, is_active: bool, is_default: bool, file_manager_file_id: ?int, image_url: ?string}> */
    public function all(Business $business): array
    {
        $saved = $this->saved($business);
        $files = array_filter(array_column($saved['services'], 'file_id'));
        $files = $files === [] ? collect() : FileManagerFile::whereIn('id', $files)->get()->keyBy('id');

        return array_map(fn (array $s) => [
            'id'         => $s['id'],
            'name'       => $s['name'],
            'built_in'   => isset(self::BUILT_IN[$s['id']]),
            'is_active'  => $s['is_active'],
            'is_default' => $s['id'] === $saved['default'],
            'file_manager_file_id' => $s['file_id'],
            // The app carries the pictures of the built-in services itself
            'image_url'  => $s['file_id'] ? $files->get($s['file_id'])?->publicUrl() : null,
        ], $saved['services']);
    }

    /**
     * Replace the list. A built-in service that is left out stays as it was.
     *
     * @param  list<array{id?: ?string, name?: ?string, is_active?: ?bool, file_manager_file_id?: ?int}>  $services
     */
    public function save(Business $business, array $services, ?string $defaultId): array
    {
        $known = array_column($this->saved($business)['services'], null, 'id');
        $sent  = array_column($services, 'id');
        foreach (array_diff_key(array_intersect_key($known, self::BUILT_IN), array_flip(array_filter($sent))) as $row) {
            $services[] = $row;
        }

        $out   = [];
        $names = [];
        foreach ($services as $s) {
            $id = (string) ($s['id'] ?? '');
            // New ones get their id here; an id nobody knows is not trusted
            if (! isset($known[$id])) {
                $id = (string) Str::uuid();
            }
            $name = self::BUILT_IN[$id] ?? trim((string) ($s['name'] ?? ''));
            if (isset($out[$id])) {
                continue;
            }
            if ($name === '') {
                throw ValidationException::withMessages(['services' => 'Every delivery service needs a name.']);
            }
            if (isset($names[mb_strtolower($name)])) {
                throw ValidationException::withMessages(['services' => "There is already a delivery service called {$name}."]);
            }
            $names[mb_strtolower($name)] = true;
            $out[$id] = [
                'id'        => $id,
                'name'      => $name,
                'is_active' => (bool) ($s['is_active'] ?? true),
                'file_id'   => isset(self::BUILT_IN[$id]) || empty($s['file_manager_file_id']) ? null : (int) $s['file_manager_file_id'],
            ];
        }

        $active = array_filter($out, fn (array $s) => $s['is_active']);
        if ($active === []) {
            throw ValidationException::withMessages(['services' => 'Keep at least one delivery service on.']);
        }

        $business->setSetting(self::KEY, [
            'default'  => isset($active[(string) $defaultId]) ? $defaultId : array_key_first($active),
            'services' => array_values($out),
        ]);

        return $this->all($business);
    }

    /**
     * The service a delivery order is saved with. An order may have waited offline
     * while the service was switched off or deleted: it still counts, under the
     * name the till knew it by.
     *
     * @return array{delivery_service: string, delivery_service_name: string}
     */
    public function forOrder(Business $business, ?string $id, ?string $name): array
    {
        $id = trim((string) $id) ?: self::OWN;
        foreach ($this->saved($business)['services'] as $s) {
            if ($s['id'] === $id) {
                return ['delivery_service' => $id, 'delivery_service_name' => $s['name']];
            }
        }

        return ['delivery_service' => $id, 'delivery_service_name' => mb_substr(trim((string) $name), 0, 60) ?: 'Delivery'];
    }

    /**
     * What a dish costs through this service or at wholesale, before options.
     * Null = no special price: the menu or the normal price counts.
     */
    public function priceFor(MenuItem $item, ?string $serviceId, ?string $priceType): ?float
    {
        $own   = $serviceId ? ($item->service_prices[$serviceId] ?? []) : [];
        $price = $own['price'] ?? null;
        if ($priceType === self::WHOLESALE) {
            $price = $own['wholesale'] ?? $price ?? $item->wholesale_price;
        }

        return $price === null ? null : (float) $price;
    }

    /**
     * Prices from the menu item window: only known services, blanks left out.
     *
     * @return array<string, array{price?: float, wholesale?: float}>|null
     */
    public function cleanPrices(Business $business, ?array $prices): ?array
    {
        $known = array_flip(array_column($this->saved($business)['services'], 'id'));
        $out   = [];
        foreach (array_intersect_key($prices ?? [], $known) as $id => $row) {
            $clean = [];
            foreach (['price', 'wholesale'] as $k) {
                if (is_numeric($row[$k] ?? null)) {
                    $clean[$k] = round((float) $row[$k], 2);
                }
            }
            if ($clean !== []) {
                $out[$id] = $clean;
            }
        }

        return $out ?: null;
    }

    /** @return array{default: string, services: list<array{id: string, name: string, is_active: bool, file_id: ?int}>} */
    private function saved(Business $business): array
    {
        $saved = $business->getSetting(self::KEY, null);
        $rows  = is_array($saved['services'] ?? null) ? array_column($saved['services'], null, 'id') : [];
        foreach (self::BUILT_IN as $id => $name) {
            $rows[$id] ??= ['id' => $id, 'name' => $name, 'is_active' => true, 'file_id' => null];
        }

        return ['default' => (string) ($saved['default'] ?? self::OWN), 'services' => array_values($rows)];
    }
}
