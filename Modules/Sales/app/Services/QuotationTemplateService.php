<?php

namespace Modules\Sales\Services;

use Illuminate\Support\Facades\Storage;
use Modules\Business\Models\Business;
use Modules\Sales\Models\Quotation;
use Modules\Sales\Models\QuotationItem;

/**
 * The business's Quotation Setup (set in the desktop app) and its "Custom HTML" template.
 *
 * The desktop prints with the setup locally; the server keeps the same setup so the PDFs it
 * makes (CRM download, sending to the customer, approval mails) use the same layout. Custom
 * HTML uses the desktop's mustache-style placeholders:
 *   {{field}}  escaped (newlines → <br>)   {{{field}}}  raw
 *   {{#items}}…{{/items}} per line item    {{#field}}…{{/field}} / {{^field}}…{{/field}} if / unless
 */
class QuotationTemplateService
{
    public const KEY_SETUP = 'sales.quotation_setup';

    public const KEY_CUSTOM_HTML = 'sales.quotation_custom_html';

    /** Settings values are a TEXT column — keep the HTML well inside it. */
    public const MAX_HTML = 60000;

    public const TEMPLATES = ['classic', 'bold', 'minimal', 'compact', 'executive', 'custom'];

    public const PAPERS = ['a4' => [210, 297], 'a5' => [148, 210], 'letter' => [216, 279], 'legal' => [216, 356]];

    /** Custom data blocks (bank details, terms...) — the desktop's Invoice / Quotation Setup "Custom Data". */
    public const KEY_CUSTOM_BLOCKS = 'sales.quotation_custom_blocks';

    public const MAX_BLOCKS = 12;

    public const MAX_BLOCK_HTML = 5000;

    public const BLOCK_POSITIONS = ['after-header', 'before-items', 'after-items', 'after-totals', 'bottom', 'free'];

    /** Tags the block editor produces; everything else is stripped. */
    private const BLOCK_TAGS = ['p', 'br', 'hr', 'strong', 'b', 'em', 'i', 'u', 's', 'h2', 'h3', 'ul', 'ol', 'li', 'blockquote', 'a'];

