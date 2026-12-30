<?php

namespace Modules\Restaurant\Services;

use Illuminate\Support\Str;
use Modules\Business\Models\Business;
use Modules\Pos\Services\PosSettingsService;
use Modules\Restaurant\Models\MenuCategory;

/**
 * Restaurant settings: a service charge % per order type, which of the
 * business's POS tax rules apply to restaurant orders, and the kitchen
 * stations (Kitchen, Bar...) that tickets are printed for.
 */
class RestaurantSettingsService
{
    public const KEY_SERVICE_CHARGE = 'restaurant.service_charge';
    public const KEY_TAX_RULE_IDS   = 'restaurant.tax_rule_ids';
    public const KEY_STATIONS       = 'restaurant.stations';
    public const KEY_CUSTOMER_COPY  = 'restaurant.customer_copy';

    /** After payment: ask the cashier, always print or never print the customer copy. */
    public const CUSTOMER_COPY_MODES   = ['ask', 'always', 'never'];
    public const DEFAULT_CUSTOMER_COPY = 'ask';

    /**
     * Restaurant bills and order slips: follow the POS printer setting, always
     * show the preview first, or print straight away (silent).
     */
    public const KEY_BILL_PRINT     = 'restaurant.bill_print';
    public const BILL_PRINT_MODES   = ['pos', 'preview', 'print'];
    public const DEFAULT_BILL_PRINT = 'pos';

    /** Kitchen tickets at Send to Kitchen: print straight away (silent) or show a preview first. */
    public const KEY_KITCHEN_PRINT     = 'restaurant.kitchen_print';
    public const KITCHEN_PRINT_MODES   = ['print', 'preview'];
    public const DEFAULT_KITCHEN_PRINT = 'print';

    public const MAX_STATIONS = 12;

    /** Until the business sets up its own: one station that gets every item. */
    public const DEFAULT_STATIONS = [['id' => 'kitchen', 'name' => 'Kitchen', 'category_ids' => []]];

    public const ORDER_TYPES = ['dine_in', 'takeaway', 'delivery', 'room_service'];

    /** Used until the business saves its own rates. */
    public const DEFAULT_SERVICE_CHARGE = ['dine_in' => 10.0, 'takeaway' => 0.0, 'delivery' => 0.0, 'room_service' => 0.0];

    public function get(Business $business): array
    {
        $rules    = $this->posTaxRules($business);
        $validIds = array_column($rules, 'id');
        $saved    = $business->getSetting(self::KEY_TAX_RULE_IDS, null);

        // Until restaurant Billing is saved, follow the POS: every POS tax rule
        // applies when "Enable tax on sales" is on, none when it is off.
        $followsPos = ! is_array($saved);
        $ids = $followsPos
            ? (filter_var($business->getSetting(PosSettingsService::KEY_TAX_ENABLED, false), FILTER_VALIDATE_BOOLEAN) ? $validIds : [])
            : array_values(array_intersect($saved, $validIds)); // rules deleted from POS settings drop out

        return [
            'service_charge'  => $this->serviceCharge($business),
            'tax_rule_ids'    => array_values($ids),
            'tax_follows_pos' => $followsPos,
            'tax_rules'       => $rules,
            'stations'       => $this->stations($business),
            'customer_copy'  => $this->customerCopy($business),
            'bill_print'     => $this->billPrint($business),
            'kitchen_print'  => $this->kitchenPrint($business),
        ];
    }

    /** print | preview: how kitchen tickets are printed at Send to Kitchen. */
    public function kitchenPrint(Business $business): string
    {
        $saved = (string) $business->getSetting(self::KEY_KITCHEN_PRINT, self::DEFAULT_KITCHEN_PRINT);

        return in_array($saved, self::KITCHEN_PRINT_MODES, true) ? $saved : self::DEFAULT_KITCHEN_PRINT;
    }

    /** pos | preview | print: how restaurant bills and order slips are printed. */
    public function billPrint(Business $business): string
    {
        $saved = (string) $business->getSetting(self::KEY_BILL_PRINT, self::DEFAULT_BILL_PRINT);

        return in_array($saved, self::BILL_PRINT_MODES, true) ? $saved : self::DEFAULT_BILL_PRINT;
    }

    /** ask | always | never: printing the order number slip after payment. */
    public function customerCopy(Business $business): string
    {
        $saved = (string) $business->getSetting(self::KEY_CUSTOMER_COPY, self::DEFAULT_CUSTOMER_COPY);

        return in_array($saved, self::CUSTOMER_COPY_MODES, true) ? $saved : self::DEFAULT_CUSTOMER_COPY;
    }

    /**
     * Kitchen stations, in order. The first one also gets every item whose
     * categories are not assigned to a station.
     *
     * @return list<array{id: string, name: string, category_ids: list<int>}>
     */
    public function stations(Business $business): array
    {
        $saved = $business->getSetting(self::KEY_STATIONS, null);

        return is_array($saved) && $saved !== [] ? $saved : self::DEFAULT_STATIONS;
    }

