<?php

namespace Modules\Hotel\Services;

use Modules\Business\Models\Business;
use Modules\Pos\Services\PosSettingsService;

/** The hotel's bill settings: service charge, taxes and what is printed on the bill. All off until saved. */
class HotelSettingsService
{
    private const KEY = 'hotel.bill';

    /** @return array{service_percent: float, tax_rule_ids: list<string>, tax_rules: list<array<string, mixed>>, tax_number: ?string, note: ?string} */
    public function get(Business $business): array
    {
        $saved = $business->getSetting(self::KEY, []);
        $saved = is_array($saved) ? $saved : [];
        $rules = $this->rules($business);

        return [
            'service_percent' => (float) ($saved['service_percent'] ?? 0),
            // A rule deleted from the POS settings drops out
            'tax_rule_ids'    => array_values(array_intersect(array_column($rules, 'id'), $saved['tax_rule_ids'] ?? [])),
            'tax_rules'       => $rules,
        ] + $this->printed($business);
    }

    /** @param array{service_percent: float|string, tax_rule_ids: list<string>, tax_number?: ?string, note?: ?string} $data */
    public function save(Business $business, array $data): void
    {
        $business->setSetting(self::KEY, [
            'service_percent' => round((float) $data['service_percent'], 2),
            'tax_rule_ids'    => array_values($data['tax_rule_ids']),
            'tax_number'      => $data['tax_number'] ?? null,
            'note'            => $data['note'] ?? null,
        ]);
    }

    /** @return array{tax_number: ?string, note: ?string} */
    public function printed(Business $business): array
    {
        $saved = $business->getSetting(self::KEY, []);

        return ['tax_number' => $saved['tax_number'] ?? null, 'note' => $saved['note'] ?? null];
    }

    /**
     * What a new booking is charged on top, copied onto the booking.
     *
     * @return array{service_percent: float, tax_lines: list<array{name: string, type: string, value: float}>}
     */
    public function rates(Business $business): array
    {
        $settings = $this->get($business);
        $chosen = array_filter($settings['tax_rules'], fn (array $r) => in_array($r['id'], $settings['tax_rule_ids'], true));

        return [
            'service_percent' => $settings['service_percent'],
            'tax_lines'       => array_values(array_map(fn (array $r) => ['name' => $r['name'], 'type' => $r['type'], 'value' => $r['value']], $chosen)),
        ];
    }

    /** The tax rules set up in the POS settings. */
    private function rules(Business $business): array
    {
        $rules = $business->getSetting(PosSettingsService::KEY_TAX_RULES, []);
        $rules = is_string($rules) ? json_decode($rules, true) : $rules;

        return array_values(array_map(fn (array $r) => [
            'id'    => (string) $r['id'],
            'name'  => (string) $r['name'],
            'type'  => $r['type'] === 'flat' ? 'flat' : 'percentage',
            'value' => (float) $r['value'],
        ], array_filter(is_array($rules) ? $rules : [], fn ($r) => ! empty($r['id']) && isset($r['name'], $r['type'], $r['value']) && $r['value'] > 0)));
    }
}