    /** @return array<string, mixed> the setup in the desktop's quotation_* shape (without the prefix) */
    public function get(Business $business): array
    {
        $s = (array) ($business->getSetting(self::KEY_SETUP, []) ?: []);

        return [
            'template'    => in_array($s['template'] ?? null, self::TEMPLATES, true) ? $s['template'] : 'classic',
            'color'       => (string) ($s['color'] ?? ''),
            'paper'       => array_key_exists($s['paper'] ?? '', self::PAPERS) ? $s['paper'] : 'a4',
            'orientation' => ($s['orientation'] ?? '') === 'landscape' ? 'landscape' : 'portrait',
            'mg_top'      => (int) ($s['mg_top'] ?? 20),
            'mg_bot'      => (int) ($s['mg_bot'] ?? 20),
            'mg_left'     => (int) ($s['mg_left'] ?? 15),
            'mg_right'    => (int) ($s['mg_right'] ?? 15),
            'custom_html' => (string) ($business->getSetting(self::KEY_CUSTOM_HTML, '') ?: ''),
            'custom_blocks' => $this->storedBlocks($business),
            'updated_at'  => $s['updated_at'] ?? null,
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function storedBlocks(Business $business): array
    {
        $raw = $business->getSetting(self::KEY_CUSTOM_BLOCKS, []);
        if (is_string($raw)) {
            $raw = json_decode($raw, true);
        }

        return $this->normalizeBlocks(is_array($raw) ? $raw : []);
    }

    /** @param array<string, mixed> $data validated input */
    public function save(Business $business, array $data): array
    {
        $current = $this->get($business);
        $setup   = [];
        foreach (['template', 'paper', 'orientation', 'mg_top', 'mg_bot', 'mg_left', 'mg_right'] as $key) {
            $setup[$key] = isset($data[$key]) ? $data[$key] : $current[$key];
        }
        // An empty colour means "the template's own accent"
        $setup['color']      = array_key_exists('color', $data) ? (string) ($data['color'] ?? '') : $current['color'];
        $setup['updated_at'] = now()->toIso8601String();

        $business->setSetting(self::KEY_SETUP, $setup);
        if (array_key_exists('custom_html', $data)) {
            $business->setSetting(self::KEY_CUSTOM_HTML, (string) ($data['custom_html'] ?? ''));
        }
        if (array_key_exists('custom_blocks', $data)) {
            $business->setSetting(self::KEY_CUSTOM_BLOCKS, $this->normalizeBlocks((array) ($data['custom_blocks'] ?? [])));
        }

        return $this->get($business);
    }

    // ── Custom data blocks — mirrors the desktop's _icdNormalize / _icdInject ────

    /**
     * @param  array<int, mixed>  $blocks
     * @return array<int, array<string, mixed>>
     */
    public function normalizeBlocks(array $blocks): array
    {
        $out = [];
        foreach (array_slice(array_values($blocks), 0, self::MAX_BLOCKS) as $b) {
            if (! is_array($b)) {
                continue;
            }
            $num = fn ($v, float $lo, float $hi, float $d) => is_numeric($v) ? min($hi, max($lo, (float) $v)) : $d;
            $block = [
                'id'     => substr(preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($b['id'] ?? '')) ?: 'cd' . bin2hex(random_bytes(4)), 0, 40),
                'title'  => mb_substr(trim(strip_tags((string) ($b['title'] ?? ''))), 0, 80),
                'html'   => $this->cleanBlockHtml(mb_substr((string) ($b['html'] ?? ''), 0, self::MAX_BLOCK_HTML)),
                'pos'    => in_array($b['pos'] ?? null, self::BLOCK_POSITIONS, true) ? $b['pos'] : 'after-totals',
                'align'  => in_array($b['align'] ?? null, ['left', 'center', 'right'], true) ? $b['align'] : 'left',
                'width'  => (int) round($num($b['width'] ?? null, 10, 100, 100)),
                'size'   => (int) round($num($b['size'] ?? null, 8, 20, 11)),
                'style'  => in_array($b['style'] ?? null, ['plain', 'box', 'accent'], true) ? $b['style'] : 'plain',
                'x'      => round($num($b['x'] ?? null, 0, 400, 15), 1),
                'y'      => round($num($b['y'] ?? null, 0, 2000, 40), 1),
                'show'   => filter_var($b['show'] ?? true, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? true,
                'border' => filter_var($b['border'] ?? true, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? true,
            ];
            if ($block['title'] !== '' || $this->blockHasText($block['html'])) {
                $out[] = $block;
            }
        }

        return $out;
    }

    private function blockHasText(string $html): bool
    {
        return trim(str_replace('&nbsp;', ' ', strip_tags($html))) !== '' || preg_match('/<(hr|li)\b/i', $html) === 1;
    }

    /** Only the editor's own tags survive, with no attributes except a safe href on links. */
    public function cleanBlockHtml(string $html): string
    {
        $html = preg_replace('/<(script|style|template|iframe|object|embed|svg|noscript)\b[\s\S]*?<\/\1\s*>/i', '', $html) ?? '';
        $html = strip_tags($html, '<' . implode('><', self::BLOCK_TAGS) . '>');

        return preg_replace_callback('/<(\/?)([a-z0-9]+)\b([^>]*)>/i', function ($m) {
            $tag = strtolower($m[2]);
            if ($m[1] !== '') {
                return in_array($tag, ['br', 'hr'], true) ? '' : "</{$tag}>";
            }
            if ($tag === 'a') {
                if (preg_match('/\bhref\s*=\s*(["\'])(.*?)\1/i', $m[3], $h)) {
                    $href = trim(html_entity_decode($h[2], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                    if (preg_match('/^(https?:|mailto:|tel:)/i', $href)) {
                        return '<a href="' . e($href) . '">';
                    }
                }

                return '<a>';
            }

            return "<{$tag}>";
        }, $html) ?? '';
    }

    /** The blocks' stylesheet (no calc(): dompdf does not support it). */
    public function blocksCss(string $accent): string
    {
        $a = preg_match('/^#[0-9a-fA-F]{3,8}$/', $accent) ? $accent : '#1d4ed8';

        return '<style>'
            . '.icd-blk{color:#334155;line-height:1.5;page-break-inside:avoid;word-wrap:break-word}'
            . '.icd-blk.icd-slot{margin-top:14px;margin-bottom:14px}'
            . '.icd-blk.icd-free{position:absolute;z-index:3;margin:0}'
            . '.icd-blk.icd-box{border:1px solid #e2e8f0;background:#f8fafc;border-radius:6px;padding:10px 12px}'
            . ".icd-blk.icd-accent{border-left:3px solid {$a};padding:2px 0 2px 10px}"
            . ".icd-blk.icd-accent.icd-r{border-left:0;border-right:3px solid {$a};padding:2px 10px 2px 0}"
            . '.icd-blk.icd-nob{border:0}.icd-blk.icd-accent.icd-nob{padding:0}'
            . '.icd-t{font-size:.82em;font-weight:bold;text-transform:uppercase;letter-spacing:.1em;color:#94a3b8;margin-bottom:5px}'
            . ".icd-accent .icd-t{color:{$a}}"
            . '.icd-blk p,.icd-blk ul,.icd-blk ol,.icd-blk blockquote{margin:0 0 .45em}'
            . '.icd-blk h2{font-size:1.3em;font-weight:bold;margin:0 0 .35em;color:#0f172a}'
            . '.icd-blk h3{font-size:1.1em;font-weight:bold;margin:0 0 .3em;color:#0f172a}'
            . '.icd-blk ul,.icd-blk ol{padding-left:1.4em}.icd-blk ul{list-style:disc}.icd-blk ol{list-style:decimal}'
            . '.icd-blk blockquote{border-left:2px solid #cbd5e1;padding-left:8px;color:#64748b}'
            . '.icd-blk hr{border:0;border-top:1px solid #cbd5e1;margin:.5em 0}'
            . '.icd-blk a{color:inherit}'
            . '</style>';
    }

    /**
     * HTML of the blocks in one position, in list order.
     *
     * @param  array<int, array<string, mixed>>  $blocks
     * @param  array{0: float, 1: float}  $offset  mm subtracted from free x / y (page margins the layout already adds)
     */
    public function blocksHtml(array $blocks, string $pos, float $contentWidthMm, array $offset = [0, 0]): string
    {
        $out = '';
        foreach ($blocks as $b) {
            if ($b['pos'] !== $pos || ! $b['show']) {
                continue;
            }
            $free  = $pos === 'free';
            $class = 'icd-blk ' . ($free ? 'icd-free' : 'icd-slot')
                . ($b['style'] !== 'plain' ? ' icd-' . $b['style'] : '')
                . ($b['border'] ? '' : ' icd-nob')
                . ($b['align'] === 'right' ? ' icd-r' : '');
            $style = "font-size:{$b['size']}px;text-align:{$b['align']};";
            if ($free) {
                $style .= 'left:' . max(0, $b['x'] - $offset[0]) . 'mm;top:' . max(0, $b['y'] - $offset[1]) . 'mm;'
                    . 'width:' . round($contentWidthMm * $b['width'] / 100, 1) . 'mm;';
            } else {
                $style .= "width:{$b['width']}%;"
                    . ($b['align'] === 'center' ? 'margin-left:auto;margin-right:auto;' : '')
                    . ($b['align'] === 'right' ? 'margin-left:auto;' : '');
            }
            $title = $b['title'] !== '' ? '<div class="icd-t">' . e($b['title']) . '</div>' : '';
            $out  .= '<div class="' . $class . '" style="' . $style . '">' . $title . '<div class="icd-c">' . $this->cleanBlockHtml($b['html']) . '</div></div>';
        }

        return $out;
    }

    /**
     * The blocks for the built-in print view, by position, plus 'css'.
     *
     * @param  array{0: float, 1: float}  $offset
     * @return array<string, string>
     */
    public function blockSlots(Business $business, string $fallbackAccent, array $offset = [0, 0]): array
    {
        $setup  = $this->get($business);
        $blocks = array_values(array_filter($setup['custom_blocks'], fn ($b) => $b['show']));
        if (! $blocks) {
            return [];
        }
        [$w] = $this->paper($business);
        $content = max(20, $w - $setup['mg_left'] - $setup['mg_right']);
        $slots   = ['css' => $this->blocksCss($setup['color'] ?: $fallbackAccent)];
        foreach (self::BLOCK_POSITIONS as $pos) {
            $slots[$pos] = $this->blocksHtml($blocks, $pos, $content, $offset);
        }

        return $slots;
    }

    /**
     * Places the blocks in a rendered custom HTML document: below the body's start, around the
     * first items table, after the last table (totals), or at the end.
     *
     * @param  array<string, mixed>  $setup
     */
    private function injectBlocks(string $html, array $setup, float $pageWidthMm): string
    {
        $blocks = array_values(array_filter($setup['custom_blocks'], fn ($b) => $b['show']));
        if (! $blocks) {
            return $html;
        }
        $content = max(20, $pageWidthMm - $setup['mg_left'] - $setup['mg_right']);
        $render  = fn (string $pos) => $this->blocksHtml($blocks, $pos, $content);

        $bodyOpen  = preg_match('/<body\b[^>]*>/i', $html, $m, PREG_OFFSET_CAPTURE) ? $m[0][1] + strlen($m[0][0]) : 0;
        $bodyClose = preg_match('/<\/body\s*>/i', $html, $m, PREG_OFFSET_CAPTURE) ? $m[0][1] : strlen($html);
        $firstOpen = preg_match('/<table\b/i', $html, $m, PREG_OFFSET_CAPTURE, $bodyOpen) ? $m[0][1] : null;
        $firstEnd  = $firstOpen !== null ? $this->tableEnd($html, $firstOpen) : null;
        $lastEnd   = null;
        if (preg_match_all('/<\/table\s*>/i', $html, $all, PREG_OFFSET_CAPTURE)) {
            $tag     = end($all[0]);
            $lastEnd = $tag[1] + strlen($tag[0]);
        }

        // [offset, html] — inserted from the end so earlier offsets stay valid; same offset keeps list order
        $inserts = [
            [$bodyOpen, $render('after-header')],
            [$firstOpen ?? $bodyClose, $render('before-items')],
            [$firstEnd ?? $bodyClose, $render('after-items')],
            [max($lastEnd ?? $bodyClose, $firstEnd ?? 0), $render('after-totals')],
            [$bodyClose, $render('bottom') . $render('free')],
        ];
        $grouped = [];
        foreach ($inserts as [$at, $chunk]) {
            $grouped[$at] = ($grouped[$at] ?? '') . $chunk;
        }
        krsort($grouped);
        foreach ($grouped as $at => $chunk) {
            $html = substr($html, 0, $at) . $chunk . substr($html, $at);
        }

        $css = $this->blocksCss($setup['color'] ?: '#1e3a8a');
        if (preg_match('/<\/head\s*>/i', $html, $m, PREG_OFFSET_CAPTURE)) {
            return substr($html, 0, $m[0][1]) . $css . substr($html, $m[0][1]);
        }

        return $css . $html;
    }

    /** Offset just past the </table> that closes the table opening at $start (nested tables counted). */
    private function tableEnd(string $html, int $start): ?int
    {
        if (! preg_match_all('/<(\/?)table\b[^>]*>/i', $html, $tags, PREG_OFFSET_CAPTURE | PREG_SET_ORDER, $start)) {
            return null;
        }
        $depth = 0;
        foreach ($tags as $t) {
            $depth += $t[1][0] === '/' ? -1 : 1;
            if ($depth === 0) {
                return $t[0][1] + strlen($t[0][0]);
            }
        }

        return null;
    }

    /** True when quotations print from the business's own HTML. */
    public function usesCustomHtml(Business $business): bool
    {
        $setup = $this->get($business);

        return $setup['template'] === 'custom' && trim($setup['custom_html']) !== '';
    }

    /** Paper for dompdf: [width mm, height mm, orientation]. */
    public function paper(Business $business): array
    {
        $setup = $this->get($business);
        [$w, $h] = self::PAPERS[$setup['paper']];

        return $setup['orientation'] === 'landscape' ? [$h, $w] : [$w, $h];
    }

    /** The quotation rendered through the custom HTML template — a full HTML document. */
    public function render(Business $business, Quotation $quotation): string
    {
        $setup = $this->get($business);
        $quotation->loadMissing(['customer', 'lead', 'items.product']);

        $html = $this->inlineImages($business, $this->withApprovedBlock($this->sanitize($setup['custom_html'])));
        $out  = $this->renderNodes($this->parse($html), [$this->data($business, $quotation, $setup)]);

        // Paper size first. dompdf merges every @page rule (even inside @media), so the
        // zero margin is only a default for templates that set no page margins themselves.
        [$w, $h] = $this->paper($business);
        $out = $this->injectBlocks($out, $setup, $w);
        $pageCss = '<style>@page{size:' . $w . 'mm ' . $h . 'mm' . (str_contains($html, '@page') ? '' : ';margin:0') . '}</style>';
        if (preg_match('/<head\b[^>]*>/i', $out)) {
            return preg_replace('/<head\b[^>]*>/i', '$0' . $pageCss, $out, 1);
        }

        return '<!DOCTYPE html><html><head><meta charset="UTF-8">' . $pageCss . '</head><body>' . $out . '</body></html>';
    }

    // ── Placeholder data — mirrors the desktop's _qtplData ──────────────────────

    /** @return array<string, mixed> */
    private function data(Business $business, Quotation $q, array $setup): array
    {
        $rates = [];
        $items = $q->items->values()->map(function (QuotationItem $it, int $i) use (&$rates) {
            $qty   = (float) $it->quantity;
            $unit  = (float) $it->unit_price;
            $gross = $qty * $unit;
            $disc  = (float) $it->discount_amount;
            $net   = max(0, $gross - $disc);
            $rate  = (float) $it->tax_rate;
            $tax   = $it->tax_amount !== null ? (float) $it->tax_amount : $net * $rate / 100;
            if ($rate > 0) {
                $rates[] = $this->trimNum($rate);
            }
            $lines  = preg_split('/\r?\n/', (string) ($it->description ?: $it->product?->name ?: ''));
            $qtyStr = fmod($qty, 1.0) == 0.0 ? (string) (int) $qty : number_format($qty, 2, '.', '');

            return [
                'no'           => $i + 1,
                'no_padded'    => str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT),
                'name'         => $lines[0] ?? '',
                // The line's own note prints with the item's details in every template
                'details'      => trim(implode("\n", array_filter([implode("\n", array_slice($lines, 1)), trim((string) $it->notes)], 'strlen'))),
                'description'  => (string) $it->description,
                'note'         => (string) ($it->notes ?? ''),
                'qty'          => $qtyStr,
                'qty_padded'   => fmod($qty, 1.0) == 0.0 ? str_pad($qtyStr, 2, '0', STR_PAD_LEFT) : $qtyStr,
                'unit_price'   => $this->num($unit),
                'gross'        => $this->num($gross),
                'discount'     => $this->num($disc),
                'has_discount' => $disc > 0.001,
                'net'          => $this->num($net),
                'unit_net'     => $this->num($qty ? $net / $qty : 0),
                'tax'          => $this->num($tax),
                'tax_rate'     => $rate > 0 ? $this->trimNum($rate) : '',
                'total'        => $this->num($net + $tax),
            ];
        })->all();

        // Most common line tax rate, for headings like "VAT (18%)"
        $taxRate = '';
        if ($rates) {
            $counts = array_count_values($rates);
            arsort($counts);
            $taxRate = (string) array_key_first($counts);
        }

        $disc = (float) $q->discount_amount;
        $tax  = (float) $q->tax_amount;
        [$wMm, $hMm] = $this->paper($business);
        $bill = $q->billTo();
        $prep = $q->preparedByDetails();
        $appr = $q->approvedByDetails();

        return [
            'doc_title'        => 'Quotation',
            'doc_title_upper'  => 'QUOTATION',
            'is_quotation'     => true,
            'is_invoice'       => false,
            'number'           => (string) $q->quote_number,
            'date'             => $q->quote_date?->format('d/m/Y') ?? '',
            'valid_until'      => $q->expiry_date?->format('d/m/Y') ?? '',
            'due_date'         => $q->expiry_date?->format('d/m/Y') ?? '',
            'reference'        => (string) ($q->reference ?? ''),
            'status'           => method_exists($q, 'statusLabel') ? (string) $q->statusLabel() : (string) $q->status,
            'notes'            => (string) ($q->notes ?? ''),
            'customer_name'    => $bill['name'],
            'customer_contact' => $bill['contact'],
            'customer_address' => $bill['address'],
            'customer_phone'   => $bill['phone'],
            'customer_email'   => $bill['email'],
            // "Prepared by" — the staff member's CRM profile when the quotation was made
            'has_prepared_by'         => $prep !== null,
            'prepared_by_name'        => $prep['name'] ?? '',
            'prepared_by_designation' => $prep['designation'] ?? '',
            'prepared_by_phone'       => $prep['phone'] ?? '',
            // "Approved by" — the head who approved it (their CRM profile); signature is a data URI
            'has_approved_by'           => $appr !== null,
            'approved_by_name'          => $appr['name'] ?? '',
            'approved_by_designation'   => $appr['designation'] ?? '',
            'approved_by_phone'         => $appr['phone'] ?? '',
            'has_approved_by_signature' => ! empty($appr['signature']),
            'approved_by_signature'     => $appr['signature'] ?? '',
            'business_name'    => (string) $business->name,
            'business_address' => (string) ($business->getSetting('pos.receipt_address', '') ?: ''),
            'logo_url'         => $this->logoSrc($business),
            'accent'           => $setup['color'] ?: '#1e3a8a',
            'currency'         => (string) (get_settings('business.currency', '', $business) ?: ''),
            'items'            => $items,
            'subtotal'         => $this->num($q->subtotal),
            'discount'         => $this->num($disc),
            'has_discount'     => $disc > 0.001,
            'tax_amount'       => $this->num($tax),
            'has_tax'          => $tax > 0.001,
            'total'            => $this->num($q->total),
            'tax_rate'         => $taxRate,
            'page_width_mm'    => $wMm,
            'page_height_mm'   => $hMm,
            'mg_top'           => $setup['mg_top'],
            'mg_bottom'        => $setup['mg_bot'],
            'mg_left'          => $setup['mg_left'],
            'mg_right'         => $setup['mg_right'],
        ];
    }

    /** "Approved By" for custom templates that don't place it themselves (same block as the desktop). */
    public const APPROVED_BLOCK = '{{#has_approved_by}}<div style="margin-top:16px;page-break-inside:avoid;break-inside:avoid"><i>Approved By:</i><br>'
        . '{{#has_approved_by_signature}}<img src="{{approved_by_signature}}" alt="Signature" style="display:block;max-height:60px;max-width:180px;margin:4px 0">{{/has_approved_by_signature}}'
        . '{{approved_by_name}}<br>{{#approved_by_designation}}{{approved_by_designation}}<br>{{/approved_by_designation}}'
        . '{{#approved_by_phone}}Mobile: {{approved_by_phone}}{{/approved_by_phone}}</div>{{/has_approved_by}}';

    /** Adds APPROVED_BLOCK right after the template's last {{/has_prepared_by}}, unless it uses approved_by itself. */
    private function withApprovedBlock(string $html): string
    {
        if (str_contains($html, 'approved_by') || ! preg_match_all('/\{\{\s*\/\s*has_prepared_by\s*\}\}/', $html, $m, PREG_OFFSET_CAPTURE)) {
            return $html;
        }
        [$tag, $pos] = end($m[0]);
        $at = $pos + strlen($tag);

        return substr($html, 0, $at) . self::APPROVED_BLOCK . substr($html, $at);
    }

    private function num(mixed $n): string
    {
        return number_format((float) $n, 2, '.', ',');
    }

    private function trimNum(float $n): string
    {
        return rtrim(rtrim(number_format($n, 3, '.', ''), '0'), '.');
    }

    /** The business logo as a data URI — dompdf does not fetch remote files. */
    private function logoSrc(Business $business): string
    {
        $path = $business->logo_path ?: $this->publicPathFromUrl($business, (string) ($business->getSetting('business.logo_url', '') ?: ''));

        return $path ? ($this->dataUri($path) ?? '') : '';
    }

    // ── Template engine — same syntax and output as the desktop's _qtpl* ────────

    /** @return array<int, mixed> nodes: strings, or ['t' => var|raw|#|^, 'k' => key, 'c' => children] */
    private function parse(string $src): array
    {
        $root  = ['c' => []];
        $stack = [&$root];
        $last  = 0;
        preg_match_all('/\{\{\{\s*([\w.]+)\s*\}\}\}|\{\{\s*([#^\/]?)\s*([\w.]+)\s*\}\}/', $src, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);

        foreach ($matches as $m) {
            $top = &$stack[count($stack) - 1];
            [$tag, $pos] = $m[0];
            if ($pos > $last) {
                $top['c'][] = substr($src, $last, $pos - $last);
            }
            $last = $pos + strlen($tag);

            if (isset($m[1]) && $m[1][1] !== -1 && $m[1][0] !== '') {
                $top['c'][] = ['t' => 'raw', 'k' => $m[1][0]];
            } elseif ($m[2][0] === '#' || $m[2][0] === '^') {
                $top['c'][] = ['t' => $m[2][0], 'k' => $m[3][0], 'c' => []];
                $stack[]    = &$top['c'][count($top['c']) - 1];
            } elseif ($m[2][0] === '/') {
                if (count($stack) > 1 && ($top['k'] ?? null) === $m[3][0]) {
                    array_pop($stack);
                }
            } else {
                $top['c'][] = ['t' => 'var', 'k' => $m[3][0]];
            }
            unset($top);
        }
        if ($last < strlen($src)) {
            $stack[count($stack) - 1]['c'][] = substr($src, $last);
        }

        return $root['c'];
    }

    private function lookup(array $ctxs, string $key): mixed
    {
        $parts = explode('.', $key);
        $head  = array_shift($parts);
        for ($i = count($ctxs) - 1; $i >= 0; $i--) {
            if (is_array($ctxs[$i]) && array_key_exists($head, $ctxs[$i])) {
                $v = $ctxs[$i][$head];
                foreach ($parts as $p) {
                    $v = is_array($v) ? ($v[$p] ?? null) : null;
                }

                return $v;
            }
        }

        return null;
    }

    private function renderNodes(array $nodes, array $ctxs): string
    {
        $out = '';
        foreach ($nodes as $n) {
            if (is_string($n)) {
                $out .= $n;
                continue;
            }
            $v = $this->lookup($ctxs, $n['k']);
            if ($n['t'] === 'var') {
                $out .= $v === null || $v === false ? '' : preg_replace('/\r?\n/', '<br>', htmlspecialchars(is_bool($v) ? '1' : (string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
                continue;
            }
            if ($n['t'] === 'raw') {
                $out .= is_scalar($v) ? (string) $v : '';
                continue;
            }
            $isList = is_array($v) && array_is_list($v);
            $truthy = $isList ? count($v) > 0 : (bool) $v;
            if ($n['t'] === '^') {
                $out .= $truthy ? '' : $this->renderNodes($n['c'], $ctxs);
            } elseif ($truthy) {
                $out .= $isList
                    ? implode('', array_map(fn ($item) => $this->renderNodes($n['c'], [...$ctxs, $item]), $v))
                    : $this->renderNodes($n['c'], is_array($v) ? [...$ctxs, $v] : $ctxs);
            }
        }

        return $out;
    }

    /** Uploaded HTML never runs code: strip scripts, embeds, inline handlers and javascript: links. */
    private function sanitize(string $html): string
    {
        return preg_replace([
            '/<script\b[\s\S]*?<\/script\s*>/i',
            '/<script\b[^>]*>/i',
            '/<(iframe|object|embed)\b[\s\S]*?<\/\1\s*>/i',
            '/<(iframe|object|embed)\b[^>]*>/i',
            '/\son[a-z]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i',
            '/(href|src)\s*=\s*(["\'])\s*javascript:[^"\']*\2/i',
        ], ['', '', '', '', '', '$1=$2#$2'], $html) ?? '';
    }

    /**
     * dompdf runs without remote access, so <img src> links to this business's own files
     * (File Manager "Copy link", /storage/… or the media proxy) are embedded as data URIs.
     * Links to anything else are left as they are.
     */
    private function inlineImages(Business $business, string $html): string
    {
        return preg_replace_callback('/(<img\b[^>]*?\bsrc\s*=\s*)(["\'])([^"\']+)\2/i', function ($m) use ($business) {
            $path = $this->publicPathFromUrl($business, html_entity_decode($m[3]));
            $uri  = $path ? $this->dataUri($path) : null;

            return $uri ? $m[1] . $m[2] . $uri . $m[2] : $m[0];
        }, $html) ?? $html;
    }

    /** The `public` disk path behind one of this business's media URLs, or null. */
    private function publicPathFromUrl(Business $business, string $url): ?string
    {
        if ($url === '' || str_starts_with($url, 'data:')) {
            return null;
        }
        $urlPath = rawurldecode((string) parse_url($url, PHP_URL_PATH));
        $id      = (int) $business->id;

        if (preg_match('#/media/business-logos/' . $id . '/([A-Za-z0-9._-]+)$#', $urlPath, $m)) {
            $path = 'business-logos/' . $id . '/' . $m[1];
        } elseif (preg_match('#/media/business-file/' . $id . '/(.+)$#', $urlPath, $m)) {
            $path = $m[1];
        } elseif (preg_match('#/storage/(.+)$#', $urlPath, $m)) {
            $path = $m[1];
        } else {
            return null;
        }

        // Only this business's own files: <folder>/<business id>/…
        if (str_contains($path, '..') || ! preg_match('#^[A-Za-z0-9_-]+/' . $id . '/#', $path)) {
            return null;
        }

        return $path;
    }

    private function dataUri(string $path): ?string
    {
        $disk = Storage::disk('public');
        if (! $disk->exists($path) || $disk->size($path) > 5 * 1024 * 1024) {
            return null;
        }
        $mime = $disk->mimeType($path) ?: 'image/png';
        if (! str_starts_with($mime, 'image/')) {
            return null;
        }

        return 'data:' . $mime . ';base64,' . base64_encode($disk->get($path));
    }
}