    /**
     * Clean stations from the settings sheet: trimmed names, safe unique ids,
     * only this business's categories, and each category on one station.
     *
     * @return list<array{id: string, name: string, category_ids: list<int>}>
     */
    public function sanitizeStations(Business $business, array $stations): array
    {
        $validCats = array_flip(
            MenuCategory::where('business_id', $business->id)->pluck('id')->map(fn ($id) => (int) $id)->all()
        );

        $out = [];
        $ids = [];
        $taken = [];
        foreach (array_slice($stations, 0, self::MAX_STATIONS) as $s) {
            if (! is_array($s)) {
                continue;
            }
            $name = trim(mb_substr((string) ($s['name'] ?? ''), 0, 40));
            if ($name === '') {
                continue;
            }

            $id = substr(preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($s['id'] ?? '')), 0, 36);
            if ($id === '' || isset($ids[$id])) {
                $id = (string) Str::uuid();
            }
            $ids[$id] = true;

            $cats = [];
            foreach ((array) ($s['category_ids'] ?? []) as $cid) {
                $cid = (int) $cid;
                if (isset($validCats[$cid]) && ! isset($taken[$cid])) {
                    $cats[] = $cid;
                    $taken[$cid] = true;
                }
            }

            $out[] = ['id' => $id, 'name' => $name, 'category_ids' => $cats];
        }

        return $out;
    }

    public function save(Business $business, array $data): array
    {
        if (array_key_exists('service_charge', $data)) {
            $in  = is_array($data['service_charge']) ? $data['service_charge'] : [];
            $out = [];
            foreach (self::ORDER_TYPES as $type) {
                $out[$type] = round(min(100, max(0, (float) ($in[$type] ?? 0))), 2);
            }
            $business->setSetting(self::KEY_SERVICE_CHARGE, $out);
        }

        if (array_key_exists('tax_rule_ids', $data)) {
            $validIds = array_column($this->posTaxRules($business), 'id');
            $ids      = is_array($data['tax_rule_ids']) ? array_map('strval', $data['tax_rule_ids']) : [];
            $business->setSetting(self::KEY_TAX_RULE_IDS, array_values(array_intersect($validIds, $ids)));
        }

        if (array_key_exists('stations', $data)) {
            $stations = $this->sanitizeStations($business, is_array($data['stations']) ? $data['stations'] : []);
            $business->setSetting(self::KEY_STATIONS, $stations ?: self::DEFAULT_STATIONS);
        }

        if (array_key_exists('customer_copy', $data)) {
            $mode = (string) $data['customer_copy'];
            $business->setSetting(
                self::KEY_CUSTOMER_COPY,
                in_array($mode, self::CUSTOMER_COPY_MODES, true) ? $mode : self::DEFAULT_CUSTOMER_COPY,
            );
        }

        if (array_key_exists('bill_print', $data)) {
            $mode = (string) $data['bill_print'];
            $business->setSetting(
                self::KEY_BILL_PRINT,
                in_array($mode, self::BILL_PRINT_MODES, true) ? $mode : self::DEFAULT_BILL_PRINT,
            );
        }

        if (array_key_exists('kitchen_print', $data)) {
            $mode = (string) $data['kitchen_print'];
            $business->setSetting(
                self::KEY_KITCHEN_PRINT,
                in_array($mode, self::KITCHEN_PRINT_MODES, true) ? $mode : self::DEFAULT_KITCHEN_PRINT,
            );
        }

        return $this->get($business);
    }

    /**
     * What a new order of this type is billed with, frozen onto the order.
     *
     * @return array{service_charge_percent: float, tax_lines: list<array{name: string, type: string, value: float, amount: float}>}
     */
    public function snapshotFor(Business $business, string $orderType): array
    {
        $settings = $this->get($business);
        $chosen   = array_flip($settings['tax_rule_ids']);

        $lines = [];
        foreach ($settings['tax_rules'] as $rule) {
            if (isset($chosen[$rule['id']])) {
                $lines[] = ['name' => $rule['name'], 'type' => $rule['type'], 'value' => $rule['value'], 'amount' => 0.0];
            }
        }

        return [
            'service_charge_percent' => (float) ($settings['service_charge'][$orderType] ?? 0),
            'tax_lines'              => $lines,
        ];
    }

    /** @return array<string, float> */
    private function serviceCharge(Business $business): array
    {
        $saved = $business->getSetting(self::KEY_SERVICE_CHARGE, null);
        if (! is_array($saved)) {
            return self::DEFAULT_SERVICE_CHARGE;
        }

        $out = [];
        foreach (self::ORDER_TYPES as $type) {
            $out[$type] = (float) ($saved[$type] ?? 0);
        }

        return $out;
    }

    /** The tax rules set up in POS settings (name, percentage or flat, value). */
    private function posTaxRules(Business $business): array
    {
        $raw   = $business->getSetting(PosSettingsService::KEY_TAX_RULES, []);
        $rules = is_array($raw) ? $raw : (is_string($raw) ? (json_decode($raw, true) ?? []) : []);

        $out = [];
        foreach ($rules as $r) {
            if (! is_array($r) || empty($r['id']) || ! isset($r['name'], $r['type'], $r['value'])) {
                continue;
            }
            $out[] = [
                'id'    => (string) $r['id'],
                'name'  => (string) $r['name'],
                'type'  => $r['type'] === 'flat' ? 'flat' : 'percentage',
                'value' => (float) $r['value'],
            ];
        }

        return $out;
    }
}
