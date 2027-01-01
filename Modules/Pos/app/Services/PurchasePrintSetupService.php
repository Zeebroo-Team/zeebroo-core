<?php

namespace Modules\Pos\Services;

use Modules\Business\Models\Business;
use Modules\Sales\Services\QuotationTemplateService;

/**
 * Print Setup for purchase orders and GRNs (desktop Inventory → Print Setup). One design per
 * document kind, kept per business so every computer prints the same. The desktop draws the page.
 * A kind that was never saved prints with the app's original design.
 */
class PurchasePrintSetupService
{
    public const KINDS = ['po', 'grn'];

    /** 'current' = the original PO / GRN design, now with colour, paper and show / hide options. */
    public const TEMPLATES = ['current', 'classic', 'bold', 'minimal', 'compact', 'executive', 'custom'];

    /** The settings value column is TEXT (64 KB); Sinhala and Tamil letters take 3 bytes each. */
    public const MAX_HTML_BYTES = 64000;

    public const HEADER_LAYOUTS = ['num-left', 'num-center', 'num-right'];

    public const LOGO_POSITIONS = ['header', 'top-left', 'top-right'];

    /** What each document can show or hide. */
    public const SHOW = [
        'po'  => ['sku', 'prices', 'delivery', 'reference', 'notes'],
        'grn' => ['sku', 'prices', 'payments', 'expenses', 'reference', 'notes'],
    ];

    private const MARGINS = ['mg_top' => 80, 'mg_bot' => 80, 'mg_left' => 60, 'mg_right' => 60];

    private const DEFAULT_MARGIN = 14;

    public function __construct(
        private readonly QuotationTemplateService $blocks,
    ) {}

    /** @return array<string, array<string, mixed>> both setups, keyed by kind */
    public function all(Business $business): array
    {
        $out = [];
        foreach (self::KINDS as $kind) {
            $out[$kind] = $this->get($business, $kind);
        }

        return $out;
    }

    /** @return array<string, mixed> */
    public function get(Business $business, string $kind): array
    {
        $s   = $this->decode($business->getSetting($this->setupKey($kind), []));
        $out = [
            'saved'       => ! empty($s['updated_at']),
            'template'    => $this->pick($s['template'] ?? null, self::TEMPLATES),
            'color'       => (string) ($s['color'] ?? ''),
            'paper'       => $this->pick($s['paper'] ?? null, array_keys(QuotationTemplateService::PAPERS)),
            'orientation' => $this->pick($s['orientation'] ?? null, ['portrait', 'landscape']),
            'hdr_layout'  => $this->pick($s['hdr_layout'] ?? null, self::HEADER_LAYOUTS),
            'logo_pos'    => $this->pick($s['logo_pos'] ?? null, self::LOGO_POSITIONS),
            'lh_enabled'  => (bool) ($s['lh_enabled'] ?? true),
        ];
        foreach (array_keys(self::MARGINS) as $key) {
            $out[$key] = (int) ($s[$key] ?? self::DEFAULT_MARGIN);
        }
        $out['show'] = [];
        foreach (self::SHOW[$kind] as $part) {
            $out['show'][$part] = (bool) ($s['show'][$part] ?? true);
        }
        $out['custom_blocks'] = $this->blocks->normalizeBlocks($this->decode($business->getSetting($this->blocksKey($kind), [])));
        $out['custom_html']   = (string) ($business->getSetting($this->htmlKey($kind), '') ?: '');
        $out['updated_at']    = $s['updated_at'] ?? null;

        return $out;
    }

    /** @param array<string, mixed> $data validated input; anything left out keeps its saved value */
    public function save(Business $business, string $kind, array $data): array
    {
        $setup = $this->get($business, $kind);
        foreach (['template', 'paper', 'orientation', 'hdr_layout', 'logo_pos', 'lh_enabled', ...array_keys(self::MARGINS)] as $key) {
            if (isset($data[$key])) {
                $setup[$key] = $data[$key];
            }
        }
        // An empty colour means "the template's own colour"
        if (array_key_exists('color', $data)) {
            $setup['color'] = (string) ($data['color'] ?? '');
        }
        foreach (self::SHOW[$kind] as $part) {
            if (isset($data['show'][$part])) {
                $setup['show'][$part] = filter_var($data['show'][$part], FILTER_VALIDATE_BOOL);
            }
        }
        $setup['lh_enabled'] = filter_var($setup['lh_enabled'], FILTER_VALIDATE_BOOL);
        $setup['updated_at'] = now()->toIso8601String();
        unset($setup['custom_blocks'], $setup['custom_html'], $setup['saved']);

        $business->setSetting($this->setupKey($kind), $setup);
        if (array_key_exists('custom_html', $data)) {
            $business->setSetting($this->htmlKey($kind), (string) ($data['custom_html'] ?? ''));
        }
        if (array_key_exists('custom_blocks', $data)) {
            $business->setSetting($this->blocksKey($kind), $this->blocks->normalizeBlocks((array) ($data['custom_blocks'] ?? [])));
        }

        return $this->get($business, $kind);
    }

    /** True when the cleaned blocks would not fit in the settings value column. */
    public function blocksTooLarge(array $blocks): bool
    {
        return $this->blocks->blocksTooLarge($blocks);
    }

    /** @return array<string, int> margin key → largest value in mm */
    public static function margins(): array
    {
        return self::MARGINS;
    }

    private function setupKey(string $kind): string
    {
        return "purchase.{$kind}_print_setup";
    }

    private function blocksKey(string $kind): string
    {
        return "purchase.{$kind}_print_blocks";
    }

    private function htmlKey(string $kind): string
    {
        return "purchase.{$kind}_print_html";
    }

    /** The value when it is allowed, else the first allowed one. */
    private function pick(mixed $value, array $allowed): string
    {
        return in_array($value, $allowed, true) ? $value : $allowed[0];
    }

    private function decode(mixed $raw): array
    {
        if (is_string($raw)) {
            $raw = json_decode($raw, true);
        }

        return is_array($raw) ? $raw : [];
    }
}
